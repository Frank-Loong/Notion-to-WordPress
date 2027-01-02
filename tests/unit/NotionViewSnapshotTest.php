<?php
declare(strict_types=1);

use Foldship\Services\API;

final class ViewSnapshotApiFixture extends API {
	public array $calls        = array();
	public array $batches      = array();
	public array $responses    = array();
	public bool $reverse_batch = false;
	public function __construct() {}
	public function send_request( string $endpoint, string $method = 'GET', array $data = array() ): array {
		$this->calls[] = array( $endpoint, $method, $data );
		return array_shift( $this->responses );
	}
	public function batch_send_requests( array $endpoints ): array {
		$this->batches[] = array_values( $endpoints );
		$results         = array();
		foreach ( $endpoints as $key => $endpoint ) {
			$this->calls[]   = array( $endpoint, 'GET', array() );
			$results[ $key ] = array_shift( $this->responses );
		}
		return $this->reverse_batch ? array_reverse( $results, true ) : $results;
	}
}

final class NotionViewSnapshotTest extends PHPUnit\Framework\TestCase {
	public function test_first_view_preserves_filters_sort_and_paginates(): void {
		$GLOBALS['__wp_options'] = array();
		$api                     = new ViewSnapshotApiFixture();
		$filter                  = array(
			'property' => 'Status',
			'status'   => array( 'equals' => 'Done' ),
		);
		$sorts                   = array(
			array(
				'property'  => 'Name',
				'direction' => 'ascending',
			),
		);
		$api->responses          = array(
			array( 'results' => array( array( 'id' => 'view-first' ), array( 'id' => 'view-second' ) ) ),
			array(
				'parent'         => array( 'database_id' => 'db' ),
				'data_source_id' => 'source',
				'filter'         => $filter,
				'sorts'          => $sorts,
			),
			array(
				'results'     => array( array( 'id' => 'one' ) ),
				'has_more'    => true,
				'next_cursor' => 'next',
			),
			array(
				'results'  => array( array( 'id' => 'two' ) ),
				'has_more' => false,
			),
			array( 'properties' => array( 'Status' => array( 'type' => 'status' ) ) ),
		);
		$snapshot                = $api->get_database_view_snapshots( 'db' )[0];
		$this->assertSame( array( 'one', 'two' ), array_column( $snapshot['records'], 'id' ) );
		$this->assertSame( 'views/view-first', $api->calls[1][0] );
		$this->assertSame( $filter, $api->calls[2][2]['filter'] );
		$this->assertSame( $sorts, $api->calls[2][2]['sorts'] );
		$this->assertSame( 'next', $api->calls[3][2]['start_cursor'] );
		// The columns are those of the data source that the view shows.
		$this->assertSame( array( 'Status' ), array_keys( $snapshot['properties'] ) );
	}

	public function test_explicit_view_cannot_read_another_database(): void {
		$GLOBALS['__wp_options']['foldship_options'] = array( 'embedded_database_view_ids' => array( 'db' => 'selected' ) );
		$api            = new ViewSnapshotApiFixture();
		$api->responses = array(
			array(
				'parent'         => array( 'database_id' => 'other' ),
				'data_source_id' => 'source',
			),
		);
		$this->expectException( RuntimeException::class );
		$api->get_database_view_snapshots( 'db' );
	}

	public function test_repeated_cursor_fails_instead_of_returning_partial_rows(): void {
		$GLOBALS['__wp_options'] = array();
		$api                     = new ViewSnapshotApiFixture();
		$api->responses          = array(
			array( 'results' => array( array( 'id' => 'view' ) ) ),
			array(
				'parent'         => array( 'database_id' => 'db' ),
				'data_source_id' => 'source',
			),
			array(
				'results'     => array(),
				'has_more'    => true,
				'next_cursor' => 'same',
			),
			array(
				'results'     => array(),
				'has_more'    => true,
				'next_cursor' => 'same',
			),
		);
		$this->expectException( RuntimeException::class );
		$api->get_database_view_snapshots( 'db' );
	}

	/** @dataProvider viewFilters */
	public function test_quick_filters_stay_within_two_levels( ?array $filter, ?array $quick, array $expected ): void {
		$this->assertSame(
			$expected,
			foldship_call(
				API::class,
				'view_filter',
				array(
					'filter'        => $filter,
					'quick_filters' => $quick,
				)
			)
		);
	}

	public function viewFilters(): array {
		[$a, $b, $c] = array_map(
			static fn( string $name ): array => array(
				'property' => $name,
				'checkbox' => array( 'equals' => true ),
			),
			array( 'A', 'B', 'C' )
		);
		$quick       = array(
			'C' => array( 'checkbox' => array( 'equals' => true ) ),
			'D' => null,
		);
		return array(
			'nothing'             => array( null, null, array() ),
			'only the view'       => array( array( 'or' => array( $a, $b ) ), array(), array( 'or' => array( $a, $b ) ) ),
			'only a quick filter' => array( null, $quick, $c ),
			'one condition'       => array( $a, $quick, array( 'and' => array( $a, $c ) ) ),
			'and'                 => array( array( 'and' => array( $a, array( 'or' => array( $a, $b ) ) ) ), $quick, array( 'and' => array( $a, array( 'or' => array( $a, $b ) ), $c ) ) ),
			'or'                  => array( array( 'or' => array( $a, array( 'and' => array( $a, $b ) ) ) ), $quick, array( 'or' => array( array( 'and' => array( $a, $c ) ), array( 'and' => array( $a, $b, $c ) ) ) ) ),
		);
	}

	public function test_multiple_views_and_dashboard_widgets_are_fetched_in_batches(): void {
		$GLOBALS['__wp_options'] = array();
		$api                     = new ViewSnapshotApiFixture();
		$api->reverse_batch      = true;
		$api->responses          = array(
			array(
				'results' => array(
					array( 'id' => 'v1' ),
					array( 'id' => 'v2' ),
				),
			),
			array(
				'parent'         => array( 'database_id' => 'db' ),
				'type'           => 'dashboard',
				'configuration'  => array(
					'rows' => array(
						array(
							'widgets' => array(
								array( 'view_id' => 'w1' ),
								array( 'view_id' => 'w2' ),
							),
						),
					),
				),
			),
			array(
				'parent'         => array( 'database_id' => 'db' ),
				'type'           => 'table',
				'data_source_id' => 'ds1',
			),
			array(
				'id'             => 'w1',
				'type'           => 'table',
				'data_source_id' => 'ds1',
			),
			array(
				'id'             => 'w2',
				'type'           => 'list',
				'data_source_id' => 'ds2',
			),
			array( 'properties' => array( 'Title' => array( 'type' => 'title' ) ) ),
			array( 'properties' => array( 'Name' => array( 'type' => 'title' ) ) ),
			array( 'results' => array( array( 'id' => 'r1' ) ), 'has_more' => false ),
			array( 'results' => array( array( 'id' => 'r2' ) ), 'has_more' => false ),
			array( 'results' => array( array( 'id' => 'r3' ) ), 'has_more' => false ),
		);

		$snapshots = $api->get_database_view_snapshots( 'db', true );

		$this->assertCount( 2, $snapshots );
		$this->assertSame( 'dashboard', $snapshots[0]['view']['type'] );
		$this->assertSame( 'table', $snapshots[1]['view']['type'] );
		$this->assertSame( array( 'views/v1', 'views/v2' ), $api->batches[0] );
		$this->assertSame( array( 'views/w1', 'views/w2' ), $api->batches[1] );
		$this->assertSame( array( 'data_sources/ds1', 'data_sources/ds2' ), $api->batches[2] );
		$this->assertSame( array( 'r1' ), array_column( $snapshots[0]['widgets']['w1']['records'], 'id' ) );
		$this->assertSame( array( 'r2' ), array_column( $snapshots[0]['widgets']['w2']['records'], 'id' ) );
		$this->assertSame( array( 'r3' ), array_column( $snapshots[1]['records'], 'id' ) );
	}
}
