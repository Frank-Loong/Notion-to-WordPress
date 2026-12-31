<?php
declare(strict_types=1);

namespace NTWP\Services;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Draws the chart views of a database with HTML and SVG, without a script.
 *
 * Every chart comes with its numbers as a table, so nothing depends on colours or on pointing at a bar.
 *
 * @phpstan-type Series array{label: string, color: string}
 * @phpstan-type Category array{label: string, color: string, order: int|float|string, values: array<int, float|null>}
 */
class Database_Chart {

	/** Colours by their name in Notion, in the order in which neighbours are easiest to tell apart. */
	private const COLORS = array( 'blue', 'orange', 'teal', 'yellow', 'pink', 'green', 'purple', 'red' );

	private const HEIGHTS = array(
		'small'       => 180,
		'medium'      => 260,
		'large'       => 360,
		'extra_large' => 480,
	);

	/** Units of a scale, times a power of ten. */
	private const STEPS = array( 1, 2, 2.5, 5, 10 );

	/** Most labels below a line. */
	private const MAX_LABELS = 6;

	/** @var array<string, array<string, mixed>> */
	private array $schema;
	/** @var array<string, mixed> */
	private array $config;
	/** @var array<int, Series> */
	private array $series = array();
	/** @var array<int, Category> */
	private array $categories = array();
	private float $low        = 0.0;
	private float $high       = 0.0;

	/**
	 * @param array<string, array<string, mixed>> $schema
	 * @param array<string, mixed>                $config
	 */
	private function __construct( array $schema, array $config ) {
		$this->schema = $schema;
		$this->config = $config;
	}

	/**
	 * @param array<int, array<string, mixed>>    $records
	 * @param array<string, array<string, mixed>> $schema  Properties of the database.
	 * @param array<string, mixed>                $config  Settings of the view.
	 */
	public static function render( array $records, array $schema, array $config ): string {
		$chart = new self( $schema, $config );
		$type  = (string) ( $config['chart_type'] ?? 'column' );
		if ( 'number' === $type ) {
			$content = $chart->number( $records );
		} else {
			$chart->read( $records );
			switch ( $type ) {
				case 'donut':
					$content = $chart->donut();
					break;
				case 'line':
					$content = $chart->legend() . $chart->line() . $chart->table();
					break;
				case 'bar':
					$content = $chart->legend() . $chart->bars() . $chart->table();
					break;
				default:
					$type    = 'column';
					$content = $chart->legend() . $chart->columns() . $chart->table();
			}
		}
		$caption = (string) ( $config['caption'] ?? '' );
		$height  = self::HEIGHTS[ $config['height'] ?? '' ] ?? self::HEIGHTS['medium'];
		return '<figure class="notion-chart notion-chart-' . $type . '" style="--notion-chart-height: ' . $height . 'px">' . $content
			. ( '' === $caption ? '' : '<figcaption class="notion-caption">' . esc_html( $caption ) . '</figcaption>' ) . '</figure>';
	}

	// ==================== Data ====================

	/** @param array<int, array<string, mixed>> $records */
	private function read( array $records ): void {
		$config = $this->config;
		if ( empty( $config['x_axis'] ) && ! empty( $config['x_axis_property_id'] ) ) {
			$this->read_rows( $records );
		} else {
			$axis                        = (array) ( $config['x_axis'] ?? array() );
			$axis['hide_empty_groups'] ??= $config['hide_empty_groups'] ?? true;
			$name                        = Database_Renderer::property_name( $this->schema, (string) ( $axis['property_id'] ?? '' ) );
			$stack                       = (array) ( $config['stack_by'] ?? array() );
			$stack_name                  = Database_Renderer::property_name( $this->schema, (string) ( $stack['property_id'] ?? '' ) );
			$groups                      = Database_Groups::build( $records, $name, $this->schema[ $name ] ?? array(), $axis, empty( $axis['hide_empty_groups'] ) || 'line' === $config['chart_type'] );
			$split                       = fn( array $rows ): array => array_column( Database_Groups::build( $rows, $stack_name, $this->schema[ $stack_name ], array( 'hide_empty_groups' => true ) + $stack ), null, 'label' );
			$this->series                = '' === $stack_name ? array( $this->measure() ) : array_values( $split( $records ) );
			foreach ( $groups as $group ) {
				$parts              = '' === $stack_name ? array() : $split( $group['records'] );
				$this->categories[] = array(
					'label'  => $group['label'],
					'color'  => $group['color'],
					'order'  => $group['order'],
					'values' => array_map( fn( array $series ): ?float => $this->aggregate( '' === $stack_name ? $group['records'] : ( $parts[ $series['label'] ]['records'] ?? array() ), $config['y_axis'] ?? array() ), $this->series ),
				);
			}
		}

		$total = static fn( array $category ): float => (float) array_sum( $category['values'] );
		$order = array(
			'x_ascending'  => static fn( array $a, array $b ): int => $a['order'] <=> $b['order'],
			'x_descending' => static fn( array $a, array $b ): int => $b['order'] <=> $a['order'],
			'y_ascending'  => static fn( array $a, array $b ): int => $total( $a ) <=> $total( $b ),
			'y_descending' => static fn( array $a, array $b ): int => $total( $b ) <=> $total( $a ),
		);
		if ( isset( $order[ $config['sort'] ?? '' ] ) ) {
			usort( $this->categories, $order[ $config['sort'] ] );
		}
		if ( 'line' === $config['chart_type'] && ! empty( $config['cumulative'] ) ) {
			$sums = array();
			foreach ( $this->categories as $index => $category ) {
				foreach ( $category['values'] as $number => $value ) {
					$sums[ $number ] = ( $sums[ $number ] ?? 0 ) + (float) $value;

					$this->categories[ $index ]['values'][ $number ] = $sums[ $number ];
				}
			}
		}
		$this->set_colors();
	}

	/**
	 * Each row is a point of its own.
	 *
	 * @param array<int, array<string, mixed>> $records
	 */
	private function read_rows( array $records ): void {
		$x            = Database_Renderer::property_name( $this->schema, (string) $this->config['x_axis_property_id'] );
		$y            = Database_Renderer::property_name( $this->schema, (string) ( $this->config['y_axis_property_id'] ?? '' ) );
		$this->series = array( self::entry( $y ) );
		foreach ( $records as $record ) {
			$label              = Property_Formatter::to_text( $record['properties'][ $x ] ?? array() );
			$number             = Property_Formatter::to_number( $record['properties'][ $y ] ?? array() );
			$this->categories[] = self::entry( $label ) + array(
				'order'  => $label,
				'values' => array( null === $number ? null : (float) $number ),
			);
		}
	}

	/** @return Series */
	private static function entry( string $label, string $color = 'default' ): array {
		return array(
			'label' => $label,
			'color' => $color,
		);
	}

	/**
	 * What the chart measures.
	 *
	 * @return Series
	 */
	private function measure( string $field = 'y_axis' ): array {
		$names  = array(
			'count'     => __( 'Count', 'notion-to-wordpress' ),
			'sum'       => __( 'Sum', 'notion-to-wordpress' ),
			'average'   => __( 'Average', 'notion-to-wordpress' ),
			'median'    => __( 'Median', 'notion-to-wordpress' ),
			'min'       => __( 'Minimum', 'notion-to-wordpress' ),
			'max'       => __( 'Maximum', 'notion-to-wordpress' ),
			'range'     => __( 'Range', 'notion-to-wordpress' ),
			'unique'    => __( 'Unique values', 'notion-to-wordpress' ),
			'empty'     => __( 'Empty', 'notion-to-wordpress' ),
			'not_empty' => __( 'Filled in', 'notion-to-wordpress' ),
			'checked'   => __( 'Checked', 'notion-to-wordpress' ),
			'unchecked' => __( 'Unchecked', 'notion-to-wordpress' ),
		);
		$config = $this->config[ $field ] ?? array();
		$name   = Database_Renderer::property_name( $this->schema, (string) ( $config['property_id'] ?? '' ) );
		$kind   = $names[ str_replace( 'percent_', '', (string) ( $config['aggregator'] ?? 'count' ) ) ] ?? '';
		return self::entry( implode( ' · ', array_filter( array( $name, $kind ) ) ) );
	}

	/**
	 * @param array<int, array<string, mixed>> $records
	 * @param array<string, mixed>             $config `aggregator` and `property_id`.
	 */
	private function aggregate( array $records, array $config ): ?float {
		$aggregator = (string) ( $config['aggregator'] ?? 'count' );
		$name       = Database_Renderer::property_name( $this->schema, (string) ( $config['property_id'] ?? '' ) );
		$rows       = count( $records );
		if ( 'count' === $aggregator || '' === $name ) {
			return (float) $rows;
		}
		$numbers = array();
		$texts   = array();
		$values  = 0;
		foreach ( $records as $record ) {
			$property = $record['properties'][ $name ] ?? array();
			$raw      = $property[ $property['type'] ?? '' ] ?? null;
			$date     = Property_Formatter::to_iso_date( $property );
			$number   = '' === $date ? Property_Formatter::to_number( $property ) : (float) strtotime( $date );
			$text     = Property_Formatter::to_text( $property );
			if ( '' !== $text ) {
				$texts[] = $text;
				$values += isset( $raw[0] ) && is_array( $raw ) ? count( $raw ) : 1;
			}
			if ( null !== $number ) {
				$numbers[] = (float) $number;
			}
		}
		sort( $numbers );
		$filled = count( $texts );
		$share  = static fn( int $part ): ?float => 0 === $rows ? null : $part / $rows;
		switch ( $aggregator ) {
			case 'count_values':
				return (float) $values;
			case 'unique':
				return (float) count( array_unique( $texts ) );
			case 'not_empty':
			case 'checked':
				return (float) $filled;
			case 'empty':
			case 'unchecked':
				return (float) ( $rows - $filled );
			case 'percent_not_empty':
			case 'percent_checked':
				return $share( $filled );
			case 'percent_empty':
			case 'percent_unchecked':
				return $share( $rows - $filled );
		}
		if ( ! $numbers ) {
			return 'sum' === $aggregator ? 0.0 : null;
		}
		$last = count( $numbers ) - 1;
		switch ( $aggregator ) {
			case 'average':
				return array_sum( $numbers ) / count( $numbers );
			case 'median':
				return ( $numbers[ intdiv( $last, 2 ) ] + $numbers[ intdiv( $last + 1, 2 ) ] ) / 2;
			case 'min':
			case 'earliest_date':
				return $numbers[0];
			case 'max':
			case 'latest_date':
				return $numbers[ $last ];
			case 'range':
				return $numbers[ $last ] - $numbers[0];
			case 'date_range':
				return ( $numbers[ $last ] - $numbers[0] ) / DAY_IN_SECONDS;
			default:
				return array_sum( $numbers );
		}
	}

	private function format( ?float $value, string $field = 'y_axis' ): string {
		if ( null === $value ) {
			return '–';
		}
		$config     = $this->config[ $field ] ?? array();
		$aggregator = (string) ( $config['aggregator'] ?? '' );
		if ( str_starts_with( $aggregator, 'percent_' ) ) {
			return Property_Formatter::format_number( round( $value, 3 ), 'percent' );
		}
		if ( 'earliest_date' === $aggregator || 'latest_date' === $aggregator ) {
			return (string) wp_date( 'Y-m-d', (int) $value );
		}
		if ( 'date_range' === $aggregator ) {
			/* translators: %s: number of days. */
			return sprintf( __( '%s days', 'notion-to-wordpress' ), Property_Formatter::format_number( round( $value ), 'number_with_commas' ) );
		}
		$name   = Database_Renderer::property_name( $this->schema, (string) ( $config['property_id'] ?? $this->config['y_axis_property_id'] ?? '' ) );
		$format = in_array( $aggregator, array( '', 'sum', 'average', 'median', 'min', 'max', 'range' ), true ) ? (string) ( $this->schema[ $name ]['number']['format'] ?? '' ) : '';
		return Property_Formatter::format_number( round( $value, 'percent' === $format ? 4 : 2 ), '' === $format || 'number' === $format ? 'number_with_commas' : $format );
	}

	// ==================== Colours ====================

	private function set_colors(): void {
		$theme     = (string) ( $this->config['color_theme'] ?? 'auto' );
		$is_varied = 'donut' === $this->config['chart_type'] || 'colorful' === $theme;
		if ( count( $this->series ) > 1 ) {
			$colors = self::colors( $this->series );
			foreach ( array_keys( $this->series ) as $index ) {
				$this->series[ $index ]['color'] = $colors[ $index ];
			}
			return;
		}
		$color  = in_array( $theme, self::COLORS, true ) || 'gray' === $theme ? $theme : self::COLORS[0];
		$colors = $is_varied || ( 'auto' === $theme && self::has_own_colors( $this->categories ) ) ? self::colors( $this->categories ) : array();
		foreach ( array_keys( $this->categories ) as $index ) {
			$this->categories[ $index ]['color'] = $colors[ $index ] ?? $color;
		}
		foreach ( array_keys( $this->series ) as $index ) {
			$this->series[ $index ]['color'] = $color;
		}
	}

	/** @param array<int, array<string, mixed>> $entries */
	private static function has_own_colors( array $entries ): bool {
		$colors = array_diff( array_column( $entries, 'color' ), array( 'default' ) );
		return count( $colors ) === count( $entries ) && array_unique( $colors ) === $colors;
	}

	/**
	 * Options keep the colour they have in Notion, as long as that tells them apart.
	 *
	 * @param array<int, array<string, mixed>> $entries
	 * @return array<int, string>
	 */
	private static function colors( array $entries ): array {
		// Colours are never repeated: beyond the last one, the name has to do.
		return self::has_own_colors( $entries ) ? array_column( $entries, 'color' ) : array_pad( array_slice( self::COLORS, 0, count( $entries ) ), count( $entries ), 'gray' );
	}

	private static function color_class( string $color ): string {
		return 'notion-series-' . ( in_array( $color, self::COLORS, true ) ? $color : 'gray' );
	}

	// ==================== Drawing ====================

	/** @param array<int, array<string, mixed>> $records */
	private function number( array $records ): string {
		$label = empty( $this->config['hide_title'] ) ? '<span class="notion-chart-number-label">' . esc_html( $this->measure( 'value' )['label'] ) . '</span>' : '';
		return $label . '<strong class="notion-chart-number-value">' . esc_html( $this->format( $this->aggregate( $records, $this->config['value'] ?? array() ), 'value' ) ) . '</strong>';
	}

	private function donut(): string {
		$parts = array();
		foreach ( $this->categories as $category ) {
			if ( $category['values'][0] > 0 ) {
				$parts[] = $category + array( 'value' => $category['values'][0] );
			}
		}
		$total = (float) array_sum( array_column( $parts, 'value' ) );
		if ( $total <= 0 ) {
			return '';
		}
		$start = 0.0;
		$rings = '';
		$items = '';
		$gap   = count( $parts ) > 1 ? 0.6 : 0;
		foreach ( $parts as $part ) {
			$share  = 100 * $part['value'] / $total;
			$name   = '' === $part['label'] ? __( 'Untitled', 'notion-to-wordpress' ) : $part['label'];
			$value  = $this->format( $part['value'] );
			$class  = self::color_class( $part['color'] );
			$rings .= sprintf( '<circle class="%s" cx="21" cy="21" r="15.915" pathLength="100" stroke-dasharray="%s 100" stroke-dashoffset="%s"><title>%s</title></circle>', $class, self::percent( max( 0.4, $share - $gap ) ), self::percent( -$start ), esc_html( $name . ': ' . $value ) );
			$items .= '<li class="' . $class . '"><span>' . esc_html( $name ) . '</span> <span>' . esc_html( $value ) . '</span> <span>' . round( $share ) . '%</span></li>';
			$start += $share;
		}
		return '<div class="notion-chart-ring"><svg viewBox="0 0 42 42" aria-hidden="true">' . $rings . '</svg><span class="notion-chart-total">' . esc_html( $this->format( $total ) ) . '</span></div>'
			. '<ul class="notion-chart-legend">' . $items . '</ul>';
	}

	private function columns(): string {
		$this->set_scale();
		$groups = '';
		foreach ( $this->categories as $category ) {
			$groups .= '<div class="notion-chart-group"><div class="notion-chart-track">' . $this->marks( $category, 'bottom', 'height' ) . '</div><span class="notion-chart-label">' . esc_html( $category['label'] ) . '</span></div>';
		}
		return '<div class="notion-chart-plot" aria-hidden="true">' . $this->axis() . '<div class="notion-chart-area">' . $this->lines() . $groups . '</div></div>';
	}

	private function bars(): string {
		$this->set_scale();
		$rows = '';
		foreach ( $this->categories as $category ) {
			$rows .= '<div class="notion-chart-group"><span class="notion-chart-label">' . esc_html( $category['label'] ) . '</span><div class="notion-chart-track">' . $this->marks( $category, 'left', 'width' ) . '</div></div>';
		}
		return '<div class="notion-chart-plot" aria-hidden="true">' . $rows . '</div>';
	}

	/**
	 * The bars of one category, on top of or next to each other.
	 *
	 * @param Category $category
	 */
	private function marks( array $category, string $edge, string $size ): string {
		$html      = '';
		$is_beside = $this->is_beside();
		$positive  = 0.0;
		$negative  = 0.0;
		$sum       = array_sum( array_map( static fn( ?float $value ): float => abs( (float) $value ), $category['values'] ) );
		$labels    = ! empty( $this->config['show_data_labels'] );
		$is_shaded = ! empty( $this->config['color_by_value'] ) && 1 === count( $this->series ) && $this->high > 0;
		foreach ( $category['values'] as $index => $value ) {
			if ( null === $value || ( 0.0 === $value && count( $this->series ) > 1 ) ) {
				continue;
			}
			$length = $this->is_percent() && $sum > 0 ? 100 * $value / $sum : $value;
			if ( $is_beside ) {
				$from = 0.0;
			} elseif ( $length < 0 ) {
				$from      = $negative;
				$negative += $length;
			} else {
				$from      = $positive;
				$positive += $length;
			}
			$start  = $this->position( min( $from, $from + $length ) );
			$end    = $this->position( max( $from, $from + $length ) );
			$name   = count( $this->series ) > 1 ? $category['label'] . ' · ' . $this->series[ $index ]['label'] : $category['label'];
			$style  = $edge . ': ' . self::percent( $start ) . '%; ' . $size . ': ' . self::percent( $end - $start ) . '%';
			$style .= $is_shaded ? '; opacity: ' . round( 0.35 + 0.65 * max( 0, $value ) / $this->high, 2 ) : '';
			$color  = count( $this->series ) > 1 ? $this->series[ $index ]['color'] : $category['color'];
			$mark   = '<span class="notion-chart-mark ' . self::color_class( $color ) . ( $value < 0 ? ' is-negative' : '' ) . '" style="' . $style . '" title="' . esc_attr( $name . ': ' . $this->format( $value ) ) . '">'
				. ( $is_beside || 1 === count( $this->series ) ? '<span class="notion-chart-value' . ( $labels ? ' is-shown' : '' ) . '">' . esc_html( $this->format( $value ) ) . '</span>' : '' ) . '</span>';
			$html  .= $is_beside ? '<div class="notion-chart-slot">' . $mark . '</div>' : $mark;
		}
		return $html;
	}

	private function line(): string {
		$this->set_scale();
		$count  = count( $this->categories );
		$left   = static fn( int $index ): float => $count > 1 ? 100 * $index / ( $count - 1 ) : 50;
		$paths  = '';
		$dots   = '';
		$labels = '';
		foreach ( $this->series as $number => $series ) {
			$class  = self::color_class( $series['color'] );
			$points = array();
			foreach ( $this->categories as $index => $category ) {
				$value = $category['values'][ $number ];
				if ( null !== $value ) {
					$points[] = array( $left( $index ), 100 - $this->position( $value ) );
					$name     = $category['label'] . ( count( $this->series ) > 1 ? ' · ' . $series['label'] : '' ) . ': ' . $this->format( $value );
					$dots    .= '<span class="notion-chart-dot ' . $class . '" style="left: ' . self::percent( $left( $index ) ) . '%; bottom: ' . self::percent( $this->position( $value ) ) . '%" title="' . esc_attr( $name ) . '">'
						. ( empty( $this->config['show_data_labels'] ) || count( $this->series ) > 1 ? '' : '<span class="notion-chart-value is-shown">' . esc_html( $this->format( $value ) ) . '</span>' ) . '</span>';
				}
			}
			if ( count( $points ) > 1 ) {
				$path   = $this->path( $points );
				$zero   = 100 - $this->position( 0 );
				$paths .= 1 === count( $this->series ) && empty( $this->config['hide_line_fill_area'] ) ? '<path class="notion-chart-fill ' . $class . '" d="' . $path . ' L' . self::percent( end( $points )[0] ) . ' ' . self::percent( $zero ) . ' L' . self::percent( $points[0][0] ) . ' ' . self::percent( $zero ) . ' Z"/>' : '';
				$paths .= '<path class="notion-chart-stroke ' . $class . '" d="' . $path . '"/>';
			}
		}
		$step = max( 1, (int) ceil( $count / self::MAX_LABELS ) );
		foreach ( $this->categories as $index => $category ) {
			if ( 0 === $index % $step ) {
				$labels .= '<span class="notion-chart-label" style="left: ' . self::percent( $left( $index ) ) . '%">' . esc_html( $category['label'] ) . '</span>';
			}
		}
		return '<div class="notion-chart-plot" aria-hidden="true">' . $this->axis() . '<div class="notion-chart-area">' . $this->lines() . '<svg viewBox="0 0 100 100" preserveAspectRatio="none">' . $paths . '</svg>' . $dots . '</div><div class="notion-chart-labels">' . $labels . '</div></div>';
	}

	/** @param array<int, array{0: float, 1: float}> $points */
	private function path( array $points ): string {
		$path     = '';
		$previous = array( 0.0, 0.0 );
		foreach ( $points as $index => $point ) {
			$position = self::percent( $point[0] ) . ' ' . self::percent( $point[1] );
			if ( 0 === $index ) {
				$path = 'M' . $position;
			} elseif ( ! empty( $this->config['smooth_line'] ) ) {
				// Level at every point, so the curve never exceeds the values.
				$middle = self::percent( ( $previous[0] + $point[0] ) / 2 );
				$path  .= ' C' . $middle . ' ' . self::percent( $previous[1] ) . ' ' . $middle . ' ' . self::percent( $point[1] ) . ' ' . $position;
			} else {
				$path .= ' L' . $position;
			}
			$previous = $point;
		}
		return $path;
	}

	private function legend(): string {
		if ( count( $this->series ) < 2 || 'off' === ( $this->config['legend_position'] ?? '' ) ) {
			return '';
		}
		$items = '';
		foreach ( $this->series as $series ) {
			$items .= '<li class="' . self::color_class( $series['color'] ) . '">' . esc_html( $series['label'] ) . '</li>';
		}
		return '<ul class="notion-chart-legend" aria-hidden="true">' . $items . '</ul>';
	}

	private function table(): string {
		$axis = (string) ( $this->config['x_axis']['property_id'] ?? $this->config['x_axis_property_id'] ?? '' );
		$html = '<tr><th scope="col">' . esc_html( Database_Renderer::property_name( $this->schema, $axis ) ) . '</th>';
		foreach ( $this->series as $series ) {
			$html .= '<th scope="col">' . esc_html( $series['label'] ) . '</th>';
		}
		$html .= '</tr>';
		$body  = '';
		foreach ( $this->categories as $category ) {
			$body .= '<tr><th scope="row">' . esc_html( $category['label'] ) . '</th>';
			foreach ( $category['values'] as $value ) {
				$body .= '<td>' . esc_html( $this->format( $value ) ) . '</td>';
			}
			$body .= '</tr>';
		}
		return '<details class="notion-chart-data"><summary>' . esc_html__( 'Show data', 'notion-to-wordpress' ) . '</summary><div class="notion-table-wrap"><table class="notion-table"><thead>' . $html . '</thead><tbody>' . $body . '</tbody></table></div></details>';
	}

	// ==================== Scale ====================

	private function is_beside(): bool {
		return 'side_by_side' === ( $this->config['group_style'] ?? '' ) && count( $this->series ) > 1;
	}

	private function is_percent(): bool {
		return 'percent' === ( $this->config['group_style'] ?? '' ) && count( $this->series ) > 1 && 'line' !== $this->config['chart_type'];
	}

	/** Ends of the value axis on round numbers. */
	private function set_scale(): void {
		if ( $this->is_percent() ) {
			$this->high = 100;
			return;
		}
		$is_stacked = 'line' !== $this->config['chart_type'] && ! $this->is_beside();
		$values     = array_column( $this->config['reference_lines'] ?? array(), 'value' );
		$values[]   = 0;
		foreach ( $this->categories as $category ) {
			$numbers  = array_filter( $category['values'], 'is_float' );
			$positive = array_filter( $numbers, static fn( float $value ): bool => $value > 0 );
			$negative = array_filter( $numbers, static fn( float $value ): bool => $value < 0 );
			$values[] = $is_stacked ? array_sum( $positive ) : max( 0, ...$numbers );
			$values[] = $is_stacked ? array_sum( $negative ) : min( 0, ...$numbers );
		}
		$step       = self::step( max( $values ) - min( $values ) );
		$this->low  = (float) ( $this->config['y_axis_min'] ?? $step * floor( min( $values ) / $step ) );
		$this->high = (float) ( $this->config['y_axis_max'] ?? $step * ceil( max( $values ) / $step ) );
		if ( $this->high <= $this->low ) {
			$this->high = $this->low + 1;
		}
	}

	private static function step( float $span ): float {
		if ( $span <= 0 ) {
			return 1.0;
		}
		$power = 10 ** floor( log10( $span / 4 ) );
		foreach ( self::STEPS as $unit ) {
			if ( $unit * $power * 4 >= $span ) {
				return (float) $unit * $power;
			}
		}
		return 10 * $power;
	}

	/** Distance of a value from the lower end, in percent. */
	private function position( float $value ): float {
		return max( 0, min( 100, 100 * ( $value - $this->low ) / ( $this->high - $this->low ) ) );
	}

	/** @return array<int, float> */
	private function ticks(): array {
		$step  = self::step( $this->high - $this->low );
		$ticks = array();
		for ( $value = $step * ceil( $this->low / $step ); $value <= $this->high + $step / 1000; $value += $step ) {
			$ticks[] = round( $value, 6 );
		}
		return $ticks;
	}

	private function axis(): string {
		$html = '';
		foreach ( $this->ticks() as $tick ) {
			$html .= '<span style="bottom: ' . self::percent( $this->position( $tick ) ) . '%">' . esc_html( $this->is_percent() ? $tick . '%' : $this->format( $tick ) ) . '</span>';
		}
		return '<div class="notion-chart-axis">' . $html . '</div>';
	}

	/** Grid and reference lines. */
	private function lines(): string {
		$html = '';
		if ( ! in_array( $this->config['grid_lines'] ?? '', array( 'none', 'vertical' ), true ) ) {
			foreach ( $this->ticks() as $tick ) {
				$html .= '<i class="notion-chart-grid" style="bottom: ' . self::percent( $this->position( $tick ) ) . '%"></i>';
			}
		}
		foreach ( $this->config['reference_lines'] ?? array() as $line ) {
			$html .= '<i class="notion-chart-reference' . ( 'solid' === ( $line['dash_style'] ?? '' ) ? ' is-solid' : '' ) . '" style="bottom: ' . self::percent( $this->position( (float) $line['value'] ) ) . '%"><span>'
				. esc_html( trim( ( $line['label'] ?? '' ) . ' ' . $this->format( (float) $line['value'] ) ) ) . '</span></i>';
		}
		return $html;
	}

	private static function percent( float $value ): string {
		return (string) round( $value, 2 );
	}
}
