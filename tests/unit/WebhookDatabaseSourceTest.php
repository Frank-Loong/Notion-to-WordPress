<?php
declare(strict_types=1);

use NTWP\Framework\Autoloader;
use NTWP\Handlers\Webhook;

final class WebhookDatabaseSourceTest extends \PHPUnit\Framework\TestCase {
	/** @var \ReflectionMethod */
	private $extract_database_id;

	/** @var \ReflectionMethod */
	private $parse_event_timestamp;

	/** @var \ReflectionMethod */
	private $classify_event;

	/** @var Webhook */
	private $webhook;

	protected function setUp(): void {
		Autoloader::register( dirname( __DIR__, 2 ) );
		$reflection                  = new \ReflectionClass( Webhook::class );
		$this->webhook               = new Webhook();
		$this->extract_database_id   = $reflection->getMethod( 'extract_database_id' );
		$this->parse_event_timestamp = $reflection->getMethod( 'parse_event_timestamp' );
		$this->classify_event        = $reflection->getMethod( 'classify_event' );
		$this->extract_database_id->setAccessible( true );
		$this->parse_event_timestamp->setAccessible( true );
		$this->classify_event->setAccessible( true );
	}

	public function test_reads_database_from_page_parent_payload(): void {
		$database_id = $this->extract_database_id->invoke(
			$this->webhook,
			array( 'event' => array( 'data' => array( 'parent' => array( 'database_id' => 'database-a' ) ) ) )
		);

		$this->assertSame( 'database-a', $database_id );
	}

	public function test_reads_database_event_entity_id(): void {
		$database_id = $this->extract_database_id->invoke(
			$this->webhook,
			array( 'entity' => array( 'type' => 'database', 'id' => 'database-b' ) )
		);

		$this->assertSame( 'database-b', $database_id );
	}

	public function test_reads_database_and_data_source_from_modern_parent_and_entity(): void {
		$this->assertSame(
			'a42a62ed-9b51-4b98-9dea-ea6d091bc508',
			$this->extract_database_id->invoke(
				$this->webhook,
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
			$this->extract_database_id->invoke(
				$this->webhook,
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
			$this->extract_database_id->invoke(
				$this->webhook,
				array(
					'entity' => array(
						'type' => 'data_source',
						'id'   => 'c42a62ed-9b51-4b98-9dea-ea6d091bc510',
					),
				)
			)
		);
	}

	public function test_returns_empty_value_when_source_is_absent(): void {
		$this->assertSame( '', $this->extract_database_id->invoke( $this->webhook, array() ) );
	}

	public function test_parses_iso8601_and_unix_timestamps(): void {
		$this->assertSame(
			strtotime( '2026-12-22T12:00:00.000Z' ),
			$this->parse_event_timestamp->invoke( $this->webhook, '2026-12-22T12:00:00.000Z' )
		);
		$this->assertSame( 1700000000, $this->parse_event_timestamp->invoke( $this->webhook, 1700000000 ) );
		$this->assertSame( 1700000000, $this->parse_event_timestamp->invoke( $this->webhook, '1700000000' ) );
		$this->assertNull( $this->parse_event_timestamp->invoke( $this->webhook, '' ) );
		$this->assertNull( $this->parse_event_timestamp->invoke( $this->webhook, 'not-a-timestamp' ) );
	}

	public function test_classifies_modern_and_legacy_notion_events(): void {
		$this->assertSame( 'page_updated', $this->classify_event->invoke( $this->webhook, 'page.properties_updated' ) );
		$this->assertSame( 'page_updated', $this->classify_event->invoke( $this->webhook, 'page.property_updated' ) );
		$this->assertSame( 'page_updated', $this->classify_event->invoke( $this->webhook, 'page.content_updated' ) );
		$this->assertSame( 'page_updated', $this->classify_event->invoke( $this->webhook, 'page.moved' ) );
		$this->assertSame( 'page_deleted', $this->classify_event->invoke( $this->webhook, 'page.deleted' ) );
		$this->assertSame( 'database_updated', $this->classify_event->invoke( $this->webhook, 'data_source.content_updated' ) );
		$this->assertSame( 'database_updated', $this->classify_event->invoke( $this->webhook, 'database.schema_updated' ) );
		$this->assertSame( 'sync', $this->classify_event->invoke( $this->webhook, 'block.created' ) );
	}

	/** @dataProvider addresses */
	public function test_ip_ranges( string $ip, string $range, bool $matches ): void {
		$method = new \ReflectionMethod( Webhook::class, 'ip_in_range' );
		$method->setAccessible( true );

		$this->assertSame( $matches, $method->invoke( null, $ip, $range ) );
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
		$method = new \ReflectionMethod( Webhook::class, 'is_ip_allowed' );
		$method->setAccessible( true );
		$_SERVER['REMOTE_ADDR'] = '198.51.100.1';

		$this->assertTrue( $method->invoke( null, '' ) );
		$this->assertTrue( $method->invoke( null, '198.51.100.1,' ) );
		$this->assertFalse( $method->invoke( null, '203.0.113.7,' ) );
	}
}
