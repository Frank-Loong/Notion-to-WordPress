<?php
declare(strict_types=1);

use Foldship\Core\Settings;
use Foldship\Services\Database_Config;
use PHPUnit\Framework\TestCase;

final class SettingsTest extends TestCase {
	private const DATABASE = 'a1b2c3d4e5f6a1b2c3d4e5f6a1b2c3d4';

	protected function setUp(): void {
		$GLOBALS['__wp_options'] = array();
	}

	/** @return array<string, mixed> */
	private function submit( array $form ): array {
		$settings = Settings::from_form( $form );
		$this->assertIsArray( $settings, $settings instanceof WP_Error ? $settings->get_error_message() : '' );
		return $settings;
	}

	private function rejected_field( array $form ): string {
		$error = Settings::from_form( $form );
		$this->assertInstanceOf( WP_Error::class, $error );
		return $error->get_error_data();
	}

	public function test_missing_settings_have_their_default(): void {
		$GLOBALS['__wp_options'][ Settings::OPTION ] = array( 'output_format' => 'gutenberg' );

		$this->assertSame( 'gutenberg', Settings::get( 'output_format' ) );
		$this->assertSame( 'trash', Settings::get( 'deletion_action' ) );
	}

	public function test_changing_one_setting_keeps_the_others(): void {
		$GLOBALS['__wp_options'][ Settings::OPTION ] = array(
			'a' => 1,
			'b' => 2,
		);

		Settings::update( array( 'b' => 3 ) );

		$this->assertSame(
			array(
				'a' => 1,
				'b' => 3,
			),
			$GLOBALS['__wp_options'][ Settings::OPTION ]
		);
	}

	public function test_a_form_without_values_gives_valid_settings(): void {
		$settings = $this->submit( array() );

		$this->assertSame( array(), array_diff_key( $settings, Settings::defaults() ), 'Only known settings are stored' );
		$this->assertSame( 0, $settings['webhook_enabled'] );
		$this->assertSame( 'foldship_ten_minutes', $settings['sync_schedule'] );
		$this->assertSame( 1, $settings['debug_level'] );
		$this->assertSame( Settings::FIELD_NAMES, $settings['field_mapping'] );
	}

	public function test_only_offered_values_are_accepted(): void {
		$settings = $this->submit(
			array(
				'sync_schedule'      => 'every_second',
				'debug_level'        => '9',
				'log_retention_days' => '7',
				'plugin_language'    => 'en_US',
			)
		);

		$this->assertSame( array( 'foldship_ten_minutes', 1, 7, 'en_US' ), array( $settings['sync_schedule'], $settings['debug_level'], $settings['log_retention_days'], $settings['plugin_language'] ) );
	}

	public function test_the_key_changes_only_when_one_is_entered(): void {
		$key = 'ntn_' . str_repeat( 'a', 40 );

		$this->assertArrayNotHasKey( 'notion_api_key', $this->submit( array( 'notion_api_key' => '' ) ) );
		$this->assertSame( $key, $this->submit( array( 'notion_api_key' => " $key " ) )['notion_api_key'] );
		$this->assertSame(
			'',
			$this->submit(
				array(
					'notion_api_key' => $key,
					'clear_api_key'  => '1',
				)
			)['notion_api_key']
		);
		$this->assertSame( 'notion_api_key', $this->rejected_field( array( 'notion_api_key' => 'short_key' ) ) );
		$this->assertSame( 'notion_api_key', $this->rejected_field( array( 'notion_api_key' => str_repeat( 'a', 30 ) . ' ' . str_repeat( 'a', 30 ) ) ) );
	}

	public function test_databases_are_read_from_links(): void {
		$rows = array(
			array(
				'id'          => 'https://www.notion.so/team/Blog-' . self::DATABASE . '?v=' . str_repeat( 'b', 32 ),
				'name'        => 'Blog',
				'post_type'   => 'page',
				'post_status' => 'publish',
			),
			array( 'id' => '' ),
			array(
				'id'          => self::DATABASE,
				'name'        => 'Blog again',
				'post_status' => 'anything',
			),
		);

		$this->assertSame(
			array(
				array(
					'id'            => self::DATABASE,
					'name'          => 'Blog again',
					'post_type'     => 'post',
					'post_status'   => 'draft',
					'filters'       => array(),
					'field_mapping' => array(),
				),
			),
			$this->submit( array( 'databases' => $rows ) )['databases']
		);
		$this->assertSame( 'databases_1_id', $this->rejected_field( array( 'databases' => array( $rows[0], array( 'id' => 'not-an-id' ) ) ) ) );
	}

	public function test_a_database_has_conditions_and_names_of_its_own(): void {
		$database = $this->submit(
			array(
				'databases' => array(
					array(
						'id'            => self::DATABASE,
						'filters'       => array(
							3 => array(
								'property' => ' Site ',
								'value'    => 'Blog, News',
								'not'      => '0',
							),
							7 => array(
								'property' => 'Archived',
								'value'    => '',
								'not'      => '1',
							),
							8 => array( 'value' => 'without a property' ),
						),
						'field_mapping' => array(
							'title'   => 'Name',
							'slug'    => ' ',
							'unknown' => 'x',
						),
					),
				),
			)
		)['databases'][0];

		$this->assertSame(
			array(
				array(
					'property' => 'Site',
					'value'    => 'Blog, News',
					'not'      => false,
				),
				array(
					'property' => 'Archived',
					'value'    => '',
					'not'      => true,
				),
			),
			$database['filters']
		);
		$this->assertSame( array( 'title' => 'Name' ), $database['field_mapping'] );
	}

	public function test_a_condition_stored_by_an_earlier_version_still_applies(): void {
		$this->assertSame(
			array(
				array(
					'property' => 'Site',
					'value'    => 'Blog',
					'not'      => false,
				),
			),
			Database_Config::filters(
				array(
					'filter_property' => 'Site',
					'filter_value'    => 'Blog',
				)
			)
		);
		$this->assertSame( array(), Database_Config::filters( array( 'filter_property' => '' ) ) );
	}

	public function test_a_view_link_names_the_database_and_the_view(): void {
		$view     = str_repeat( 'c', 32 );
		$settings = $this->submit(
			array(
				'embedded_views' => array(
					array(
						'link' => 'https://www.notion.so/' . self::DATABASE . "?v=$view",
						'view' => 'board',
					),
					array(
						'link' => str_repeat( 'd', 32 ),
						'view' => '',
					),
				),
			)
		);

		$this->assertSame( array( self::DATABASE => 'board' ), $settings['embedded_database_views'] );
		$this->assertSame( array( self::DATABASE => $view ), $settings['embedded_database_view_ids'] );
		$this->assertSame( 'embedded_views_0_link', $this->rejected_field( array( 'embedded_views' => array( array( 'link' => 'x' ) ) ) ) );
	}

	public function test_links_of_databases_for_other_pages_are_reduced_to_what_matters(): void {
		$view = str_repeat( 'c', 32 );
		$this->assertSame(
			array( self::DATABASE . "?v=$view", self::DATABASE ),
			$this->submit(
				array(
					'placed_databases' => array(
						array( 'link' => 'https://www.notion.so/team/Prices-' . self::DATABASE . "?pvs=4&v=$view" ),
						array( 'link' => self::DATABASE ),
						array( 'link' => 'https://www.notion.so/' . self::DATABASE . '?pvs=4' ),
						array( 'link' => '' ),
					),
				)
			)['placed_databases']
		);
		$this->assertSame( 'placed_databases_0_link', $this->rejected_field( array( 'placed_databases' => array( array( 'link' => 'x' ) ) ) ) );
		$this->assertSame( self::DATABASE . "?v=$view", Settings::view_address( 'https://www.notion.so/' . self::DATABASE . "?pvs=4&amp;v=$view" ) );
		$this->assertSame( '', Settings::view_address( 'https://example.com/' ) );
	}

	public function test_a_cleared_property_name_switches_the_field_off(): void {
		$mapping = $this->submit(
			array(
				'field_mapping' => array(
					'title'   => 'My title',
					'tags'    => '',
					'unknown' => 'x',
				),
			)
		)['field_mapping'];

		$this->assertSame( array( 'My title', '', 'Status,状态' ), array( $mapping['title'], $mapping['tags'], $mapping['status'] ) );
		$this->assertArrayNotHasKey( 'unknown', $mapping );
	}

	public function test_incomplete_custom_fields_are_left_out(): void {
		$fields = $this->submit(
			array(
				'custom_field_mappings' => array(
					array(
						'notion_property' => 'Price',
						'wp_field'        => 'price',
						'field_type'      => 'number',
					),
					array(
						'notion_property' => 'Genre',
						'wp_field'        => 'genre',
						'field_type'      => 'unknown',
					),
					array(
						'notion_property' => 'Nowhere',
						'wp_field'        => '',
					),
					'not a row',
				),
			)
		)['custom_field_mappings'];

		$this->assertSame( array( 'price', 'genre' ), array_column( $fields, 'wp_field' ) );
		$this->assertSame( array( 'number', 'text' ), array_column( $fields, 'field_type' ) );
	}

	public function test_a_custom_cdn_needs_an_encrypted_address(): void {
		$this->assertSame(
			'custom_cdn_url',
			$this->rejected_field(
				array(
					'enable_cdn'     => '1',
					'cdn_provider'   => 'custom',
					'custom_cdn_url' => '',
				)
			)
		);
		$this->assertSame(
			'https://cdn.example/npm',
			$this->submit(
				array(
					'enable_cdn'     => '1',
					'cdn_provider'   => 'custom',
					'custom_cdn_url' => 'https://cdn.example/npm',
				)
			)['custom_cdn_url']
		);
	}
}
