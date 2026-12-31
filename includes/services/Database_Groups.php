<?php
declare(strict_types=1);

namespace NTWP\Services;

use DateTimeImmutable;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sorts the rows of a database into groups, as boards, grouped tables and charts show them.
 *
 * @phpstan-type Label array{label: string, color: string, order: int|float|string}
 * @phpstan-type Group array{label: string, color: string, order: int|float|string, records: array<int, array<string, mixed>>}
 */
class Database_Groups {

	/** Most days, weeks or months without rows that are added between those with rows. */
	private const MAX_DATES = 120;

	private const INTERVALS = array(
		'day'   => 'P1D',
		'week'  => 'P7D',
		'month' => 'P1M',
		'year'  => 'P1Y',
	);

	/** @var array<string, mixed> Schema of the property. */
	private array $property;
	/** @var array<string, mixed> */
	private array $config;
	private string $type;
	/** @var array<string, Label> Options by name, in their order in Notion. */
	private array $options = array();
	/** @var array<string, string> Names of the status groups by option ID. */
	private array $status_groups = array();

	/**
	 * @param array<string, mixed> $property
	 * @param array<string, mixed> $config
	 */
	private function __construct( array $property, array $config ) {
		$this->property = $property;
		$this->type     = (string) ( $property['type'] ?? '' );
		// Formulas describe the type of their result one level deeper.
		$this->config = is_array( $config['group_by'] ?? null ) ? $config['group_by'] + $config : $config;

		$options = in_array( $this->type, array( 'select', 'multi_select', 'status' ), true ) ? ( $property[ $this->type ]['options'] ?? array() ) : array();
		if ( 'status' === $this->type && 'group' === ( $config['group_by'] ?? '' ) ) {
			$options = $property['status']['groups'] ?? array();
			foreach ( $options as $group ) {
				$this->status_groups += array_fill_keys( $group['option_ids'] ?? array(), (string) $group['name'] );
			}
		}
		foreach ( $options as $index => $option ) {
			$this->options[ $option['name'] ] = self::label( (string) $option['name'], $index, (string) ( $option['color'] ?? 'default' ) );
		}
	}

	/**
	 * @param array<int, array<string, mixed>> $records
	 * @param string                           $name       Name of the property to group by.
	 * @param array<string, mixed>             $property   Its schema.
	 * @param array<string, mixed>             $config     `group_by`, `x_axis` or `stack_by` of the view.
	 * @param bool                             $fill_dates Whether days or months without rows are groups, too.
	 * @return array<int, Group>
	 */
	public static function build( array $records, string $name, array $property, array $config, bool $fill_dates = false ): array {
		$self   = new self( $property, $config );
		$labels = $self->options;
		$rows   = array();
		$empty  = array();
		foreach ( $records as $record ) {
			$found = $self->labels_of( $record['properties'][ $name ] ?? array() );
			foreach ( array_column( $found, null, 'label' ) as $label ) {
				$labels[ $label['label'] ] ??= $label;
				$rows[ $label['label'] ][]   = $record;
			}
			if ( ! $found ) {
				$empty[] = $record;
			}
		}
		if ( $fill_dates && $rows ) {
			$labels += $self->dates_between( array_column( $labels, 'order' ) );
		}
		if ( ! empty( $config['hide_empty_groups'] ) ) {
			$labels = array_intersect_key( $labels, $rows );
		}
		uasort( $labels, static fn( array $a, array $b ): int => is_string( $a['order'] ) ? strnatcasecmp( $a['order'], (string) $b['order'] ) : $a['order'] <=> $b['order'] );
		if ( 'descending' === ( $config['sort']['type'] ?? '' ) ) {
			$labels = array_reverse( $labels, true );
		}

		$groups = array();
		foreach ( $labels as $key => $label ) {
			$groups[] = $label + array( 'records' => $rows[ $key ] ?? array() );
		}
		if ( $empty ) {
			$groups[] = self::label( __( 'Uncategorized', 'notion-to-wordpress' ), PHP_INT_MAX, 'gray' ) + array( 'records' => $empty );
		}
		return $groups;
	}

	/**
	 * @param int|float|string $order
	 * @return Label
	 */
	private static function label( string $label, $order, string $color = 'default' ): array {
		return array(
			'label' => $label,
			'color' => $color,
			'order' => $order,
		);
	}

	/**
	 * The groups of one value: several for a list, none when it is empty.
	 *
	 * @param array<string, mixed> $value
	 * @return array<int, Label>
	 */
	private function labels_of( array $value ): array {
		$type = (string) ( $value['type'] ?? '' );
		$raw  = $value[ $type ] ?? null;
		if ( null === $raw || '' === $raw || array() === $raw ) {
			return array();
		}
		switch ( $type ) {
			case 'formula':
			case 'rollup':
				return $this->labels_of( $raw );
			case 'array':
				return array_merge( ...array_map( array( $this, 'labels_of' ), $raw ) );
			case 'checkbox':
			case 'boolean':
				return array( $raw ? self::label( __( 'Checked', 'notion-to-wordpress' ), 1, 'green' ) : self::label( __( 'Unchecked', 'notion-to-wordpress' ), 0, 'gray' ) );
			case 'select':
			case 'status':
				return array( $this->option( $raw ) );
			case 'multi_select':
				return array_map( array( $this, 'option' ), $raw );
			case 'number':
				return array( $this->number( $raw + 0 ) );
			case 'date':
			case 'created_time':
			case 'last_edited_time':
				$date = Property_Formatter::date( (string) ( $raw['start'] ?? $raw ) );
				return null === $date ? array() : array( $this->date( $date ) );
			case 'people':
			case 'relation':
				$names = array_map(
					static fn( array $item ): string => Property_Formatter::to_text(
						array(
							'type' => $type,
							$type  => array( $item ),
						)
					),
					$raw
				);
				return array_map( static fn( string $name ): array => self::label( $name, $name ), array_filter( $names ) );
			default:
				$text = trim( Property_Formatter::to_text( $value ) );
				$text = 'alphabet_prefix' === ( $this->config['group_by'] ?? '' ) ? mb_strtoupper( mb_substr( $text, 0, 1 ) ) : $text;
				return '' === $text ? array() : array( self::label( $text, $text ) );
		}
	}

	/**
	 * @param array<string, mixed> $option
	 * @return Label
	 */
	private function option( array $option ): array {
		$name = $this->status_groups[ $option['id'] ?? '' ] ?? (string) ( $option['name'] ?? '' );
		return $this->options[ $name ] ?? self::label( $name, count( $this->options ), (string) ( $option['color'] ?? 'default' ) );
	}

	/**
	 * @param int|float $number
	 * @return Label
	 */
	private function number( $number ): array {
		$format = fn( float $value ): string => Property_Formatter::format_number( $value, (string) ( $this->property['number']['format'] ?? '' ) );
		$size   = (float) ( $this->config['range_size'] ?? 0 );
		if ( $size <= 0 ) {
			return self::label( $format( (float) $number ), $number );
		}
		$start = (float) ( $this->config['range_start'] ?? 0 );
		$end   = (float) ( $this->config['range_end'] ?? INF );
		if ( $number < $start ) {
			return self::label( '< ' . $format( $start ), -INF );
		}
		if ( $number >= $end ) {
			return self::label( '≥ ' . $format( $end ), INF );
		}
		$from = $start + $size * floor( ( $number - $start ) / $size );
		return self::label( $format( $from ) . ' – ' . $format( min( $end, $from + $size ) ), $from );
	}

	// ==================== Dates ====================

	/** Length of the groups. "relative" (today, last week, ...) would be wrong as soon as the page is a day old. */
	private function unit(): string {
		$unit = $this->config['group_by'] ?? '';
		return in_array( $unit, array( 'day', 'week', 'year' ), true ) ? $unit : 'month';
	}

	/** @return Label Its order is the first day as text. */
	private function date( DateTimeImmutable $date ): array {
		$unit  = $this->unit();
		$first = $date->modify( 'today' );
		if ( 'week' === $unit ) {
			$first = $first->modify( '-' . ( ( (int) $first->format( 'w' ) - (int) ( $this->config['start_day_of_week'] ?? 1 ) + 7 ) % 7 ) . ' days' );
		} elseif ( 'day' !== $unit ) {
			$first = $first->modify( 'month' === $unit ? 'first day of this month' : 'first day of january this year' );
		}
		$formats = array(
			'day'   => 'Y-m-d',
			'week'  => 'Y-m-d',
			/* translators: PHP date format of a month with its year, where there is little space. */
			'month' => _x( 'M Y', 'short', 'notion-to-wordpress' ),
			'year'  => 'Y',
		);
		$label   = (string) wp_date( $formats[ $unit ], $first->getTimestamp() );
		return self::label( 'week' === $unit ? $label . ' – ' . $first->modify( '+6 days' )->format( 'm-d' ) : $label, $first->format( 'Y-m-d' ) );
	}

	/**
	 * @param array<int, int|float|string> $days First days of the groups that have rows.
	 * @return array<string, Label>
	 */
	private function dates_between( array $days ): array {
		sort( $days );
		$labels = array();
		$first  = (string) reset( $days );
		$last   = (string) end( $days );
		$day    = 1 === preg_match( '/^\d{4}-\d\d-\d\d$/', $first ) ? Property_Formatter::date( $first ) : null;
		if ( null !== $day ) {
			foreach ( new \DatePeriod( $day, new \DateInterval( self::INTERVALS[ $this->unit() ] ), self::MAX_DATES ) as $date ) {
				$label = $this->date( $date );
				if ( $label['order'] < $last ) {
					$labels[ $label['label'] ] = $label;
				}
			}
		}
		return $labels;
	}
}
