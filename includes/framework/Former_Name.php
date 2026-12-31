<?php
declare(strict_types=1);

namespace Foldship\Framework;

use Foldship\Core\Logger;
use Foldship\Core\Settings;
use Foldship\Handlers\Webhook;
use Foldship\Services\Sync_Manager;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Everything for sites that knew the plugin as Notion-to-WordPress, before version 2.2. */
final class Former_Name {

	/** Addresses in the webhook subscriptions of Notion cannot be changed there. */
	public const REST_NAMESPACE = 'notion-to-wordpress/v1';

	/** Options and transients began with these. */
	public const PREFIXES = array( 'notion_to_wordpress_', 'ntwp_' );

	/** Hooks for other developers, with the number of their arguments. */
	private const FILTERS = array(
		'content'                     => 3,
		'metadata'                    => 3,
		'load_math_assets'            => 1,
		'highlight_code'              => 1,
		'map_tiles'                   => 1,
		'use_external_featured_image' => 1,
	);
	private const ACTIONS = array(
		'page_imported' => 4,
		'page_removed'  => 2,
		'sync_finished' => 3,
	);

	public static function register(): void {
		foreach ( self::FILTERS as $name => $arguments ) {
			add_filter( "foldship_$name", static fn( ...$values ) => apply_filters_deprecated( "notion_to_wordpress_$name", $values, '2.2.0', "foldship_$name" ), 5, $arguments );
		}
		foreach ( self::ACTIONS as $name => $arguments ) {
			add_action( "foldship_$name", static fn( ...$values ) => do_action_deprecated( "notion_to_wordpress_$name", $values, '2.2.0', "foldship_$name" ), 5, $arguments );
		}
		add_action( 'admin_page_access_denied', array( self::class, 'redirect_settings_page' ) );
	}

	/** Bookmarks, and a settings page that was open during the update. */
	public static function redirect_settings_page(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only decides which page to show.
		if ( 'notion-to-wordpress' === ( $_GET['page'] ?? '' ) && wp_safe_redirect( admin_url( 'admin.php?page=foldship' ) ) ) {
			exit;
		}
	}

	/** Rename the stored data, once. */
	public static function take_over_data(): void {
		global $wpdb;
		if ( false !== get_option( Installer::SCHEMA_OPTION ) ) {
			return;
		}
		$names = array();
		foreach ( self::PREFIXES as $prefix ) {
			foreach ( $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( $prefix ) . '%' ) ) as $name ) {
				$names[ $name ] = 'foldship_' . substr( $name, strlen( $prefix ) );
			}
		}
		if ( ! $names ) {
			return;
		}
		// The mark that everything is done comes last, so simultaneous requests do not start with half of the data.
		uasort( $names, static fn( string $a, string $b ): int => ( Installer::SCHEMA_OPTION === $a ) <=> ( Installer::SCHEMA_OPTION === $b ) );
		foreach ( $names as $old => $new ) {
			$wpdb->query( $wpdb->prepare( "UPDATE IGNORE {$wpdb->options} SET option_name = %s WHERE option_name = %s", $new, $old ) );
			wp_cache_delete( $old, 'options' );
			wp_cache_delete( $new, 'options' );
		}
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( 'notoptions', 'options' );

		$settings = get_option( Settings::OPTION );
		if ( is_array( $settings ) && 'ntwp_ten_minutes' === ( $settings['sync_schedule'] ?? '' ) ) {
			$settings['sync_schedule'] = 'foldship_ten_minutes';
			update_option( Settings::OPTION, $settings );
		}
		foreach ( array(
			'ntwp_continue_sync'          => Sync_Manager::CONTINUE_HOOK,
			'ntwp_process_webhook_events' => Webhook::PROCESS_HOOK,
		) as $old => $new ) {
			$time = wp_next_scheduled( $old );
			if ( false !== $time && ! wp_next_scheduled( $new ) ) {
				wp_schedule_single_event( $time, $new );
			}
		}
		self::unschedule();
		Logger::move_folder( wp_upload_dir()['basedir'] . '/notion-to-wordpress-logs' );
	}

	public static function unschedule(): void {
		array_map( 'wp_unschedule_hook', array( 'ntwp_continue_sync', 'ntwp_process_webhook_events', 'notion_to_wordpress_log_cleanup', 'notion_to_wordpress_cron_update' ) );
	}
}
