<?php
declare(strict_types=1);

use Foldship\Services\Database_Chart;
use PHPUnit\Framework\TestCase;

/** Charts with gaps in their data. */
final class DatabaseChartTest extends TestCase {

	private const SCHEMA = array(
		'Name'  => array(
			'id'   => 'title',
			'type' => 'title',
		),
		'Team'  => array(
			'id'     => 'team',
			'type'   => 'select',
			'select' => array(
				'options' => array(
					array(
						'name'  => 'Red',
						'color' => 'red',
					),
					array(
						'name'  => 'Blue',
						'color' => 'blue',
					),
				),
			),
		),
		'Phase' => array(
			'id'     => 'phase',
			'type'   => 'select',
			'select' => array(
				'options' => array(
					array( 'name' => 'One' ),
					array( 'name' => 'Two' ),
				),
			),
		),
		'Hours' => array(
			'id'     => 'hours',
			'type'   => 'number',
			'number' => array( 'format' => 'number' ),
		),
	);

	/** @return array<string, mixed> */
	private static function row( string $team, string $phase, ?float $hours ): array {
		return array(
			'properties' => array(
				'Name'  => array(
					'type'  => 'title',
					'title' => array( array( 'plain_text' => $team ) ),
				),
				'Team'  => array(
					'type'   => 'select',
					'select' => array( 'name' => $team ),
				),
				'Phase' => array(
					'type'   => 'select',
					'select' => array( 'name' => $phase ),
				),
				'Hours' => array(
					'type'   => 'number',
					'number' => $hours,
				),
			),
		);
	}

	/** @return array<string, array{0: array<string, mixed>}> */
	public function charts(): array {
		$average = array(
			'x_axis' => array( 'property_id' => 'team' ),
			'y_axis' => array(
				'property_id' => 'hours',
				'aggregator'  => 'average',
			),
		);
		return array(
			'line of groups'    => array( array( 'chart_type' => 'line' ) + $average ),
			'line of rows'      => array(
				array(
					'chart_type'         => 'line',
					'x_axis_property_id' => 'title',
					'y_axis_property_id' => 'hours',
				),
			),
			'columns'           => array( array( 'chart_type' => 'column' ) + $average ),
			'columns in groups' => array(
				array(
					'chart_type'  => 'column',
					'group_style' => 'side_by_side',
					'stack_by'    => array( 'property_id' => 'phase' ),
				) + $average,
			),
		);
	}

	/**
	 * @dataProvider charts
	 * @param array<string, mixed> $config
	 */
	public function test_a_category_without_numbers_leaves_a_gap( array $config ): void {
		$html = Database_Chart::render( array( self::row( 'Red', 'One', 4.0 ), self::row( 'Red', 'Two', 4.0 ), self::row( 'Blue', 'One', null ) ), self::SCHEMA, $config );

		$this->assertStringContainsString( '<th scope="row">Blue</th><td>–</td>', $html );
		$this->assertStringContainsString( ': 4"', $html );
	}
}
