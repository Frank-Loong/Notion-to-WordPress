<?php
declare(strict_types=1);

namespace NTWP\Services;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Draws the map view of a database: tiles of OpenStreetMap with numbered pins, and the places as a list. */
class Database_Map {

	private const TILE  = 256;
	private const WIDTH = 768;
	/** Free space around the outermost pins. */
	private const MARGIN   = 48;
	private const MAX_ZOOM = 15;
	private const HEIGHTS  = array(
		'small'       => 300,
		'medium'      => 432,
		'large'       => 560,
		'extra_large' => 700,
	);

	/**
	 * @param array<int, array<string, mixed>>       $records
	 * @param string                                 $property Name of the place property.
	 * @param callable(array<string, mixed>): string $card
	 */
	public static function render( array $records, string $property, string $height, callable $card ): string {
		$points = array();
		$items  = '';
		foreach ( $records as $record ) {
			$place  = $record['properties'][ $property ]['place'] ?? array();
			$is_set = isset( $place['lat'], $place['lon'] );
			if ( $is_set ) {
				$points[] = array(
					'x'    => ( (float) $place['lon'] + 180 ) / 360,
					'y'    => 0.5 - log( tan( M_PI / 4 + deg2rad( max( -85, min( 85, (float) $place['lat'] ) ) ) / 2 ) ) / ( 2 * M_PI ),
					'name' => (string) ( $place['name'] ?? $place['address'] ?? '' ),
				);
			}
			$address = Property_Formatter::to_html( $record['properties'][ $property ] ?? array() );
			$items  .= '<li>' . ( $is_set ? '<span class="notion-map-number">' . count( $points ) . '</span>' : '' ) . '<div>' . $card( $record ) . ( '' === $address ? '' : '<div class="notion-map-address">' . $address . '</div>' ) . '</div></li>';
		}
		return self::map( $points, self::HEIGHTS[ $height ] ?? self::HEIGHTS['medium'] ) . '<ol class="notion-map-list">' . $items . '</ol>';
	}

	/** @param array<int, array{x: float, y: float, name: string}> $points Positions on a map of the world with a width of 1. */
	private static function map( array $points, int $height ): string {
		/**
		 * Address of the map tiles, with {z}, {x} and {y}. An empty string leaves out the map and keeps the list of places.
		 *
		 * @param string $url
		 */
		$tiles = (string) apply_filters( 'notion_to_wordpress_map_tiles', 'https://tile.openstreetmap.org/{z}/{x}/{y}.png' );
		if ( ! $points || '' === $tiles ) {
			return '';
		}
		$x    = array_column( $points, 'x' );
		$y    = array_column( $points, 'y' );
		$fits = static fn( int $zoom ): bool => ( max( $x ) - min( $x ) ) * self::TILE * 2 ** $zoom <= self::WIDTH - 2 * self::MARGIN && ( max( $y ) - min( $y ) ) * self::TILE * 2 ** $zoom <= $height - 2 * self::MARGIN;
		$zoom = self::MAX_ZOOM;
		while ( $zoom > 1 && ! $fits( $zoom ) ) {
			--$zoom;
		}
		$count = 2 ** $zoom;
		$world = self::TILE * $count;
		$left  = ( max( $x ) + min( $x ) ) / 2 * $world - self::WIDTH / 2;
		$top   = ( max( $y ) + min( $y ) ) / 2 * $world - $height / 2;
		$place = static fn( float $from_left, float $from_top ): string => 'left: ' . round( 100 * $from_left / self::WIDTH, 3 ) . '%; top: ' . round( 100 * $from_top / $height, 3 ) . '%';

		$html = '';
		for ( $row = (int) floor( $top / self::TILE ); $row * self::TILE < $top + $height; $row++ ) {
			for ( $column = (int) floor( $left / self::TILE ); $column * self::TILE < $left + self::WIDTH; $column++ ) {
				if ( $row >= 0 && $row < $count ) {
					$url   = str_replace( array( '{z}', '{x}', '{y}' ), array( (string) $zoom, (string) ( ( $column % $count + $count ) % $count ), (string) $row ), $tiles );
					$html .= '<img class="notion-map-tile" src="' . esc_url( $url ) . '" alt="" loading="lazy" style="' . $place( $column * self::TILE - $left, $row * self::TILE - $top ) . '; width: ' . round( 100 * self::TILE / self::WIDTH, 3 ) . '%">';
				}
			}
		}
		foreach ( $points as $index => $point ) {
			$html .= '<span class="notion-map-pin" style="' . $place( $point['x'] * $world - $left, $point['y'] * $world - $top ) . '" title="' . esc_attr( $point['name'] ) . '">' . ( $index + 1 ) . '</span>';
		}
		return '<div class="notion-map" style="aspect-ratio: ' . self::WIDTH . ' / ' . $height . '">' . $html
			. '<a class="notion-map-credit" href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener noreferrer">© OpenStreetMap</a></div>';
	}
}
