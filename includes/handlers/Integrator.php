<?php
declare(strict_types=1);

namespace Foldship\Handlers;

use Foldship\Core\Logger;
use Foldship\Core\Settings;
use Foldship\Core\Text_Processor;
use Foldship\Services\Attachment_Processor;
use Foldship\Services\Cover_Image;
use Foldship\Services\Database_Config;
use Foldship\Services\Incremental_Detector;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Writes imported pages into WordPress. */
class Integrator {

	private static bool $has_index = false;
	/** @var array<string, int>|null */
	private static ?array $index = null;

	/**
	 * Create or update the post of a Notion page.
	 *
	 * $content must already have passed Security::custom_kses(). Fields that do not
	 * exist in the Notion database (see Metadata_Extractor) keep their WordPress value.
	 *
	 * @param array<string, mixed> $metadata
	 * @return int|WP_Error
	 */
	public static function create_or_update_post( array $metadata, string $content, int $author_id, string $page_id, int $existing_post_id = 0, string $database_id = '' ) {
		$existing = $existing_post_id > 0 ? get_post( $existing_post_id ) : null;
		// Status before the plugin removed the post because its page was deleted in Notion.
		$previous = $existing ? (string) get_post_meta( $existing->ID, '_notion_trashed', true ) : '';
		if ( $existing && 'trash' === $existing->post_status ) {
			$previous = '' !== $previous ? $previous : (string) get_post_meta( $existing->ID, '_wp_trash_meta_status', true );
			wp_untrash_post( $existing->ID );
			$existing = get_post( $existing->ID );
		}
		$managed = static fn( string $field ): bool => isset( $metadata['managed'] ) ? in_array( $field, $metadata['managed'], true ) : isset( $metadata[ $field ] );

		$data   = array(
			'post_title'   => self::as_html( (string) ( $metadata['title'] ?? '' ) ),
			'post_content' => $content,
		);
		$author = self::find_author( $metadata['author'] ?? array() );
		if ( ! $existing ) {
			$data['post_type']   = $metadata['post_type'] ?? 'post';
			$data['post_author'] = $author > 0 ? $author : $author_id;
		} else {
			if ( $author > 0 ) {
				$data['post_author'] = $author;
			}
			// A type that is gone belongs to a plugin that may come back.
			if ( $managed( 'post_type' ) && post_type_exists( $existing->post_type ) ) {
				$data['post_type'] = $metadata['post_type'];
			}
		}
		if ( ! empty( $metadata['slug'] ) ) {
			$data['post_name'] = sanitize_title( (string) $metadata['slug'] );
		}
		if ( ! $existing || $managed( 'status' ) ) {
			$data['post_status'] = $metadata['status'] ?? 'draft';
		} elseif ( '' !== $previous ) {
			$data['post_status'] = $previous;
		}
		if ( $managed( 'excerpt' ) ) {
			$data['post_excerpt'] = self::as_html( (string) $metadata['excerpt'] );
		}
		if ( $managed( 'password' ) ) {
			$data['post_password'] = (string) ( $metadata['password'] ?? '' );
		}
		if ( isset( $metadata['comments'] ) ) {
			$data['comment_status'] = $metadata['comments'] ? 'open' : 'closed';
		}
		if ( isset( $metadata['post_parent'] ) ) {
			$data['post_parent'] = (int) $metadata['post_parent'];
		}
		if ( ! empty( $metadata['date'] ) ) {
			$data += self::post_dates( (string) $metadata['date'] );
		}

		if ( $existing ) {
			Field_Writer::write_meta( $existing->ID, '_notion_trashed', '' );
			if ( ! self::has_changes( $existing, $data ) ) {
				update_post_meta( $existing->ID, '_notion_page_id', $page_id );
				if ( '' !== $database_id ) {
					update_post_meta( $existing->ID, Database_Config::META_DATABASE_ID, $database_id );
				}
				return $existing->ID;
			}
		}

		$data['meta_input'] = array( '_notion_page_id' => $page_id );
		if ( '' !== $database_id ) {
			$data['meta_input'][ Database_Config::META_DATABASE_ID ] = $database_id;
		}
		if ( $existing ) {
			$data['ID'] = $existing->ID;
			// Without this WordPress ignores new dates on drafts.
			$data['edit_date'] = true;
		}

		// The editor's KSES rules would strip media tags the plugin's own stricter-by-URL filter has already approved.
		$kses_active = false !== has_filter( 'content_save_pre', 'wp_filter_post_kses' );
		if ( $kses_active ) {
			kses_remove_filters();
		}
		$modified = self::post_dates( (string) ( $metadata['modified'] ?? '' ) );
		$set_date = static function ( array $row, array $post ) use ( $modified ): array {
			// WordPress never has a post modified before its publication.
			if ( $modified && isset( $post['meta_input']['_notion_page_id'] ) ) {
				$row['post_modified']     = max( $row['post_date'], $modified['post_date'] );
				$row['post_modified_gmt'] = max( $row['post_date_gmt'], $modified['post_date_gmt'] );
			}
			return $row;
		};
		// Readers and search engines see the last edit in Notion, not the time of the sync.
		add_filter( 'wp_insert_post_data', $set_date, 10, 2 );
		try {
			$post_id = $existing ? wp_update_post( wp_slash( $data ), true ) : wp_insert_post( wp_slash( $data ), true );
		} finally {
			remove_filter( 'wp_insert_post_data', $set_date );
			if ( $kses_active ) {
				kses_init_filters();
			}
		}
		if ( is_wp_error( $post_id ) ) {
			Logger::error_log( 'The post could not be saved: ' . $post_id->get_error_message(), 'WordPress Integration' );
		} elseif ( null !== self::$index ) {
			self::$index[ Database_Config::normalize_hex_id( $page_id ) ] = $post_id;
		}
		return $post_id;
	}

	/** The way back from a subpage, unless its content has breadcrumbs. */
	public static function parent_link( int $parent_id, string $content ): string {
		if ( $parent_id <= 0 || false !== strpos( $content, 'notion-breadcrumb' ) || 'publish' !== get_post_status( $parent_id ) ) {
			return '';
		}
		return '<nav class="notion-parent-page"><a href="' . esc_url( (string) get_permalink( $parent_id ) ) . '">' . esc_html( wp_strip_all_tags( get_the_title( $parent_id ) ) ) . '</a></nav>';
	}

	/**
	 * Trash the post of a page that was deleted in Notion, or make it a draft, as the settings say.
	 *
	 * @return bool False if the post is protected or could not be changed.
	 */
	public static function remove_post( int $post_id, string $page_id ): bool {
		if ( 'yes' === get_post_meta( $post_id, '_notion_protect_from_deletion', true ) ) {
			return false;
		}
		$status = (string) get_post_status( $post_id );
		if ( 'draft' === Settings::get( 'deletion_action' ) ) {
			wp_update_post(
				array(
					'ID'          => $post_id,
					'post_status' => 'draft',
				)
			);
		} elseif ( ! wp_trash_post( $post_id ) ) {
			return false;
		}
		// Lets the post return when the page is restored in Notion, unlike posts trashed by hand.
		update_post_meta( $post_id, '_notion_trashed', $status );
		update_post_meta( $post_id, Incremental_Detector::META_FINGERPRINT, '' );

		/**
		 * A post has been trashed, or made a draft, because its page was deleted in Notion or is not content any more.
		 *
		 * @param int    $post_id
		 * @param string $page_id
		 */
		do_action( 'foldship_page_removed', $post_id, $page_id );
		return true;
	}

	/**
	 * A post with the address of a new page that was not made from Notion yet, or 0.
	 * Its text is kept as a revision unless $save_revision is false (dry-run / preview).
	 *
	 * @param array<string, mixed> $metadata
	 * @param bool                 $save_revision Whether to save a revision before taking over.
	 */
	public static function find_post_to_adopt( array $metadata, bool $save_revision = true ): int {
		$slug = sanitize_title( (string) ( $metadata['slug'] ?? '' ) );
		if ( '' === $slug ) {
			return 0;
		}
		$posts = get_posts(
			array(
				'name'             => $slug,
				'post_type'        => $metadata['post_type'] ?? 'post',
				'post_status'      => array( 'publish', 'future', 'draft', 'pending', 'private' ),
				'post_parent'      => (int) ( $metadata['post_parent'] ?? 0 ),
				'numberposts'      => 1,
				'suppress_filters' => false,
				'meta_query'       => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- The slug has an index.
					array(
						'key'     => '_notion_page_id',
						'compare' => 'NOT EXISTS',
					),
				),
			)
		);
		if ( ! $posts ) {
			return 0;
		}
		if ( ! wp_revisions_enabled( $posts[0] ) ) {
			if ( $save_revision ) {
				Logger::warning_log( 'Not taken over, because no revision would keep its text: post ' . $posts[0]->ID, 'Integrator' );
			}
			return 0;
		}
		if ( $save_revision ) {
			wp_save_post_revision( $posts[0]->ID );
		}
		return $posts[0]->ID;
	}

	/** Notion properties are plain text, WordPress fields are HTML: "a<b" must not start a tag. */
	private static function as_html( string $text ): string {
		return str_replace( '<', '&lt;', $text );
	}

	/** @param array<string, mixed> $data */
	private static function has_changes( \WP_Post $post, array $data ): bool {
		foreach ( $data as $field => $value ) {
			if ( 'post_status' === $field && 'publish' === $value && 'future' === $post->post_status && ( $data['post_date_gmt'] ?? '' ) > gmdate( 'Y-m-d H:i:s' ) ) {
				continue;
			}
			if ( (string) $post->$field !== (string) $value ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Dates without a time mean midnight in the site's timezone; times are converted to it.
	 *
	 * @return array{post_date: string, post_date_gmt: string}|array{}
	 */
	private static function post_dates( string $iso ): array {
		if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $iso ) ) {
			$local = $iso . ' 00:00:00';
			return array(
				'post_date'     => $local,
				'post_date_gmt' => get_gmt_from_date( $local ),
			);
		}
		$timestamp = strtotime( $iso );
		if ( false === $timestamp ) {
			return array();
		}
		$gmt = gmdate( 'Y-m-d H:i:s', $timestamp );
		return array(
			'post_date'     => get_date_from_gmt( $gmt ),
			'post_date_gmt' => $gmt,
		);
	}

	/**
	 * The image of the property, or else the cover of the page.
	 *
	 * @param array<string, mixed> $metadata
	 */
	public static function apply_featured_image( int $post_id, array $metadata ): void {
		$old = (int) get_post_meta( $post_id, '_notion_cover_id', true );
		self::choose_featured_image( $post_id, $metadata );
		if ( Cover_Image::is_cover( $old ) && (int) get_post_thumbnail_id( $post_id ) !== $old ) {
			wp_delete_attachment( $old, true );
		}
	}

	/** @param array<string, mixed> $metadata */
	private static function choose_featured_image( int $post_id, array $metadata ): void {
		$url = (string) ( $metadata['featured_image'] ?? '' );
		if ( '' !== $url ) {
			self::set_featured_image( $post_id, $url, (string) ( $metadata['title'] ?? '' ) );
			Field_Writer::write_meta( $post_id, '_notion_cover_id', '' );
			return;
		}

		// Only replace what the plugin set; an image picked in WordPress stays.
		$thumbnail = (int) get_post_thumbnail_id( $post_id );
		$is_own    = in_array( 'featured_image', $metadata['managed'] ?? array(), true )
			? '' !== (string) get_post_meta( $thumbnail, '_notion_base_url', true )
			: (int) get_post_meta( $post_id, '_notion_cover_id', true ) === $thumbnail;
		if ( $thumbnail > 0 && ! $is_own ) {
			return;
		}
		$cover = (string) ( $metadata['cover'] ?? '' );
		if ( '' !== $cover ) {
			self::set_featured_image( $post_id, $cover, (string) ( $metadata['title'] ?? '' ) );
			update_post_meta( $post_id, '_notion_cover_id', (int) get_post_thumbnail_id( $post_id ) );
			return;
		}
		Field_Writer::write_meta( $post_id, '_notion_featured_image_url', '' );
		$category = explode( '>', (string) ( $metadata['categories'][0] ?? '' ) );
		$made     = Cover_Image::make( $post_id, (string) ( $metadata['title'] ?? '' ), (string) end( $category ), $thumbnail );
		Field_Writer::write_meta( $post_id, '_notion_cover_id', $made > 0 ? $made : '' );
		if ( $made > 0 ) {
			set_post_thumbnail( $post_id, $made );
			return;
		}
		if ( $thumbnail > 0 ) {
			delete_post_thumbnail( $post_id );
		}
	}

	private static function set_featured_image( int $post_id, string $image_url, string $title ): void {
		$is_expiring = Attachment_Processor::is_notion_temp_url( $image_url );
		if ( ! $is_expiring && apply_filters( 'foldship_use_external_featured_image', false ) ) {
			update_post_meta( $post_id, '_notion_featured_image_url', esc_url_raw( $image_url ) );
			return;
		}

		$attachment_id = Attachment_Processor::resolve_attachment( $image_url, $title, '', 'image', true );
		if ( $attachment_id > 0 ) {
			if ( (int) get_post_thumbnail_id( $post_id ) !== $attachment_id ) {
				set_post_thumbnail( $post_id, $attachment_id );
			}
			Field_Writer::write_meta( $post_id, '_notion_featured_image_url', '' );
		} elseif ( ! $is_expiring ) {
			update_post_meta( $post_id, '_notion_featured_image_url', esc_url_raw( $image_url ) );
		}
	}

	/** Post of a Notion page, preferring live posts over trashed ones. IDs match with or without hyphens. */
	public static function get_post_by_notion_id( string $notion_id ): int {
		global $wpdb;
		$ids = Database_Config::id_variants( $notion_id );
		if ( ! $ids ) {
			return 0;
		}
		if ( self::$has_index ) {
			return self::index()[ Database_Config::normalize_hex_id( $notion_id ) ] ?? 0;
		}
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT p.ID FROM {$wpdb->postmeta} page
				INNER JOIN {$wpdb->posts} p ON p.ID = page.post_id
				WHERE page.meta_key = '_notion_page_id' AND page.meta_value IN (" . implode( ',', array_fill( 0, count( $ids ), '%s' ) ) . ")
				ORDER BY (p.post_status = 'trash'), p.ID LIMIT 1",
				...$ids
			)
		);
	}

	/**
	 * Look up posts in memory while a sync is running. WordPress has no index for the values of
	 * custom fields, so on a large site every single query would take longer than reading all once.
	 */
	public static function use_index( bool $on ): void {
		self::$has_index = $on;
		self::$index     = null;
	}

	/** @return array<string, int> Post ID by Notion ID. */
	private static function index(): array {
		global $wpdb;
		if ( null === self::$index ) {
			$rows = $wpdb->get_results(
				"SELECT page.meta_value AS notion_id, p.ID FROM {$wpdb->postmeta} page
				INNER JOIN {$wpdb->posts} p ON p.ID = page.post_id
				WHERE page.meta_key = '_notion_page_id'
				ORDER BY (p.post_status = 'trash') DESC, p.ID DESC"
			);
			// The last one of several posts wins.
			self::$index = array();
			foreach ( $rows as $row ) {
				self::$index[ Database_Config::normalize_hex_id( $row->notion_id ) ] = (int) $row->ID;
			}
		}
		return self::$index;
	}

	/**
	 * @param array<int, string> $names Email address, user name or display name.
	 */
	private static function find_author( array $names ): int {
		static $authors = array();
		foreach ( $names as $name ) {
			if ( ! isset( $authors[ $name ] ) ) {
				$user = get_user_by( 'email', $name );
				$user = $user ? $user : get_user_by( 'login', $name );
				if ( ! $user ) {
					$same_name = get_users(
						array(
							'search'         => $name,
							'search_columns' => array( 'display_name' ),
							'number'         => 2,
						)
					);
					$user      = 1 === count( $same_name ) ? $same_name[0] : false;
				}
				$authors[ $name ] = $user ? (int) $user->ID : 0;
			}
			if ( $authors[ $name ] > 0 ) {
				return $authors[ $name ];
			}
		}
		return 0;
	}

	public static function get_default_author_id(): int {
		static $author_id = 0;
		if ( 0 === $author_id ) {
			$users     = get_users(
				array(
					'role'    => 'administrator',
					'number'  => 1,
					'orderby' => 'ID',
					'fields'  => 'ID',
				)
			);
			$author_id = $users ? (int) $users[0] : 1;
		}
		return $author_id;
	}

	public static function init_featured_image_support(): void {
		add_filter( 'post_thumbnail_html', array( self::class, 'filter_post_thumbnail_html' ), 10, 5 );
		add_filter( 'get_post_metadata', array( self::class, 'filter_thumbnail_id' ), 10, 4 );
	}

	/**
	 * @param string|int[]                 $size
	 * @param string|array<string, string> $attr
	 */
	public static function filter_post_thumbnail_html( string $html, int $post_id, int $post_thumbnail_id, $size, $attr ): string {
		if ( ! empty( $html ) && $post_thumbnail_id > 0 ) {
			return $html;
		}

		$external_url = get_post_meta( $post_id, '_notion_featured_image_url', true );
		if ( empty( $external_url ) ) {
			return $html;
		}

		$size_slug  = is_array( $size ) ? implode( 'x', $size ) : $size;
		$class      = 'attachment-' . $size_slug . ' size-' . $size_slug;
		$attributes = '';
		if ( is_array( $attr ) ) {
			foreach ( $attr as $key => $value ) {
				if ( 'alt' !== $key && 'class' !== $key ) {
					$attributes .= ' ' . esc_attr( $key ) . '="' . esc_attr( $value ) . '"';
				}
			}
		}

		return sprintf(
			'<img src="%s" alt="%s" class="%s" loading="lazy"%s>',
			esc_url( $external_url ),
			esc_attr( get_the_title( $post_id ) ),
			esc_attr( $class ),
			$attributes
		);
	}

	/**
	 * @param mixed $value
	 * @return mixed
	 */
	public static function filter_thumbnail_id( $value, int $object_id, string $meta_key, bool $single ) {
		if ( '_thumbnail_id' !== $meta_key || ! empty( $value ) ) {
			return $value;
		}
		$external_url = get_post_meta( $object_id, '_notion_featured_image_url', true );
		if ( ! empty( $external_url ) ) {
			return $single ? -1 : array( -1 );
		}
		return $value;
	}

	/**
	 * Point links between imported pages at their WordPress address.
	 *
	 * A link can only be resolved once its target exists, so this runs after a batch of imports.
	 *
	 * @return int Number of posts changed.
	 */
	public static function process_delayed_link_conversion(): int {
		global $wpdb;
		$updated = 0;
		$last_id = 0;
		do {
			$posts = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT p.ID, p.post_content, pm.meta_value AS notion_id FROM {$wpdb->posts} p
					INNER JOIN {$wpdb->postmeta} pm ON pm.post_id = p.ID AND pm.meta_key = '_notion_page_id'
					WHERE p.ID > %d AND p.post_status IN ('publish', 'private', 'draft', 'pending', 'future') AND p.post_content LIKE %s
					ORDER BY p.ID LIMIT 50",
					$last_id,
					'%href="https://%notion.%'
				)
			);
			foreach ( $posts as $post ) {
				$last_id = (int) $post->ID;
				preg_match_all( '/<(?![^>]*notion-child-page)[^>]* id="notion-block-([a-f0-9-]{36})"/', $post->post_content, $blocks );
				Text_Processor::set_current_page( $post->notion_id, $blocks[1] );
				$content = self::resolve_links( $post->post_content );
				if ( $content !== $post->post_content && false !== $wpdb->update( $wpdb->posts, array( 'post_content' => $content ), array( 'ID' => $post->ID ) ) ) {
					++$updated;
					clean_post_cache( $last_id );
				}
			}
			$has_more = 50 === count( $posts );
		} while ( $has_more );
		Text_Processor::set_current_page( '' );
		return $updated;
	}

	/** Links to Notion become links to the posts of the pages, if there are any. WordPress may have reordered the attributes when it saved the post. */
	public static function resolve_links( string $content ): string {
		return preg_replace_callback(
			'~<a\b[^>]*\shref="(https?://[^"]*notion\.[^"]*)"[^>]*>~i',
			static function ( array $matches ): string {
				$href     = html_entity_decode( $matches[1], ENT_QUOTES | ENT_HTML5, 'UTF-8' );
				$resolved = Text_Processor::resolve_href( $href );
				if ( false !== strpos( $resolved, '//www.notion.so/' ) ) {
					return $matches[0];
				}
				return preg_replace( '~\s(?:target|rel)="[^"]*"~i', '', str_replace( '"' . $matches[1] . '"', '"' . esc_url( $resolved ) . '"', $matches[0] ) ) ?? $matches[0];
			},
			$content
		) ?? $content;
	}
}
