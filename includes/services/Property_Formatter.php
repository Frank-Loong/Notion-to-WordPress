<?php
declare(strict_types=1);

namespace NTWP\Services;

use NTWP\Core\Text_Processor;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Reads any Notion property value as plain text, as HTML, or as a raw value. */
class Property_Formatter {

	/**
	 * Find a property by one of several names; exact names win over case differences.
	 *
	 * @param array<string, array<string, mixed>> $properties
	 * @param array<int, string>                  $names
	 * @return array<string, mixed>|null
	 */
	public static function find( array $properties, array $names ): ?array {
		foreach ( $names as $name ) {
			if ( '' === $name ) {
				continue;
			}
			if ( isset( $properties[ $name ] ) ) {
				return $properties[ $name ];
			}
			foreach ( $properties as $key => $property ) {
				if ( 0 === strcasecmp( (string) $key, $name ) ) {
					return $property;
				}
			}
		}
		return null;
	}

	/** @param array<string, mixed> $property */
	public static function to_text( array $property ): string {
		$type  = (string) ( $property['type'] ?? array_key_first( array_diff_key( $property, array( 'id' => 1 ) ) ) );
		$value = $property[ $type ] ?? null;
		if ( null === $value || array() === $value ) {
			return '';
		}

		switch ( $type ) {
			case 'title':
			case 'rich_text':
				return Text_Processor::get_text_from_rich_text( $value );
			case 'select':
			case 'status':
				return (string) ( $value['name'] ?? '' );
			case 'multi_select':
				return implode( ', ', array_column( $value, 'name' ) );
			case 'checkbox':
			case 'boolean':
				return $value ? '✓' : '';
			case 'date':
				$start = self::format_date( (string) ( $value['start'] ?? '' ) );
				$end   = self::format_date( (string) ( $value['end'] ?? '' ) );
				return '' === $end ? $start : $start . ' → ' . $end;
			case 'created_time':
			case 'last_edited_time':
				return self::format_date( (string) $value );
			case 'people':
				return implode( ', ', array_filter( array_map( array( self::class, 'person_name' ), $value ) ) );
			case 'created_by':
			case 'last_edited_by':
				return self::person_name( $value );
			case 'files':
				return implode( ', ', array_column( $value, 'name' ) );
			case 'relation':
				return implode( ', ', array_filter( array_map( static fn( array $item ): string => Text_Processor::get_linked_title( (string) ( $item['id'] ?? '' ) ), $value ) ) );
			case 'unique_id':
				return ( empty( $value['prefix'] ) ? '' : $value['prefix'] . '-' ) . ( $value['number'] ?? '' );
			case 'place':
				return (string) ( $value['name'] ?? $value['address'] ?? '' );
			case 'verification':
				return 'verified' === ( $value['state'] ?? '' ) ? '✓' : '';
			case 'formula':
				return self::to_text( $value );
			case 'rollup':
				return 'array' === ( $value['type'] ?? '' )
					? implode( ', ', array_filter( array_map( array( self::class, 'to_text' ), $value['array'] ?? array() ), static fn( string $text ): bool => '' !== $text ) )
					: self::to_text( $value );
			case 'string':
			case 'number':
			case 'url':
			case 'email':
			case 'phone_number':
				return is_scalar( $value ) ? (string) $value : '';
			default:
				return '';
		}
	}

	/** @param array<string, mixed> $property */
	public static function to_html( array $property ): string {
		$type  = (string) ( $property['type'] ?? '' );
		$value = $property[ $type ] ?? null;
		if ( null === $value || array() === $value ) {
			return '';
		}

		switch ( $type ) {
			case 'title':
			case 'rich_text':
				return Text_Processor::extract_rich_text_complete( $value );
			case 'select':
			case 'status':
				return self::tag( $value, 'notion-tag notion-tag-' . $type );
			case 'multi_select':
				return implode( ' ', array_map( static fn( array $option ): string => self::tag( $option, 'notion-tag notion-tag-multi' ), $value ) );
			case 'checkbox':
				return $value
					? '<span class="notion-checkbox-checked">✓</span>'
					: '<span class="notion-checkbox-unchecked">☐</span>';
			case 'url':
				$label = (string) preg_replace( '#^https?://(www\.)?#', '', rtrim( (string) $value, '/' ) );
				$label = mb_strlen( $label ) > 48 ? mb_substr( $label, 0, 47 ) . '…' : $label;
				return '<a href="' . esc_url( (string) $value ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $label ) . '</a>';
			case 'email':
				return '<a href="' . esc_url( 'mailto:' . $value ) . '">' . esc_html( (string) $value ) . '</a>';
			case 'phone_number':
				return '<a href="' . esc_url( 'tel:' . preg_replace( '/[^0-9+]/', '', (string) $value ) ) . '">' . esc_html( (string) $value ) . '</a>';
			case 'files':
				$links = array();
				foreach ( $value as $file ) {
					$name    = (string) ( $file['name'] ?? '' );
					$url     = Attachment_Processor::resolve_url( (string) ( $file['file']['url'] ?? $file['external']['url'] ?? '' ), $name, '', 'file' );
					$links[] = '' === $url ? esc_html( $name ) : '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( '' !== $name ? $name : basename( (string) wp_parse_url( $url, PHP_URL_PATH ) ) ) . '</a>';
				}
				return implode( ', ', $links );
			case 'relation':
				$links = array();
				foreach ( $value as $item ) {
					$title = Text_Processor::get_linked_title( (string) ( $item['id'] ?? '' ) );
					if ( '' !== $title ) {
						$links[] = '<a href="' . esc_url( Text_Processor::resolve_href( 'https://www.notion.so/' . Database_Config::normalize_hex_id( (string) $item['id'] ) ) ) . '">' . esc_html( $title ) . '</a>';
					}
				}
				return implode( ', ', $links );
			default:
				return esc_html( self::to_text( $property ) );
		}
	}

	/**
	 * @param array<string, mixed> $property
	 * @return int|float|null
	 */
	public static function to_number( array $property ) {
		$value = $property[ $property['type'] ?? '' ] ?? null;
		if ( is_array( $value ) ) {
			$value = $value['number'] ?? null;
		}
		return is_numeric( $value ) ? $value + 0 : null;
	}

	/** ISO 8601 start of a date-like property, exactly as Notion returned it. */
	public static function to_iso_date( array $property ): string {
		$type  = (string) ( $property['type'] ?? '' );
		$value = $property[ $type ] ?? null;
		if ( 'formula' === $type || 'rollup' === $type ) {
			$value = $value['date'] ?? null;
		}
		return is_array( $value ) ? (string) ( $value['start'] ?? '' ) : ( is_string( $value ) && in_array( $type, array( 'created_time', 'last_edited_time' ), true ) ? $value : '' );
	}

	/** Dates without a time stay as they are; times are shown in the site's timezone. */
	private static function format_date( string $iso ): string {
		if ( false === strpos( $iso, 'T' ) ) {
			return $iso;
		}
		$timestamp = strtotime( $iso );
		return false === $timestamp ? $iso : (string) wp_date( 'Y-m-d H:i', $timestamp );
	}

	/** @param array<string, mixed> $user */
	private static function person_name( array $user ): string {
		return (string) ( $user['name'] ?? '' );
	}

	/** @param array<string, mixed> $option */
	private static function tag( array $option, string $class_name ): string {
		$color = (string) ( $option['color'] ?? '' );
		if ( '' !== $color && 'default' !== $color ) {
			$class_name .= ' notion-tag-' . $color;
		}
		return '<span class="' . esc_attr( $class_name ) . '">' . esc_html( (string) ( $option['name'] ?? '' ) ) . '</span>';
	}
}
