<?php
declare(strict_types=1);

namespace NTWP\Admin;

use NTWP\Core\Settings;
use NTWP\Handlers\Field_Writer;
use NTWP\Services\Database_Config;
use NTWP\Services\Sync_Manager;
use NTWP\Utils\Database_Index_Manager;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Reports problems under Tools → Site Health, and what the plugin does with data in the privacy guide. */
final class Site_Health {

	public static function register(): void {
		add_filter( 'site_status_tests', array( self::class, 'add_test' ) );
		add_filter( 'debug_information', array( self::class, 'add_debug_information' ) );
		add_action( 'admin_init', array( self::class, 'add_privacy_text' ) );
	}

	/**
	 * @param array<string, array<string, array<string, mixed>>> $tests
	 * @return array<string, array<string, array<string, mixed>>>
	 */
	public static function add_test( $tests ): array {
		if ( Settings::is_configured() ) {
			$tests['direct']['notion_to_wordpress'] = array(
				'label' => 'Foldship',
				'test'  => array( self::class, 'test' ),
			);
		}
		return $tests;
	}

	/** @return array<string, mixed> */
	public static function test(): array {
		$job      = Sync_Manager::status();
		$next_run = (int) wp_next_scheduled( Sync_Manager::CRON_HOOK );
		$label    = __( 'Notion content is syncing', 'notion-to-wordpress' );
		$text     = __( 'The last sync had no problems.', 'notion-to-wordpress' );
		$status   = 'good';
		if ( $next_run > 0 && $next_run < time() - HOUR_IN_SECONDS ) {
			$label  = __( 'The scheduled Notion sync is late', 'notion-to-wordpress' );
			$text   = __( 'WordPress runs scheduled tasks when someone visits the site. If there are few visits, or DISABLE_WP_CRON is set, let the server request wp-cron.php regularly.', 'notion-to-wordpress' );
			$status = 'recommended';
		} elseif ( $job['stats']['aborted'] + $job['stats']['failed'] > 0 ) {
			$label  = __( 'Some Notion content could not be synced', 'notion-to-wordpress' );
			$text   = implode( ' ', array_unique( array_column( array_slice( $job['stats']['errors'], 0, 5 ), 'message' ) ) );
			$status = 'recommended';
		}
		return array(
			'label'       => $label,
			'status'      => $status,
			'badge'       => array(
				'label' => 'Notion',
				'color' => 'blue',
			),
			'description' => '<p>' . esc_html( $text ) . '</p>',
			'actions'     => '<p><a href="' . esc_url( Settings_Page::url() ) . '">' . esc_html__( 'Open Foldship', 'notion-to-wordpress' ) . '</a></p>',
			'test'        => 'notion_to_wordpress',
		);
	}

	/**
	 * @param array<string, array<string, mixed>> $sections
	 * @return array<string, array<string, mixed>>
	 */
	public static function add_debug_information( $sections ): array {
		$settings = Settings::all();
		$values   = array(
			'version'     => array( __( 'Version', 'notion-to-wordpress' ), NOTION_TO_WORDPRESS_VERSION ),
			'databases'   => array( __( 'Notion databases', 'notion-to-wordpress' ), (string) count( Database_Config::all() ) ),
			'schedule'    => array( __( 'Frequency', 'notion-to-wordpress' ), (string) $settings['sync_schedule'] ),
			'last_sync'   => array( __( 'Last sync', 'notion-to-wordpress' ), Sync_Manager::last_success() > 0 ? gmdate( 'c', Sync_Manager::last_success() ) : '-' ),
			'webhook'     => array( 'Webhook', $settings['webhook_enabled'] ? 'on' : 'off' ),
			'format'      => array( __( 'Save as', 'notion-to-wordpress' ), (string) $settings['output_format'] ),
			'concurrency' => array( __( 'Simultaneous requests', 'notion-to-wordpress' ), (string) $settings['concurrent_requests'] ),
			'index'       => array( __( 'Database index', 'notion-to-wordpress' ), Database_Index_Manager::has_recommended_indexes() ? 'yes' : 'no' ),
			'seo'         => array( 'SEO', Field_Writer::seo_plugin()['name'] ?? '-' ),
		);

		$sections['notion-to-wordpress'] = array(
			'label'  => 'Foldship',
			'fields' => array_map(
				static fn( array $value ): array => array(
					'label' => $value[0],
					'value' => $value[1],
				),
				$values
			),
		);
		return $sections;
	}

	public static function add_privacy_text(): void {
		wp_add_privacy_policy_content(
			'Foldship',
			'<p>' . esc_html__( 'This plugin publishes the site owner’s Notion content on this site. It collects no visitor data and sets no cookies. Images and attachments uploaded to Notion are stored on this site. Images from other websites, embedded content such as videos, and maps from OpenStreetMap come from the respective websites, and their privacy policies apply. If formulas and diagrams are set to load from a CDN, visitors’ browsers connect to that CDN.', 'notion-to-wordpress' ) . '</p>'
		);
	}
}
