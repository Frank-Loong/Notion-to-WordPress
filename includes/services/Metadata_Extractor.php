<?php
declare(strict_types=1);

namespace Foldship\Services;

use Foldship\Core\Settings;
use Foldship\Core\Text_Processor;
use Foldship\Utils\Helper;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Turns a page's Notion properties into the values WordPress stores. */
class Metadata_Extractor {

	/** Types with which NotionNext sets up its own site. Such rows are not content. */
	public const SITE_TYPES = array( 'menu', 'submenu', 'notice', 'config' );

	/**
	 * Pure function of its arguments: it reads no posts and creates no terms.
	 *
	 * `managed` lists the fields that exist in the Notion database. Those follow
	 * Notion even when emptied there; all others keep their WordPress value.
	 *
	 * @param array<string, mixed>              $page
	 * @param array<string, string>             $field_mapping Names of the properties by field; none uses the common names.
	 * @param array<int, array<string, string>> $custom_field_mappings
	 * @param array<string, string>             $defaults      `post_type` and `post_status` of pages without such a property.
	 * @param array<string, string>             $status_names  Values of the status property by WordPress status.
	 * @return array<string, mixed>
	 */
	public static function extract_page_metadata( array $page, array $field_mapping = array(), array $custom_field_mappings = array(), array $defaults = array(), array $status_names = Settings::STATUS_NAMES ): array {
		$properties = $page['properties'] ?? array();
		$found      = array();
		$mapping    = self::resolve_field_mapping( $field_mapping );
		foreach ( $mapping as $field => $names ) {
			$found[ $field ] = Property_Formatter::find( $properties, $names );
		}
		// Values that Notion could not provide leave the post as it is. A new one stays a draft while its status or password is unknown.
		$unknown = array_filter( $found, static fn( ?array $property ): bool => null !== $property && ! Property_Formatter::is_available( $property ) );
		$found   = array_replace( $found, array_fill_keys( array_keys( $unknown ), null ) );
		if ( isset( $unknown['status'] ) || isset( $unknown['password'] ) ) {
			$found['status']         = null;
			$defaults['post_status'] = 'draft';
		}
		$product = array_filter( array_intersect_key( $found, array_flip( Settings::PRODUCT_FIELDS ) ) );
		$found   = array_diff_key( $found, array_flip( Settings::PRODUCT_FIELDS ) );
		foreach ( array( 'sticky', 'comments' ) as $field ) {
			// A text with such a name is a note, not a switch.
			if ( null === self::is_checked( $found[ $field ] ) ) {
				$found[ $field ] = null;
			}
		}
		$text = static fn( string $field ): string => isset( $found[ $field ] ) ? trim( Property_Formatter::to_text( $found[ $field ] ) ) : '';

		$type     = $text( 'post_type' );
		$is_site  = in_array( strtolower( $type ), self::SITE_TYPES, true ) && '' === Helper::find_post_type( $type );
		$title    = $text( 'title' );
		$metadata = array(
			'title'          => '' !== $title ? $title : self::extract_page_title( $page ),
			'status'         => isset( $found['status'] ) ? self::status( $found['status'], $status_names ) : ( $defaults['post_status'] ?? 'draft' ),
			'post_type'      => Helper::normalize_post_type( $is_site ? '' : ( '' !== $type ? $type : ( $defaults['post_type'] ?? '' ) ) ),
			'date'           => isset( $found['date'] ) ? Property_Formatter::to_iso_date( $found['date'] ) : '',
			'modified'       => (string) ( $page['last_edited_time'] ?? '' ),
			'excerpt'        => $text( 'excerpt' ),
			'featured_image' => self::first_file_url( $found['featured_image'] ?? null ),
			// Used without a featured image, unless that field was left blank in the settings.
			'cover'          => array_filter( $mapping['featured_image'] ) ? self::first_file_url( array( 'files' => array( $page['cover'] ?? array() ) ) ) : '',
			'categories'     => self::option_names( $found['categories'] ?? null ),
			'tags'           => self::option_names( $found['tags'] ?? null ),
		);

		if ( '' !== $text( 'slug' ) ) {
			$metadata['slug'] = $text( 'slug' );
		}
		if ( isset( $found['author'] ) ) {
			$metadata['author'] = self::people( $found['author'] );
		}
		foreach ( array( 'sticky', 'comments' ) as $field ) {
			if ( isset( $found[ $field ] ) ) {
				$metadata[ $field ] = self::is_checked( $found[ $field ] );
			}
		}
		if ( '' !== $text( 'language' ) ) {
			$metadata['language'] = $text( 'language' );
		}
		if ( isset( $found['translations']['relation'] ) ) {
			$metadata['translations'] = array_column( $found['translations']['relation'], 'id' );
		}
		foreach ( array( 'title', 'description', 'keyword' ) as $field ) {
			if ( isset( $found[ 'seo_' . $field ] ) ) {
				$metadata['seo'][ $field ] = $text( 'seo_' . $field );
			}
		}

		$password = $text( 'password' );
		if ( '' !== $password ) {
			$metadata['password'] = $password;
			if ( 'draft' === $metadata['status'] ) {
				$metadata['status'] = 'publish';
			}
			$found['status'] = $found['password'];
		}
		if ( $custom_field_mappings ) {
			$metadata += self::extract_custom_fields( $properties, $custom_field_mappings );
		}
		if ( $product && 'product' === $metadata['post_type'] ) {
			$metadata['product'] = self::extract_product( $product );
		}
		if ( '' === Helper::find_post_type( $type ) ) {
			// "Tutorial" says something about the text, but nothing about the post.
			$found['post_type'] = null;
		}
		$metadata['managed'] = array_keys( array_filter( $found, 'is_array' ) );
		if ( $is_site ) {
			$metadata['excluded'] = true;
		}
		return $metadata;
	}

	/**
	 * Names of all properties that extract_page_metadata() looks for.
	 *
	 * @param array<string, mixed>              $field_mapping
	 * @param array<int, array<string, string>> $custom_field_mappings
	 * @return array<int, string>
	 */
	public static function property_names( array $field_mapping, array $custom_field_mappings ): array {
		$names = array_merge( ...array_values( self::resolve_field_mapping( $field_mapping ) ) );
		foreach ( $custom_field_mappings as $mapping ) {
			$names = array_merge( $names, array_map( 'trim', explode( ',', (string) ( $mapping['notion_property'] ?? '' ) ) ) );
		}
		return array_values( array_unique( array_filter( $names ) ) );
	}

	/**
	 * Missing entries use the common names; entries left blank by the user stay disabled.
	 *
	 * @param array<string, mixed> $field_mapping
	 * @return array<string, array<int, string>>
	 */
	private static function resolve_field_mapping( array $field_mapping ): array {
		return array_map(
			static fn( $names ): array => array_map( 'trim', is_array( $names ) ? $names : explode( ',', (string) $names ) ),
			array_merge( Settings::FIELD_NAMES, array_intersect_key( $field_mapping, Settings::FIELD_NAMES ) )
		);
	}

	/**
	 * @param array<string, mixed>  $property A checked box publishes the page.
	 * @param array<string, string> $names
	 */
	private static function status( array $property, array $names ): string {
		$checked = self::is_checked( $property );
		if ( null !== $checked ) {
			return $checked ? 'publish' : 'draft';
		}
		$value = mb_strtolower( trim( Property_Formatter::to_text( $property ) ) );
		foreach ( $names as $status => $values ) {
			if ( '' !== $value && in_array( $value, self::words( $values ), true ) ) {
				return $status;
			}
		}
		return 'draft';
	}

	/** @return array<int, string> Values entered with commas between them, in lower case. */
	private static function words( string $values ): array {
		return array_values( array_filter( array_map( 'trim', explode( ',', str_replace( '，', ',', mb_strtolower( $values ) ) ) ), static fn( string $word ): bool => '' !== $word ) );
	}

	/**
	 * Whether a property has one of the values. Without values, it only has to be filled in. A checkbox has to be checked.
	 *
	 * @param array<string, mixed> $property
	 * @return bool|null Null if Notion could not provide the value.
	 */
	public static function matches( array $property, string $values ): ?bool {
		if ( ! Property_Formatter::is_available( $property ) ) {
			return null;
		}
		$words   = self::words( $values );
		$checked = self::is_checked( $property );
		$found   = array_map( 'mb_strtolower', self::option_names( $property ) );
		return $checked ?? ( $words ? array() !== array_intersect( $found, $words ) : array() !== $found );
	}

	/** @param array<string, mixed>|null $property */
	private static function is_checked( ?array $property ): ?bool {
		return $property['checkbox'] ?? $property['formula']['boolean'] ?? null;
	}

	/**
	 * Names by which WordPress may know the first person of a property.
	 *
	 * @param array<string, mixed> $property
	 * @return array<int, string>
	 */
	private static function people( array $property ): array {
		$people = $property['people'] ?? array_filter( array( $property['created_by'] ?? $property['last_edited_by'] ?? array() ) );
		// A property can also name groups, which have no email address.
		$people = array_values( array_filter( $people, static fn( array $person ): bool => 'group' !== ( $person['object'] ?? '' ) ) );
		if ( $people ) {
			return array_values( array_filter( array( $people[0]['person']['email'] ?? '', $people[0]['name'] ?? '' ) ) );
		}
		$text = trim( Property_Formatter::to_text( $property ) );
		return '' === $text ? array() : array( $text );
	}

	/** @param array<string, mixed>|null $property */
	private static function first_file_url( ?array $property ): string {
		return self::file_urls( $property )[0] ?? '';
	}

	/**
	 * @param array<string, mixed>|null $property
	 * @return array<int, string>
	 */
	private static function file_urls( ?array $property ): array {
		if ( 'url' === ( $property['type'] ?? '' ) ) {
			return array_filter( array( (string) $property['url'] ) );
		}
		$urls = array_map( static fn( array $file ): string => (string) ( $file['file']['url'] ?? $file['external']['url'] ?? '' ), $property['files'] ?? array() );
		return array_values( array_filter( $urls ) );
	}

	/**
	 * @param array<string, array<string, mixed>> $properties The properties of Settings::PRODUCT_FIELDS that the database has.
	 * @return array<string, mixed> Their values. Numbers are text; without a value, it is empty.
	 */
	private static function extract_product( array $properties ): array {
		$product = array();
		foreach ( $properties as $field => $property ) {
			$text = trim( Property_Formatter::to_text( $property ) );
			if ( 'gallery' === $field ) {
				$product[ $field ] = self::file_urls( $property );
			} elseif ( 'sku' === $field ) {
				$product[ $field ] = $text;
			} elseif ( 'stock' === $field && null !== self::is_checked( $property ) ) {
				$product[ $field ] = self::is_checked( $property );
			} else {
				$product[ $field ] = (string) ( Property_Formatter::to_number( $property ) ?? ( is_numeric( $text ) ? $text : '' ) );
			}
		}
		return $product;
	}

	/**
	 * @param array<string, mixed>|null $property
	 * @return array<int, string>
	 */
	private static function option_names( ?array $property ): array {
		if ( null === $property ) {
			return array();
		}
		$names = isset( $property['multi_select'] ) ? array_column( $property['multi_select'], 'name' ) : array( Property_Formatter::to_text( $property ) );
		return array_values( array_filter( array_map( 'trim', $names ), static fn( string $name ): bool => '' !== $name ) );
	}

	/**
	 * @param array<string, array<string, mixed>> $properties
	 * @param array<int, array<string, string>>   $mappings
	 * @return array{custom_fields: array<string, mixed>, custom_files: array<string, string>, taxonomies: array<string, array<int, string>>} Empty values were cleared in Notion.
	 */
	private static function extract_custom_fields( array $properties, array $mappings ): array {
		$fields     = array();
		$files      = array();
		$taxonomies = array();
		foreach ( $mappings as $mapping ) {
			$wp_field = $mapping['wp_field'] ?? '';
			$property = Property_Formatter::find( $properties, array_map( 'trim', explode( ',', (string) ( $mapping['notion_property'] ?? '' ) ) ) );
			if ( '' === $wp_field || null === $property || ! Property_Formatter::is_available( $property ) ) {
				continue;
			}
			switch ( $mapping['field_type'] ?? 'text' ) {
				case 'taxonomy':
					$taxonomies[ $wp_field ] = self::option_names( $property );
					continue 2;
				case 'file':
					$files[ $wp_field ] = self::first_file_url( $property );
					continue 2;
				case 'number':
					$value = Property_Formatter::to_number( $property ) ?? '';
					break;
				case 'date':
					$value = Property_Formatter::to_iso_date( $property );
					break;
				case 'checkbox':
					$value = self::is_checked( $property ) ? '1' : '0';
					break;
				case 'multi_select':
					$value = implode( ',', self::option_names( $property ) );
					break;
				case 'rich_text':
					$value = isset( $property['rich_text'] ) ? Text_Processor::extract_rich_text_complete( $property['rich_text'] ) : Property_Formatter::to_text( $property );
					break;
				default:
					$value = Property_Formatter::to_text( $property );
			}
			$fields[ $wp_field ] = $value;
		}
		return array(
			'custom_fields' => $fields,
			'custom_files'  => $files,
			'taxonomies'    => $taxonomies,
		);
	}

	/** @param array<string, mixed> $page */
	private static function extract_page_title( array $page ): string {
		foreach ( $page['properties'] ?? array() as $property ) {
			if ( 'title' === ( $property['type'] ?? '' ) || isset( $property['title'] ) ) {
				$title = trim( Property_Formatter::to_text( array( 'type' => 'title' ) + $property ) );
				if ( '' !== $title ) {
					return $title;
				}
			}
		}
		/* translators: %s: last characters of the Notion page ID. */
		return sprintf( __( 'Untitled %s', 'foldship' ), substr( Database_Config::normalize_hex_id( (string) ( $page['id'] ?? '' ) ), -8 ) );
	}
}
