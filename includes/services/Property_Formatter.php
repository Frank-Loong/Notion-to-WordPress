<?php
declare(strict_types=1);

namespace Foldship\Services;

use DateTimeImmutable;
use Foldship\Core\Text_Processor;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Reads any Notion property value as plain text, as HTML, or as a raw value. */
class Property_Formatter {

	/** What stands before an amount of money, by Notion's name for the currency. */
	private const CURRENCIES = array(
		'dollar'             => '$',
		'australian_dollar'  => 'A$',
		'canadian_dollar'    => 'CA$',
		'singapore_dollar'   => 'S$',
		'hong_kong_dollar'   => 'HK$',
		'new_zealand_dollar' => 'NZ$',
		'new_taiwan_dollar'  => 'NT$',
		'euro'               => '€',
		'pound'              => '£',
		'yen'                => '¥',
		'yuan'               => '¥',
		'ruble'              => '₽',
		'rupee'              => '₹',
		'won'                => '₩',
		'real'               => 'R$',
		'lira'               => '₺',
		'rupiah'             => 'Rp ',
		'franc'              => 'CHF ',
		'krona'              => 'SEK ',
		'norwegian_krone'    => 'NOK ',
		'danish_krone'       => 'DKK ',
		'mexican_peso'       => 'MX$',
		'rand'               => 'R ',
		'zloty'              => 'zł ',
		'baht'               => '฿',
		'forint'             => 'HUF ',
		'koruna'             => 'Kč ',
		'shekel'             => '₪',
		'chilean_peso'       => 'CLP ',
		'philippine_peso'    => '₱',
		'dirham'             => 'AED ',
		'colombian_peso'     => 'COP ',
		'riyal'              => 'SAR ',
		'ringgit'            => 'RM ',
		'leu'                => 'RON ',
		'argentine_peso'     => 'ARS ',
		'uruguayan_peso'     => 'UYU ',
		'peruvian_sol'       => 'S/ ',
		'vietnamese_dong'    => '₫',
		'pakistani_rupee'    => 'PKR ',
		'nigerian_naira'     => '₦',
		'bitcoin'            => '₿',
	);

	/** Formats of the dates in a view; other ones appear as 2026-01-31. */
	private const DATE_FORMATS = array(
		'month_day_year' => 'm/d/Y',
		'day_month_year' => 'd/m/Y',
		'year_month_day' => 'Y/m/d',
	);
	private const TIME_FORMATS = array(
		'12_hour' => ' g:i A',
		'hidden'  => '',
	);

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

	/**
	 * Whether Notion could provide the value. It gives up on formulas and rollups that depend on too many pages.
	 *
	 * @param array<string, mixed> $property
	 */
	public static function is_available( array $property ): bool {
		$value = $property['formula'] ?? $property['rollup'] ?? array();
		foreach ( $value['array'] ?? array() as $item ) {
			if ( ! self::is_available( $item ) ) {
				return false;
			}
		}
		return 'unsupported' !== ( $value['type'] ?? '' );
	}

	/**
	 * A number that stands for the value when visitors sort a table, where the text on the page would give another order.
	 *
	 * @param array<string, mixed> $property
	 * @param array<string, mixed> $schema   The property as the database describes it.
	 * @return int|float|null Null to sort by the text.
	 */
	public static function sort_value( array $property, array $schema = array() ) {
		$type  = (string) ( $property['type'] ?? '' );
		$value = $property[ $type ] ?? null;
		if ( null === $value ) {
			return null;
		}
		switch ( $type ) {
			case 'number':
				return $value;
			case 'checkbox':
			case 'boolean':
				return $value ? 1 : 0;
			case 'date':
			case 'created_time':
			case 'last_edited_time':
				$date = self::date( (string) ( is_array( $value ) ? $value['start'] ?? '' : $value ) );
				return null === $date ? null : $date->getTimestamp();
			case 'select':
			case 'status':
				$order = array_search( $value['name'] ?? '', array_column( $schema[ $type ]['options'] ?? array(), 'name' ), true );
				return false === $order ? null : (int) $order;
			case 'unique_id':
				return $value['number'] ?? null;
			case 'formula':
			case 'rollup':
				return self::sort_value( $value );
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
			case 'created_time':
			case 'last_edited_time':
				return self::date_range( $value );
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

	/**
	 * @param array<string, mixed> $property
	 * @param array<string, mixed> $schema   The property as the database describes it. `display` has the settings of the view.
	 */
	public static function to_html( array $property, array $schema = array() ): string {
		$type  = (string) ( $property['type'] ?? '' );
		$value = $property[ $type ] ?? null;
		if ( null === $value || array() === $value ) {
			return '';
		}

		switch ( $type ) {
			case 'title':
			case 'rich_text':
				return Text_Processor::extract_rich_text_complete( $value );
			case 'status':
				if ( 'checkbox' === ( $schema['display']['status_show_as'] ?? '' ) ) {
					// The last group is "Complete".
					$done = array_column( $schema['status']['groups'] ?? array(), 'option_ids' );
					return self::checkbox( $done && in_array( $value['id'] ?? '', end( $done ), true ) );
				}
				return self::tag( $value, 'notion-tag notion-tag-status' );
			case 'select':
				return self::tag( $value, 'notion-tag notion-tag-select' );
			case 'multi_select':
				return implode( ' ', array_map( static fn( array $option ): string => self::tag( $option, 'notion-tag notion-tag-multi' ), $value ) );
			case 'checkbox':
				return self::checkbox( (bool) $value );
			case 'number':
				return esc_html( self::format_number( (float) $value, (string) ( $schema['number']['format'] ?? '' ) ) );
			case 'date':
			case 'created_time':
			case 'last_edited_time':
				$dates = esc_html( self::date_range( $value, $schema['display'] ?? array() ) );
				return '' === $dates ? '' : '<span class="notion-date">' . str_replace( ' → ', '</span> <span class="notion-date">→ ', $dates ) . '</span>';
			case 'place':
				$label = esc_html( self::to_text( $property ) );
				return isset( $value['lat'], $value['lon'] ) ? '<a href="' . esc_url( self::map_url( $value ) ) . '" target="_blank" rel="noopener noreferrer">' . $label . '</a>' : $label;
			case 'rollup':
				if ( 'array' === ( $value['type'] ?? '' ) ) {
					return implode( ' ', array_unique( array_filter( array_map( array( self::class, 'to_html' ), $value['array'] ?? array() ) ) ) );
				}
				return esc_html( self::to_text( $property ) );
			case 'url':
				$label = (string) preg_replace( '#^https?://(www\.)?#', '', rtrim( (string) $value, '/' ) );
				$label = mb_strlen( $label ) > 48 ? mb_substr( $label, 0, 47 ) . '…' : $label;
				return '<a href="' . esc_url( (string) $value ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $label ) . '</a>';
			case 'email':
				return '<a href="' . esc_url( 'mailto:' . $value ) . '">' . esc_html( (string) $value ) . '</a>';
			case 'phone_number':
				return '<a href="' . esc_url( 'tel:' . preg_replace( '/[^0-9+]/', '', (string) $value ) ) . '">' . esc_html( (string) $value ) . '</a>';
			case 'files':
				return implode( ' ', array_map( array( self::class, 'file' ), $value ) );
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
		return self::to_iso_range( $property )[0];
	}

	/**
	 * Start and end of a date-like property, exactly as Notion returned them.
	 *
	 * @param array<string, mixed> $property
	 * @return array{0: string, 1: string}
	 */
	public static function to_iso_range( array $property ): array {
		$type  = (string) ( $property['type'] ?? '' );
		$value = $property[ $type ] ?? null;
		if ( 'formula' === $type || 'rollup' === $type ) {
			$value = $value['date'] ?? null;
		}
		if ( is_array( $value ) ) {
			return array( (string) ( $value['start'] ?? '' ), (string) ( $value['end'] ?? '' ) );
		}
		return array( is_string( $value ) && in_array( $type, array( 'created_time', 'last_edited_time' ), true ) ? $value : '', '' );
	}

	/** A date from Notion in the site's timezone. Dates without a time are the same day everywhere. */
	public static function date( string $iso ): ?DateTimeImmutable {
		$date = '' === $iso ? false : date_create_immutable( $iso, wp_timezone() );
		return false === $date ? null : $date->setTimezone( wp_timezone() );
	}

	/**
	 * @param array<string, mixed>|string $value   Start and end, or a single point in time.
	 * @param array<string, mixed>        $display `date_format` and `time_format` of the view.
	 */
	private static function date_range( $value, array $display = array() ): string {
		$parts = array();
		foreach ( is_array( $value ) ? array( $value['start'] ?? '', $value['end'] ?? '' ) : array( $value ) as $iso ) {
			$date = self::date( (string) $iso );
			if ( null !== $date ) {
				$time    = false === strpos( $iso, 'T' ) ? '' : ( self::TIME_FORMATS[ $display['time_format'] ?? '' ] ?? ' H:i' );
				$parts[] = $date->format( ( self::DATE_FORMATS[ $display['date_format'] ?? '' ] ?? 'Y-m-d' ) . $time );
			}
		}
		return implode( ' → ', array_unique( $parts ) );
	}

	/**
	 * A date in a sentence, in the format and language of the site.
	 *
	 * @param array<string, mixed> $value Start and end.
	 */
	public static function date_in_text( array $value ): string {
		$parts = array();
		$last  = '';
		foreach ( array( $value['start'] ?? '', $value['end'] ?? '' ) as $iso ) {
			$date = self::date( (string) $iso );
			if ( null !== $date ) {
				$day     = wp_date( get_option( 'date_format' ), $date->getTimestamp() );
				$time    = false === strpos( $iso, 'T' ) ? '' : wp_date( get_option( 'time_format' ), $date->getTimestamp() );
				$parts[] = ( $time && $day === $last ? '' : $day . ' ' ) . $time;
				$last    = $day;
			}
		}
		return implode( ' → ', array_unique( array_map( 'trim', $parts ) ) );
	}

	/** $format is Notion's name for the format of a number. */
	public static function format_number( float $number, string $format = '' ): string {
		$currency = self::CURRENCIES[ $format ] ?? '';
		$number   = 'percent' === $format ? $number * 100 : $number;
		$number   = round( $number, '' === $currency ? 8 : 2 );
		$decimals = strlen( rtrim( explode( '.', number_format( $number, 8, '.', '' ) )[1], '0' ) );
		if ( '' !== $currency && $decimals > 0 ) {
			$decimals = 2;
		}
		if ( '' === $format || 'number' === $format ) {
			return number_format( $number, $decimals, '.', '' );
		}
		return ( $number < 0 ? '-' : '' ) . $currency . number_format_i18n( abs( $number ), $decimals ) . ( 'percent' === $format ? '%' : '' );
	}

	/** @param array<string, mixed> $place */
	public static function map_url( array $place ): string {
		return sprintf( 'https://www.openstreetmap.org/?mlat=%1$s&mlon=%2$s#map=15/%1$s/%2$s', (float) $place['lat'], (float) $place['lon'] );
	}

	private static function checkbox( bool $checked ): string {
		return '<span class="notion-checkbox' . ( $checked ? ' is-checked' : '' ) . '" role="img" aria-label="' . ( $checked ? esc_attr__( 'Checked', 'foldship' ) : esc_attr__( 'Unchecked', 'foldship' ) ) . '"></span>';
	}

	/**
	 * A link to an attached file, with a small picture of an image.
	 *
	 * @param array<string, mixed> $file
	 */
	private static function file( array $file ): string {
		$name   = (string) ( $file['name'] ?? '' );
		$source = (string) ( $file['file']['url'] ?? $file['external']['url'] ?? '' );
		$url    = Attachment_Processor::resolve_url( $source, $name, '', 'file' );
		if ( '' === $url ) {
			return esc_html( $name );
		}
		$label = esc_html( '' !== $name ? $name : rawurldecode( basename( (string) wp_parse_url( $url, PHP_URL_PATH ) ) ) );
		if ( self::is_image( $file ) ) {
			$small = wp_get_attachment_image_url( Attachment_Processor::resolve_attachment( $source, $name, '', 'file' ), 'medium' );
			$label = '<img class="notion-thumbnail" src="' . esc_url( $small ? $small : $url ) . '" alt="' . $label . '" loading="lazy">';
		}
		return '<a class="notion-attachment" href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer">' . $label . '</a>';
	}

	/** @param array<string, mixed> $file Entry of a files property. */
	public static function is_image( array $file ): bool {
		return str_starts_with( (string) wp_check_filetype( (string) ( $file['name'] ?? '' ) )['type'], 'image/' );
	}

	/** @param array<string, mixed> $user */
	private static function person_name( array $user ): string {
		$name = trim( (string) ( $user['name'] ?? '' ) );
		return '' !== $name ? $name : trim( (string) ( $user['person']['email'] ?? '' ) );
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
