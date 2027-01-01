<?php
declare(strict_types=1);

namespace Foldship\Admin;

use Foldship\Core\Settings;
use Foldship\Handlers\Field_Writer;
use Foldship\Services\Database_Config;
use Foldship\Services\Sync_Manager;
use Foldship\Utils\Database_Index_Manager;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Reports problems under Tools → Site Health and by email, and what the plugin does with data in the privacy guide. */
final class Site_Health {

	/** Time of the last successful sync when the owner was told about a failure. */
	private const MAIL_OPTION = 'foldship_failure_mailed';

	public static function register(): void {
		add_filter( 'site_status_tests', array( self::class, 'add_test' ) );
		add_filter( 'debug_information', array( self::class, 'add_debug_information' ) );
		add_action( 'admin_init', array( self::class, 'add_privacy_text' ) );
		add_action( 'foldship_sync_finished', array( self::class, 'mail_failure' ), 10, 3 );
	}

	/**
	 * Nobody looks at a site that has always updated itself. So tell its owner, once,
	 * when Notion could not be read for a day.
	 *
	 * @param array<string, mixed> $stats
	 */
	public static function mail_failure( array $stats, string $status, string $trigger ): void {
		$last_success = Sync_Manager::last_success();
		if ( 'cron' !== $trigger || 0 === $stats['aborted'] || 0 === $last_success || $last_success > time() - DAY_IN_SECONDS
			|| ! Settings::get( 'failure_mail' ) || (int) get_option( self::MAIL_OPTION, 0 ) === $last_success ) {
			return;
		}
		update_option( self::MAIL_OPTION, $last_success, false );
		$site = wp_specialchars_decode( (string) get_option( 'blogname' ), ENT_QUOTES );
		wp_mail(
			(string) get_option( 'admin_email' ),
			/* translators: %s: name of the site. */
			sprintf( __( '[%s] Notion content is no longer updated', 'foldship' ), $site ),
			implode(
				"\n\n",
				array(
					/* translators: 1: name of the site, 2: date and time. */
					sprintf( __( 'Foldship has not been able to update %1$s from Notion since %2$s. The published posts stay as they are.', 'foldship' ), $site, wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $last_success ) ),
					implode( "\n", array_unique( array_map( static fn( array $error ): string => $error['page'] . ': ' . $error['message'], $stats['errors'] ) ) ),
					Settings_Page::url(),
					__( 'You will not get another message about this until syncing works again. You can turn these messages off under Sync.', 'foldship' ),
				)
			)
		);
	}

	/**
	 * @param array<string, array<string, array<string, mixed>>> $tests
	 * @return array<string, array<string, array<string, mixed>>>
	 */
	public static function add_test( $tests ): array {
		if ( Settings::is_configured() ) {
			$tests['direct']['foldship'] = array(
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
		$label    = __( 'Notion content is syncing', 'foldship' );
		$text     = __( 'The last sync had no problems.', 'foldship' );
		$status   = 'good';
		if ( $next_run > 0 && $next_run < time() - HOUR_IN_SECONDS ) {
			$label  = __( 'The scheduled Notion sync is late', 'foldship' );
			$text   = __( 'WordPress runs scheduled tasks when someone visits the site. If there are few visits, or DISABLE_WP_CRON is set, let the server request wp-cron.php regularly.', 'foldship' );
			$status = 'recommended';
		} elseif ( $job['stats']['aborted'] + $job['stats']['failed'] > 0 ) {
			$label  = __( 'Some Notion content could not be synced', 'foldship' );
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
			'actions'     => '<p><a href="' . esc_url( Settings_Page::url() ) . '">' . esc_html__( 'Open Foldship', 'foldship' ) . '</a></p>',
			'test'        => 'foldship',
		);
	}

	/**
	 * @param array<string, array<string, mixed>> $sections
	 * @return array<string, array<string, mixed>>
	 */
	public static function add_debug_information( $sections ): array {
		$settings = Settings::all();
		$values   = array(
			'version'     => array( __( 'Version', 'foldship' ), FOLDSHIP_VERSION ),
			'databases'   => array( __( 'Notion databases', 'foldship' ), (string) count( Database_Config::all() ) ),
			'schedule'    => array( __( 'Frequency', 'foldship' ), (string) $settings['sync_schedule'] ),
			'last_sync'   => array( __( 'Last sync', 'foldship' ), Sync_Manager::last_success() > 0 ? gmdate( 'c', Sync_Manager::last_success() ) : '-' ),
			'webhook'     => array( 'Webhook', $settings['webhook_enabled'] ? 'on' : 'off' ),
			'format'      => array( __( 'Save as', 'foldship' ), (string) $settings['output_format'] ),
			'concurrency' => array( __( 'Simultaneous requests', 'foldship' ), (string) $settings['concurrent_requests'] ),
			'index'       => array( __( 'Database index', 'foldship' ), Database_Index_Manager::has_recommended_indexes() ? 'yes' : 'no' ),
			'seo'         => array( 'SEO', Field_Writer::seo_plugin()['name'] ?? '-' ),
		);

		$sections['foldship'] = array(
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
			'<p>' . esc_html__( 'This plugin publishes the site owner’s Notion content on this site. It collects no visitor data and sets no cookies. Images and attachments uploaded to Notion are stored on this site. Images from other websites, embedded content such as videos, and maps from OpenStreetMap come from the respective websites, and their privacy policies apply. If formulas and diagrams are set to load from a CDN, visitors’ browsers connect to that CDN.', 'foldship' ) . '</p>'
		);
	}
}
