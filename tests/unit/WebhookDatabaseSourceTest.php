<?php
declare(strict_types=1);

use Foldship\Framework\Autoloader;
use Foldship\Handlers\Webhook;

final class WebhookDatabaseSourceTest extends \PHPUnit\Framework\TestCase {
	/** @var Webhook */
	private $webhook;

	protected function setUp(): void {
		Autoloader::register( dirname( __DIR__, 2 ) );
		$this->webhook = new Webhook();
	}

	public function test_reads_database_from_page_parent_payload(): void {
		$database_id = foldship_call(
			$this->webhook,
			'extract_database_id',
			array( 'event' => array( 'data' => array( 'parent' => array( 'database_id' => 'database-a' ) ) ) )
		);

		$this->assertSame( 'database-a', $database_id );
	}

	public function test_reads_database_event_entity_id(): void {
		$database_id = foldship_call(
			$this->webhook,
			'extract_database_id',
			array(
				'entity' => array(
					'type' => 'database',
					'id'   => 'database-b',
				),
			)
		);

		$this->assertSame( 'database-b', $database_id );
	}

	public function test_reads_database_and_data_source_from_modern_parent_and_entity(): void {
		$this->assertSame(
			'a42a62ed-9b51-4b98-9dea-ea6d091bc508',
			foldship_call(
				$this->webhook,
				'extract_database_id',
				array(
					'data' => array(
						'parent' => array(
							'type' => 'database',
							'id'   => 'a42a62ed-9b51-4b98-9dea-ea6d091bc508',
						),
					),
				)
			)
		);

		$this->assertSame(
			'b42a62ed-9b51-4b98-9dea-ea6d091bc509',
			foldship_call(
				$this->webhook,
				'extract_database_id',
				array(
					'data' => array(
						'parent' => array(
							'type' => 'data_source',
							'id'   => 'b42a62ed-9b51-4b98-9dea-ea6d091bc509',
						),
					),
				)
			)
		);

		$this->assertSame(
			'c42a62ed-9b51-4b98-9dea-ea6d091bc510',
			foldship_call(
				$this->webhook,
				'extract_database_id',
				array(
					'entity' => array(
						'type' => 'data_source',
						'id'   => 'c42a62ed-9b51-4b98-9dea-ea6d091bc510',
					),
				)
			)
		);
	}

	public function test_an_embedded_database_may_be_reported_as_a_block(): void {
		$event = array(
			'type'   => 'data_source.content_updated',
			'entity' => array(
				'type' => 'block',
				'id'   => 'database-c',
			),
			'data'   => array(
				'parent' => array(
					'type' => 'page',
					'id'   => 'page-a',
				),
			),
		);

		$this->assertSame( 'database-c', foldship_call( $this->webhook, 'extract_database_id', $event ) );
		$this->assertSame( '', foldship_call( $this->webhook, 'extract_database_id', array_merge( $event, array( 'type' => 'page.content_updated' ) ) ) );
	}

	public function test_returns_empty_value_when_source_is_absent(): void {
		$this->assertSame( '', foldship_call( $this->webhook, 'extract_database_id', array() ) );
	}

	public function test_parses_iso8601_and_unix_timestamps(): void {
		$this->assertSame(
			strtotime( '2026-12-22T12:00:00.000Z' ),
			foldship_call( $this->webhook, 'parse_event_timestamp', '2026-12-22T12:00:00.000Z' )
		);
		$this->assertSame( 1700000000, foldship_call( $this->webhook, 'parse_event_timestamp', 1700000000 ) );
		$this->assertSame( 1700000000, foldship_call( $this->webhook, 'parse_event_timestamp', '1700000000' ) );
		$this->assertNull( foldship_call( $this->webhook, 'parse_event_timestamp', '' ) );
		$this->assertNull( foldship_call( $this->webhook, 'parse_event_timestamp', 'not-a-timestamp' ) );
	}

	/** @dataProvider addresses */
	public function test_ip_ranges( string $ip, string $range, bool $matches ): void {
		$this->assertSame( $matches, foldship_call( Webhook::class, 'ip_in_range', $ip, $range ) );
	}

	/** @return array<int, array{0: string, 1: string, 2: bool}> */
	public function addresses(): array {
		return array(
			array( '203.0.113.7', '203.0.113.7', true ),
			array( '203.0.113.7', '203.0.113.0/24', true ),
			array( '203.0.114.7', '203.0.113.0/24', false ),
			array( '2001:db8::7', '2001:db8::/32', true ),
			array( '2001:db9::7', '2001:db8::/32', false ),
			array( '203.0.113.7', '2001:db8::/32', false ),
			array( '203.0.113.7', '', false ),
			array( '203.0.113.7', 'not-an-address', false ),
		);
	}

	public function test_an_empty_whitelist_entry_does_not_allow_everyone(): void {
		$_SERVER['REMOTE_ADDR'] = '198.51.100.1';

		$this->assertTrue( foldship_call( Webhook::class, 'is_ip_allowed', '' ) );
		$this->assertTrue( foldship_call( Webhook::class, 'is_ip_allowed', '198.51.100.1,' ) );
		$this->assertFalse( foldship_call( Webhook::class, 'is_ip_allowed', '203.0.113.7,' ) );
	}
}
