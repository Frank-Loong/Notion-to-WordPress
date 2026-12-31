<?php
declare(strict_types=1);

namespace NTWP\Services;

use DateTimeImmutable;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Draws the calendar and timeline views of a database.
 *
 * @phpstan-type Event array{record: array<string, mixed>, start: DateTimeImmutable, end: DateTimeImmutable, text: string}
 */
class Database_Calendar {

	/** Only the latest months are shown when there are more. */
	private const MAX_MONTHS = 36;
	/** Longest entry of a calendar. */
	private const MAX_DAYS = 366;

	/** Pixels per day by zoom level. */
	private const ZOOM = array(
		'hours'   => 90,
		'day'     => 60,
		'week'    => 30,
		'bi_week' => 18,
		'month'   => 10,
		'quarter' => 4,
		'year'    => 1.6,
		'5_years' => 0.5,
	);

	/** Units of the timeline's scale with their length in days. */
	private const UNITS = array(
		'day'   => 1,
		'week'  => 7,
		'month' => 30.4,
		'year'  => 365.25,
	);

	private const MIN_TICK  = 70;
	private const MAX_WIDTH = 6000;

	/**
	 * A month per table. The script of the page shows one at a time.
	 *
	 * @param array<int, array<string, mixed>>       $records
	 * @param string                                 $property Name of the date property.
	 * @param callable(array<string, mixed>): string $card     Content of an entry.
	 */
	public static function months( array $records, string $property, bool $has_weekends, callable $card ): string {
		list( $events, $undated ) = self::events( $records, $property, '' );
		$days                     = array();
		foreach ( $events as $event ) {
			$day   = $event['start'];
			$count = min( self::MAX_DAYS, (int) $day->modify( 'today' )->diff( $event['end']->modify( 'today' ) )->days );
			for ( $number = 0; $number <= $count; $number++ ) {
				$days[ $day->format( 'Y-m' ) ][ (int) $day->format( 'j' ) ][] = '<li class="notion-calendar-item' . ( $number > 0 && '1' !== $day->format( 'j' ) ? ' is-continued' : '' ) . '">' . $card( $event['record'] ) . '</li>';

				$day = $day->modify( '+1 day' );
			}
		}
		ksort( $days );
		$html = '';
		foreach ( array_slice( $days, -self::MAX_MONTHS, null, true ) as $month => $items ) {
			$html .= self::month( new DateTimeImmutable( $month . '-01', wp_timezone() ), $items, $has_weekends );
		}
		return ( '' === $html ? '' : '<div class="notion-calendar">' . $html . '</div>' ) . self::undated( $undated, $card );
	}

	/** @param array<int, array<int, string>> $items Entries by day. */
	private static function month( DateTimeImmutable $first, array $items, bool $has_weekends ): string {
		$week_start = (int) get_option( 'start_of_week', 1 );
		$columns    = array();
		for ( $weekday = $week_start; $weekday < $week_start + 7; $weekday++ ) {
			if ( $has_weekends || ! in_array( $weekday % 7, array( 0, 6 ), true ) ) {
				$columns[] = $weekday % 7;
			}
		}
		$head = '';
		foreach ( $columns as $weekday ) {
			// The first of March 2026 is a Sunday.
			$head .= '<th scope="col">' . esc_html( (string) wp_date( 'D', $first->setDate( 2026, 3, 1 + $weekday )->getTimestamp() ) ) . '</th>';
		}

		$rows   = '';
		$length = (int) $first->format( 't' );
		$offset = ( (int) $first->format( 'w' ) - $week_start + 7 ) % 7;
		for ( $day = 1 - $offset; $day <= $length; $day += 7 ) {
			$cells = '';
			foreach ( $columns as $weekday ) {
				$number = $day + ( $weekday - $week_start + 7 ) % 7;
				if ( $number < 1 || $number > $length ) {
					$cells .= '<td class="is-outside"></td>';
					continue;
				}
				$date   = $first->modify( '+' . ( $number - 1 ) . ' days' )->format( 'Y-m-d' );
				$cells .= '<td><time datetime="' . $date . '">' . $number . '</time>' . ( isset( $items[ $number ] ) ? '<ul>' . implode( '', $items[ $number ] ) . '</ul>' : '' ) . '</td>';
			}
			$rows .= '<tr>' . $cells . '</tr>';
		}
		return '<table class="notion-calendar-month" data-month="' . $first->format( 'Y-m' ) . '"><caption>' . esc_html( (string) wp_date( __( 'F Y', 'notion-to-wordpress' ), $first->getTimestamp() ) ) . '</caption><thead><tr>' . $head . '</tr></thead><tbody>' . $rows . '</tbody></table>';
	}

	/**
	 * @param array<int, array<string, mixed>>       $records
	 * @param string                                 $zoom    Zoom level of the view, or an empty string.
	 * @param string                                 $colored Name of the property that gives the bars their colour.
	 * @param callable(array<string, mixed>): string $card
	 */
	public static function timeline( array $records, string $start, string $end, string $zoom, string $colored, callable $card ): string {
		list( $events, $undated ) = self::events( $records, $start, $end );
		if ( ! $events ) {
			return self::undated( $undated, $card );
		}
		$first = min( array_column( $events, 'start' ) )->modify( 'today' );
		$last  = max( array_column( $events, 'end' ) )->modify( 'tomorrow' );
		$days  = max( 1, $first->diff( $last )->days );
		$scale = self::ZOOM[ $zoom ] ?? max( 0.5, min( 60, 900 / $days ) );
		$width = min( self::MAX_WIDTH, $days * $scale );
		$left  = static fn( DateTimeImmutable $date ): float => round( 100 * ( $date->getTimestamp() - $first->getTimestamp() ) / ( $last->getTimestamp() - $first->getTimestamp() ), 3 );

		$bars = '';
		foreach ( $events as $event ) {
			$option = $event['record']['properties'][ $colored ] ?? array();
			$color  = (string) ( $option[ $option['type'] ?? '' ]['color'] ?? 'default' );
			$bars  .= '<li><div class="notion-timeline-bar notion-tag-' . esc_attr( $color ) . '" style="left: ' . $left( $event['start'] ) . '%; width: ' . ( $left( $event['end'] ) - $left( $event['start'] ) ) . '%">'
				. $card( $event['record'] ) . '<span class="notion-timeline-date">' . esc_html( $event['text'] ) . '</span></div></li>';
		}
		return '<div class="notion-timeline"><div class="notion-timeline-canvas" style="min-width: ' . round( $width ) . 'px"><div class="notion-timeline-scale" aria-hidden="true">' . self::scale( $first, $last, $width / $days, $left ) . '</div><ul>' . $bars . '</ul></div></div>'
			. self::undated( $undated, $card );
	}

	/** @param callable(DateTimeImmutable): float $left */
	private static function scale( DateTimeImmutable $first, DateTimeImmutable $last, float $pixels, callable $left ): string {
		$unit = 'year';
		foreach ( self::UNITS as $name => $days ) {
			if ( $days * $pixels >= self::MIN_TICK ) {
				$unit = $name;
				break;
			}
		}
		$formats = array(
			'day'   => 'n/j',
			'week'  => 'n/j',
			/* translators: PHP date format of a month with its year, where there is little space. */
			'month' => _x( 'M Y', 'short', 'notion-to-wordpress' ),
			'year'  => 'Y',
		);
		$starts  = array(
			'day'   => 'today',
			'week'  => 'monday this week',
			'month' => 'first day of this month',
			'year'  => 'first day of january this year',
		);
		$html    = '';
		for ( $date = $first->modify( $starts[ $unit ] ); $date < $last; $date = $date->modify( '+1 ' . $unit ) ) {
			$html .= '<span style="left: ' . max( 0, $left( $date ) ) . '%">' . esc_html( (string) wp_date( $formats[ $unit ], $date->getTimestamp() ) ) . '</span>';
		}
		return $html;
	}

	/**
	 * @param array<int, array<string, mixed>> $records
	 * @param string                           $start Name of a date property.
	 * @param string                           $end   Name of the property with the end; empty when $start has both.
	 * @return array{0: array<int, Event>, 1: array<int, array<string, mixed>>} Rows with a date in their order, and rows without.
	 */
	private static function events( array $records, string $start, string $end ): array {
		$events  = array();
		$undated = array();
		foreach ( $records as $record ) {
			$range = Property_Formatter::to_iso_range( $record['properties'][ $start ] ?? array() );
			$until = '' === $end ? $range[1] : max( Property_Formatter::to_iso_range( $record['properties'][ $end ] ?? array() ) );
			$from  = Property_Formatter::date( $range[0] );
			if ( null === $from ) {
				$undated[] = $record;
				continue;
			}
			$to = Property_Formatter::date( '' !== $until ? $until : $range[0] ) ?? $from;
			// The last day counts as a whole.
			$to       = false === strpos( '' !== $until ? $until : $range[0], 'T' ) ? $to->modify( '+1 day -1 second' ) : $to;
			$from     = $from->format( 'Y-m-d' ) === $to->format( 'Y-m-d' ) ? $from->modify( 'today' ) : $from;
			$to       = $to->format( 'Y-m-d' ) === $from->format( 'Y-m-d' ) ? $from->modify( '+1 day -1 second' ) : $to;
			$text     = Property_Formatter::to_text(
				array(
					'type' => 'date',
					'date' => array(
						'start' => $range[0],
						'end'   => $until === $range[0] ? '' : $until,
					),
				)
			);
			$events[] = array(
				'record' => $record,
				'start'  => $from,
				'end'    => max( $from, $to ),
				'text'   => $text,
			);
		}
		usort( $events, static fn( array $a, array $b ): int => $a['start'] <=> $b['start'] );
		return array( $events, $undated );
	}

	/**
	 * @param array<int, array<string, mixed>>       $records
	 * @param callable(array<string, mixed>): string $card
	 */
	private static function undated( array $records, callable $card ): string {
		if ( ! $records ) {
			return '';
		}
		$items = '';
		foreach ( $records as $record ) {
			$items .= '<li>' . $card( $record ) . '</li>';
		}
		return '<details class="notion-group"><summary>' . esc_html__( 'No date', 'notion-to-wordpress' ) . ' <span class="notion-group-count">' . count( $records ) . '</span></summary><ul class="notion-database-list-items">' . $items . '</ul></details>';
	}
}
