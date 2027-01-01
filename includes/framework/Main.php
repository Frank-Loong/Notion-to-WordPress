<?php
declare(strict_types=1);

namespace Foldship\Framework;

use Foldship\Admin\Post_Screens;
use Foldship\Admin\Settings_Page;
use Foldship\Admin\Site_Health;
use Foldship\Core\Logger;
use Foldship\Handlers\Cache_Purger;
use Foldship\Handlers\Ingest;
use Foldship\Handlers\Integrator;
use Foldship\Handlers\Notifier;
use Foldship\Handlers\Webhook;
use Foldship\Services\File_Store;
use Foldship\Services\Sync_Manager;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Connects the plugin to WordPress. */
class Main {

	public function run(): void {
		Logger::init();

		add_action( 'init', array( I18n::class, 'load' ) );
		add_action( 'change_locale', array( I18n::class, 'load' ), 10, 0 );
		add_action( 'init', array( Installer::class, 'ensure_schedules' ), 20 );
		add_filter( 'cron_schedules', array( $this, 'add_cron_schedules' ) );
		add_action( Sync_Manager::CRON_HOOK, static fn() => Sync_Manager::run_in_background() );
		add_action( Sync_Manager::CONTINUE_HOOK, static fn() => Sync_Manager::run_in_background( false ) );
		add_action( Webhook::PROCESS_HOOK, array( Webhook::class, 'process_events' ) );
		add_action( Installer::LOG_CLEANUP_HOOK, array( Logger::class, 'run_log_cleanup' ) );
		add_action( 'rest_api_init', array( new Webhook(), 'register_routes' ) );
		add_action( 'rest_api_init', array( Ingest::class, 'register_routes' ) );

		Cache_Purger::register();
		Notifier::register();
		File_Store::register();
		Integrator::init_featured_image_support();
		Frontend::register();
		Navigation::register();
		Placed_Databases::register();
		Abilities::register();
		Old_Addresses::register();
		Site_Health::register();
		// github:start
		Updater::register();
		// github:end
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			\WP_CLI::add_command( 'notion', Commands::class );
		}
		add_action( 'admin_bar_menu', array( Post_Screens::class, 'add_to_admin_bar' ), 81 );
		if ( is_admin() ) {
			( new Settings_Page() )->register();
			( new Post_Screens() )->register();
		}
	}

	/**
	 * @param array<string, array{interval: int, display: string}> $schedules
	 * @return array<string, array{interval: int, display: string}>
	 */
	public function add_cron_schedules( $schedules ): array {
		// WordPress may ask before translations can be loaded.
		$translate = static fn( string $text ): string => did_action( 'init' ) ? __( $text, 'foldship' ) : $text; // phpcs:ignore WordPress.WP.I18n.NonSingularStringLiteralText
		return array_merge(
			array(
				'weekly'   => array(
					'interval' => WEEK_IN_SECONDS,
					'display'  => $translate( 'Weekly' ),
				),
				'biweekly' => array(
					'interval' => 2 * WEEK_IN_SECONDS,
					'display'  => $translate( 'Every two weeks' ),
				),
				'monthly'  => array(
					'interval' => 30 * DAY_IN_SECONDS,
					'display'  => $translate( 'Monthly' ),
				),
			),
			(array) $schedules,
			array(
				'foldship_ten_minutes' => array(
					'interval' => 10 * MINUTE_IN_SECONDS,
					'display'  => $translate( 'Every 10 minutes' ),
				),
			)
		);
	}
}
