<?php
declare(strict_types=1);

namespace Foldship\Handlers;

use Foldship\Services\Attachment_Processor;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Stores the Notion properties that are not part of the post itself: terms, custom fields, SEO data, and whether it is sticky. */
class Field_Writer {

	/** SEO plugins, by a constant each one defines, and where they keep their data. */
	private const SEO_PLUGINS = array(
		'WPSEO_VERSION'             => array(
			'name'        => 'Yoast SEO',
			'title'       => '_yoast_wpseo_title',
			'description' => '_yoast_wpseo_metadesc',
			'keyword'     => '_yoast_wpseo_focuskw',
		),
		'RANK_MATH_VERSION'         => array(
			'name'        => 'Rank Math',
			'title'       => 'rank_math_title',
			'description' => 'rank_math_description',
			'keyword'     => 'rank_math_focus_keyword',
		),
		'SEOPRESS_VERSION'          => array(
			'name'        => 'SEOPress',
			'title'       => '_seopress_titles_title',
			'description' => '_seopress_titles_desc',
			'keyword'     => '_seopress_analysis_target_kw',
		),
		'THE_SEO_FRAMEWORK_VERSION' => array(
			'name'        => 'The SEO Framework',
			'title'       => '_genesis_title',
			'description' => '_genesis_description',
		),
		// Has a table of its own, see write_aioseo().
		'AIOSEO_VERSION'            => array(
			'name' => 'All in One SEO',
		),
	);

	/** @param array<string, mixed> $metadata See Metadata_Extractor. */
	public static function write( int $post_id, array $metadata ): void {
		self::write_terms( $post_id, $metadata );
		$custom_fields = $metadata['custom_fields'] ?? array();
		$custom_files  = $metadata['custom_files'] ?? array();
		$acf_fields    = ( $custom_fields || $custom_files ) ? self::acf_fields( $post_id ) : array();
		foreach ( $custom_fields as $name => $value ) {
			self::write_field( $post_id, (string) $name, $value, $acf_fields );
		}
		foreach ( $custom_files as $name => $url ) {
			self::write_field( $post_id, (string) $name, self::stored_file( $url, (string) ( $metadata['title'] ?? '' ) ), $acf_fields );
		}
		if ( isset( $metadata['sticky'] ) && 'post' === get_post_type( $post_id ) ) {
			$metadata['sticky'] ? stick_post( $post_id ) : unstick_post( $post_id );
		}
		$keys = self::seo_plugin();
		if ( ! empty( $metadata['seo'] ) && 'All in One SEO' === ( $keys['name'] ?? '' ) ) {
			self::write_aioseo( $post_id, $metadata['seo'] );
		}
		foreach ( $metadata['seo'] ?? array() as $field => $value ) {
			if ( isset( $keys[ $field ] ) ) {
				self::write_meta( $post_id, $keys[ $field ], $value );
			}
		}
	}

	/** @return array<string, string> Name and meta keys of the active SEO plugin, or nothing. */
	public static function seo_plugin(): array {
		foreach ( self::SEO_PLUGINS as $constant => $plugin ) {
			if ( defined( $constant ) ) {
				return $plugin;
			}
		}
		return array();
	}

	/** @param array<string, string> $seo Title, description and keyword, as far as the database has them. */
	private static function write_aioseo( int $post_id, array $seo ): void {
		$model = '\\AIOSEO\\Plugin\\Common\\Models\\Post';
		if ( ! is_callable( array( $model, 'getPost' ) ) || ! is_callable( array( $model, 'getKeyphrasesDefaults' ) ) ) {
			return;
		}
		$row          = $model::getPost( $post_id );
		$row->post_id = $post_id;
		foreach ( array_intersect_key( $seo, array_flip( array( 'title', 'description' ) ) ) as $field => $value ) {
			$row->$field = '' === $value ? null : $value;
		}
		if ( isset( $seo['keyword'] ) ) {
			$keyphrases                   = $model::getKeyphrasesDefaults( $row->keyphrases );
			$keyphrases->focus->keyphrase = $seo['keyword'];
			$row->keyphrases              = $keyphrases;
			// Since version 5.
			$row->focus_keyword = '' === $seo['keyword'] ? null : $seo['keyword'];
		}
		$row->save();
	}

	/** @param array<string, mixed> $metadata */
	private static function write_terms( int $post_id, array $metadata ): void {
		$post_type = (string) get_post_type( $post_id );
		$managed   = $metadata['managed'] ?? array( 'categories', 'tags' );
		if ( in_array( 'categories', $managed, true ) && is_object_in_taxonomy( $post_type, 'category' ) ) {
			wp_set_post_categories( $post_id, self::term_ids( $metadata['categories'] ?? array(), 'category', $post_id ) );
		}
		if ( in_array( 'tags', $managed, true ) && is_object_in_taxonomy( $post_type, 'post_tag' ) ) {
			wp_set_object_terms( $post_id, self::term_ids( $metadata['tags'] ?? array(), 'post_tag', $post_id ), 'post_tag' );
		}
		foreach ( $metadata['taxonomies'] ?? array() as $taxonomy => $names ) {
			if ( is_object_in_taxonomy( $post_type, (string) $taxonomy ) ) {
				wp_set_object_terms( $post_id, self::term_ids( $names, (string) $taxonomy, $post_id ), (string) $taxonomy );
			}
		}
	}

	/**
	 * Missing terms are created. "Recipes > Cakes" is the category "Cakes" in "Recipes".
	 *
	 * @param array<int, string> $names
	 * @return array<int, int>
	 */
	private static function term_ids( array $names, string $taxonomy, int $post_id ): array {
		$ids = array();
		foreach ( $names as $name ) {
			$id   = 0;
			$path = is_taxonomy_hierarchical( $taxonomy ) ? array_map( 'trim', explode( ' > ', $name ) ) : array( $name );
			foreach ( $path as $step ) {
				$parent = $id;
				$id     = Post_Languages::term_id( $step, $taxonomy, $post_id, $parent );
				if ( 0 === $id ) {
					$term = term_exists( $step, $taxonomy, $parent > 0 ? $parent : null );
					$term = $term ? $term : wp_insert_term( wp_slash( $step ), $taxonomy, array( 'parent' => $parent ) );
					$id   = is_array( $term ) ? (int) $term['term_id'] : 0;
				}
				if ( 0 === $id ) {
					break;
				}
			}
			$ids[] = $id;
		}
		return array_filter( $ids );
	}

	/** @return int|string Attachment ID, or the address of a file that stays on another site. */
	private static function stored_file( string $url, string $title ) {
		if ( '' === $url ) {
			return '';
		}
		$is_image      = 0 === strpos( (string) wp_check_filetype( (string) wp_parse_url( $url, PHP_URL_PATH ) )['type'], 'image/' );
		$attachment_id = Attachment_Processor::resolve_attachment( $url, '', $title, $is_image ? 'image' : 'file', true );
		return $attachment_id > 0 ? $attachment_id : ( Attachment_Processor::is_notion_temp_url( $url ) ? '' : esc_url_raw( $url ) );
	}

	/**
	 * @param mixed                               $value
	 * @param array<string, array<string, mixed>> $acf_fields
	 */
	private static function write_field( int $post_id, string $name, $value, array $acf_fields ): void {
		$field = $acf_fields[ $name ] ?? null;
		if ( null === $field ) {
			self::write_meta( $post_id, $name, $value );
			return;
		}
		if ( 'date_picker' === $field['type'] || 'date_time_picker' === $field['type'] ) {
			$time  = '' === $value ? false : date_create_immutable( (string) $value, wp_timezone() );
			$value = $time ? $time->setTimezone( wp_timezone() )->format( 'date_picker' === $field['type'] ? 'Ymd' : 'Y-m-d H:i:s' ) : '';
		} elseif ( 'checkbox' === $field['type'] || ! empty( $field['multiple'] ) ) {
			$value = '' === $value ? array() : explode( ',', (string) $value );
		}
		update_field( $field['key'], wp_slash( $value ), $post_id );
	}

	/**
	 * Fields made with Advanced Custom Fields expect a format of their own for some types.
	 *
	 * @return array<string, array<string, mixed>> Keyed by field name.
	 */
	private static function acf_fields( int $post_id ): array {
		if ( ! function_exists( 'acf_get_field_groups' ) || ! function_exists( 'acf_get_fields' ) || ! function_exists( 'update_field' ) ) {
			return array();
		}
		$fields = array();
		foreach ( acf_get_field_groups( array( 'post_id' => $post_id ) ) as $group ) {
			foreach ( acf_get_fields( $group ) as $field ) {
				if ( isset( $field['name'] ) && ! isset( $fields[ $field['name'] ] ) ) {
					$fields[ $field['name'] ] = $field;
				}
			}
		}
		return $fields;
	}

	/** @param mixed $value An empty string removes the field. */
	public static function write_meta( int $post_id, string $name, $value ): void {
		if ( '' === $value ) {
			// WordPress would search the database even for a field it knows to be missing.
			if ( metadata_exists( 'post', $post_id, $name ) ) {
				delete_post_meta( $post_id, $name );
			}
		} else {
			update_post_meta( $post_id, $name, wp_slash( $value ) );
		}
	}
}
