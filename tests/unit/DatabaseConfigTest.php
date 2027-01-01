<?php
declare(strict_types=1);

use Foldship\Core\Settings;
use Foldship\Services\Database_Config;
use PHPUnit\Framework\TestCase;

final class DatabaseConfigTest extends TestCase {
	private const FIRST  = 'aaaaaaaa1111aaaa1111aaaa1111aaaa';
	private const SECOND = 'bbbbbbbb2222bbbb2222bbbb2222bbbb';

	protected function setUp(): void {
		$GLOBALS['__wp_options'] = array();
	}

	/** @param array<int, array<string, mixed>> $databases */
	private function configure( array $databases ): void {
		$GLOBALS['__wp_options'][ Settings::OPTION ] = array( 'databases' => $databases );
	}

	public function test_lists_each_database_once_with_its_defaults(): void {
		$this->configure(
			array(
				array( 'id' => self::FIRST ),
				array(
					'id'          => self::SECOND,
					'name'        => 'Docs',
					'post_type'   => 'page',
					'post_status' => 'publish',
				),
				array( 'id' => 'AAAAAAAA-1111-AAAA-1111-AAAA1111AAAA' ),
				array( 'id' => '  ' ),
			)
		);

		$databases = Database_Config::all();

		$this->assertSame( array( self::FIRST, self::SECOND ), array_column( $databases, 'id' ) );
		$this->assertSame( array( 'post', 'page' ), array_column( $databases, 'post_type' ) );
		$this->assertSame( array( 'draft', 'publish' ), array_column( $databases, 'post_status' ) );
	}

	public function test_nothing_is_configured_at_first(): void {
		$this->assertSame( array(), Database_Config::all() );
		$this->assertFalse( Settings::is_configured() );
	}

	public function test_finds_a_database_whatever_the_form_of_its_id(): void {
		$this->configure( array( array( 'id' => self::FIRST ), array( 'id' => 'bbbbbbbb-2222-bbbb-2222-bbbb2222bbbb' ) ) );

		$this->assertSame( self::FIRST, Database_Config::find( 'AAAAAAAA-1111-AAAA-1111-AAAA1111AAAA' )['id'] ?? null );
		$this->assertSame( 'bbbbbbbb-2222-bbbb-2222-bbbb2222bbbb', Database_Config::find( self::SECOND )['id'] ?? null );
		$this->assertNull( Database_Config::find( str_repeat( '9', 32 ) ) );
		$this->assertNull( Database_Config::find( '' ) );
	}

	/** @dataProvider links */
	public function test_reads_the_id_from_links( string $input, string $id ): void {
		$this->assertSame( $id, Database_Config::parse_id( $input ) );
	}

	/** @return array<string, array{0: string, 1: string}> */
	public function links(): array {
		return array(
			'plain'     => array( self::FIRST, self::FIRST ),
			'hyphens'   => array( 'AAAAAAAA-1111-AAAA-1111-AAAA1111AAAA', self::FIRST ),
			'link'      => array( 'https://www.notion.so/team/Blog-' . self::FIRST . '?v=' . self::SECOND, self::FIRST ),
			'not an ID' => array( 'BAD_ID', '' ),
			'nothing'   => array( '', '' ),
		);
	}

	public function test_sync_progress_is_kept_per_database_and_apart_from_the_settings(): void {
		$this->configure( array( array( 'id' => self::FIRST ) ) );
		$settings = $GLOBALS['__wp_options'][ Settings::OPTION ];

		Database_Config::update_sync_state(
			'AAAAAAAA-1111-AAAA-1111-AAAA1111AAAA',
			array(
				'cursor' => 'one',
				'round'  => 3,
			)
		);
		Database_Config::update_sync_state( self::SECOND, array( 'cursor' => 'two' ) );
		Database_Config::update_sync_state( self::FIRST, array( 'cursor' => 'three' ) );

		$first = Database_Config::get_sync_state( self::FIRST );
		$this->assertSame( 'three', $first['cursor'] );
		$this->assertSame( 3, $first['round'] );
		$this->assertSame( 'two', Database_Config::get_sync_state( 'bbbbbbbb-2222-bbbb-2222-bbbb2222bbbb' )['cursor'] );
		$this->assertSame( '', Database_Config::get_sync_state( 'never-synced' )['cursor'] );
		$this->assertSame( $settings, $GLOBALS['__wp_options'][ Settings::OPTION ] );
	}
}
