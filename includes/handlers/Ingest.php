<?php
declare(strict_types=1);

namespace Foldship\Handlers;

use Foldship\Core\Logger;
use Foldship\Core\Security;
use Foldship\Core\Settings;
use Foldship\Services\Attachment_Processor;
use Foldship\Services\Database_Config;
use Foldship\Services\Incremental_Detector;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Takes pages that a program on another machine has read and rendered, and stores them like the plugin's own.
 *
 * Only administrators may send pages. The program signs in with an application password.
 */
final class Ingest {

	/** Kind of the file that a tag shows, see Attachment_Processor. */
	private const TAGS = array(
		'img'    => 'image',
		'source' => 'video',
		'video'  => 'video',
		'audio'  => 'audio',
		'iframe' => 'pdf',
		'a'      => 'file',
	);

	public static function register_routes(): void {
		$may_import = static fn(): bool => current_user_can( 'manage_options' );
		register_rest_route(
			'foldship/v1',
			'/ingest',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => static fn(): WP_REST_Response => new WP_REST_Response( array( 'version' => FOLDSHIP_VERSION ) ),
					'permission_callback' => $may_import,
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( self::class, 'receive' ),
					'permission_callback' => $may_import,
					'args'                => array(
						'page'   => array(
							'type'       => 'object',
							'required'   => true,
							'properties' => array(
								'id'         => array(
									'type'     => 'string',
									'pattern'  => '^[a-fA-F0-9]{8}-?([a-fA-F0-9]{4}-?){3}[a-fA-F0-9]{12}$',
									'required' => true,
								),
								'properties' => array(
									'type'     => 'object',
									'required' => true,
								),
							),
						),
						'html'   => array(
							'type'     => 'string',
							'required' => true,
						),
						'parent' => array(
							'type'    => 'string',
							'default' => '',
						),
					),
				),
			)
		);
		register_rest_route(
			'foldship/v1',
			'/ingest/(?P<id>[a-f0-9]{32})',
			array(
				'methods'             => 'DELETE',
				'callback'            => array( self::class, 'remove' ),
				'permission_callback' => $may_import,
			)
		);
	}

	/** @return WP_REST_Response|WP_Error */
	public static function receive( WP_REST_Request $request ) {
		$page     = (array) $request['page'];
		$id       = Database_Config::normalize_hex_id( (string) $page['id'] );
		$existing = Integrator::get_post_by_notion_id( $id );
		if ( self::has_own_sync( (string) ( $page['parent']['database_id'] ?? $id ), $existing ) ) {
			return new WP_Error( 'own_sync', 'The plugin syncs this page itself. Disconnect its database in the settings of the plugin first.', array( 'status' => 409 ) );
		}
		$parent    = Database_Config::normalize_hex_id( (string) $request['parent'] );
		$parent_id = '' === $parent ? 0 : Integrator::get_post_by_notion_id( $parent );
		$metadata  = Import_Coordinator::page_metadata( $page, array(), $parent_id );
		if ( ! empty( $metadata['excluded'] ) ) {
			return self::answer( $existing, self::drop( $existing, $id ) ? 'deleted' : 'skipped' );
		}

		$html        = (string) $request['html'];
		$context     = array_intersect_key( Settings::all(), array_flip( array( 'output_format', 'store_external_images', 'iframe_whitelist', 'cover_images' ) ) );
		$fingerprint = Incremental_Detector::fingerprint( $page, $metadata, array( $context, $parent_id, preg_replace( '/\?[^"\s]*X-Amz-[^"\s]*/', '', $html ) ) );
		$is_stored   = $existing > 0 && ! in_array( get_post_status( $existing ), array( 'trash', false ), true );
		if ( $is_stored && get_post_meta( $existing, Incremental_Detector::META_FINGERPRINT, true ) === $fingerprint ) {
			return self::answer( $existing, 'skipped' );
		}

		Attachment_Processor::reset();
		$html = Security::custom_kses( self::store_files( $html ) );
		$html = Integrator::resolve_links( $html );
		// Navigation fills in the pages above whenever somebody looks, so they are always right.
		$html = (string) preg_replace( '~(<nav\b[^>]* class="notion-breadcrumb\b[^>]*>).*?</nav>~s', '$1</nav>', $html );
		$html = Integrator::parent_link( $parent_id, $html ) . $html;
		if ( 'gutenberg' === Settings::get( 'output_format' ) && '' !== $html ) {
			$html = "<!-- wp:html -->\n{$html}\n<!-- /wp:html -->";
		}
		/** This filter is documented in includes/handlers/Import_Coordinator.php */
		$html = (string) apply_filters( 'foldship_content', $html, $page, array() );

		$adopted = 0 === $existing && Settings::get( 'adopt_posts' ) ? Integrator::find_post_to_adopt( $metadata ) : $existing;
		$post_id = Integrator::create_or_update_post( $metadata, $html, Integrator::get_default_author_id(), Database_Config::format_uuid( $id ), $adopted );
		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}
		Integrator::apply_featured_image( $post_id, $metadata );
		Post_Languages::apply( $post_id, $metadata, $parent_id );
		Field_Writer::write( $post_id, $metadata );
		Field_Writer::write_meta( $post_id, '_notion_parent_post_id', $parent_id > 0 ? $parent_id : '' );
		if ( ! empty( $metadata['translations'] ) ) {
			Post_Languages::connect_translations();
		}

		$is_complete = self::is_complete( $post_id );
		update_post_meta( $post_id, '_notion_last_edited_time', (string) ( $page['last_edited_time'] ?? '' ) );
		update_post_meta( $post_id, Incremental_Detector::META_FINGERPRINT, $is_complete ? $fingerprint : '' );
		/** This action is documented in includes/handlers/Import_Coordinator.php */
		do_action( 'foldship_page_imported', $post_id, $page, $metadata, 0 === $adopted );
		if ( ! $is_complete ) {
			return new WP_Error( 'files', sprintf( '%d files could not be copied to the media library. The log of the plugin says why.', Attachment_Processor::failure_count() ), array( 'status' => 502 ) );
		}
		return self::answer( $post_id, 0 === $adopted ? 'imported' : 'updated' );
	}

	/** @return WP_REST_Response|WP_Error */
	public static function remove( WP_REST_Request $request ) {
		$id      = (string) $request['id'];
		$post_id = Integrator::get_post_by_notion_id( $id );
		if ( self::has_own_sync( '', $post_id ) ) {
			return new WP_Error( 'own_sync', 'The plugin syncs this page itself.', array( 'status' => 409 ) );
		}
		return self::answer( $post_id, self::drop( $post_id, $id ) ? 'deleted' : 'skipped' );
	}

	/** Remove the post of a page that should no longer have one, unless that was already done. */
	private static function drop( int $post_id, string $page_id ): bool {
		return $post_id > 0 && 'trash' !== get_post_status( $post_id ) && '' === get_post_meta( $post_id, '_notion_trashed', true ) && Integrator::remove_post( $post_id, $page_id );
	}

	private static function answer( int $post_id, string $result ): WP_REST_Response {
		return new WP_REST_Response(
			array(
				'id'     => $post_id,
				// Other pages link to this one in Notion until everybody can see it.
				'url'    => 'publish' === get_post_status( $post_id ) ? (string) get_permalink( $post_id ) : '',
				'result' => $result,
			)
		);
	}

	/** Two syncs of the same page would undo each other's work. */
	private static function has_own_sync( string $database_id, int $post_id ): bool {
		$synced_from = $post_id > 0 ? (string) get_post_meta( $post_id, Database_Config::META_DATABASE_ID, true ) : '';
		return null !== Database_Config::find( $database_id ) || ( '' !== $synced_from && null !== Database_Config::find( $synced_from ) );
	}

	/** Files at Notion expire, so a page without them is sent again, but not forever. */
	private static function is_complete( int $post_id ): bool {
		$attempts = Attachment_Processor::failure_count() > 0 ? (int) get_post_meta( $post_id, '_notion_media_attempts', true ) + 1 : 0;
		Field_Writer::write_meta( $post_id, '_notion_media_attempts', $attempts > 0 ? $attempts : '' );
		if ( $attempts > 0 ) {
			Logger::warning_log( sprintf( 'Post %d has %d files that could not be stored in the media library (attempt %d)', $post_id, Attachment_Processor::failure_count(), $attempts ), 'Media' );
		}
		return 0 === $attempts || $attempts >= Import_Coordinator::MAX_MEDIA_ATTEMPTS;
	}

	/** Copy the files of a page to the media library and use their new addresses. */
	private static function store_files( string $html ): string {
		$tags  = '~(?<figure><figure\b[^>]*\sclass="wp-block-image\b[^>]*>)?<(?<tag>' . implode( '|', array_keys( self::TAGS ) ) . ')\b[^>]*?\s(?:src|href)="(?<url>[^"]+)"[^>]*>(?=(?:<span class="notion-file-name">(?<name>[^<]+))?)~i';
		$files = array();
		preg_match_all( $tags, $html, $matches, PREG_SET_ORDER );
		foreach ( $matches as $match ) {
			$files[] = self::file( $match );
		}
		Attachment_Processor::prefetch( $files, (int) Settings::get( 'concurrent_requests' ) );
		return (string) preg_replace_callback(
			$tags,
			static function ( array $parts ): string {
				$attachment = Attachment_Processor::resolve_attachment( ...array_values( self::file( $parts ) ) );
				if ( 0 === $attachment ) {
					return $parts[0];
				}
				$source = '' !== $parts['figure'] ? wp_get_attachment_image_src( $attachment, 'large' ) : false;
				$html   = str_replace( '"' . $parts['url'] . '"', '"' . esc_url( $source ? $source[0] : (string) wp_get_attachment_url( $attachment ) ) . '"', $parts[0] );
				if ( ! $source ) {
					return $html;
				}
				// WordPress adds the dimensions, srcset and lazy loading when it sees the wp-image class.
				return substr( str_replace( 'class="wp-block-image', 'class="wp-block-image size-large', $html ), 0, -1 ) . ' class="wp-image-' . $attachment . '">';
			},
			$html
		);
	}

	/**
	 * @param array<int|string, string> $parts See store_files().
	 * @return array{url: string, name: string, alt: string, kind: string}
	 */
	private static function file( array $parts ): array {
		$decode = static fn( string $text ): string => html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$url    = $decode( $parts['url'] );
		$kind   = self::TAGS[ strtolower( $parts['tag'] ) ];
		$name   = $decode( $parts['name'] ?? '' );
		if ( '' === $name && 'image' !== $kind ) {
			$name = rawurldecode( basename( (string) wp_parse_url( $url, PHP_URL_PATH ) ) );
		}
		return array(
			'url'  => $url,
			'name' => $name,
			'alt'  => preg_match( '/ alt="([^"]*)"/', $parts[0], $text ) ? $decode( $text[1] ) : '',
			'kind' => $kind,
		);
	}
}
