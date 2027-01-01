<?php
declare(strict_types=1);

namespace Foldship\Framework;

use Foldship\Core\Logger;
use Foldship\Core\Settings;
use Foldship\Handlers\Webhook;
use Foldship\Services\Cover_Font;
use Foldship\Services\Sync_Manager;
use Foldship\Utils\Database_Index;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Activation, schedules and removal. */
class Installer {

	public const LOG_CLEANUP_HOOK = 'foldship_log_cleanup';

	/** Run $callback on this site, or on all sites of the network. */
	public static function run_for_sites( callable $callback, bool $network_wide ): void {
		if ( ! $network_wide || ! is_multisite() ) {
			$callback();
			return;
		}
		foreach ( get_sites(
			array(
				'number' => 0,
				'fields' => 'ids',
			)
		) as $site_id ) {
			switch_to_blog( (int) $site_id );
			$callback();
			restore_current_blog();
		}
	}

	public static function activate(): void {
		Settings::update( Settings::all() );
		self::ensure_schedules();
	}

	public static function deactivate(): void {
		foreach ( array( Sync_Manager::CRON_HOOK, Sync_Manager::CONTINUE_HOOK, Webhook::PROCESS_HOOK, Placed_Databases::REFRESH_HOOK, self::LOG_CLEANUP_HOOK ) as $hook ) {
			wp_unschedule_hook( $hook );
		}
	}

	/** Make WP-Cron match the settings. Cheap enough to repair a lost event on any request. */
	public static function ensure_schedules(): void {
		$wanted   = array(
			Sync_Manager::CRON_HOOK => (string) Settings::get( 'sync_schedule' ),
			self::LOG_CLEANUP_HOOK  => (int) Settings::get( 'log_retention_days' ) > 0 ? 'daily' : 'manual',
		);
		$existing = wp_get_schedules();
		foreach ( $wanted as $hook => $schedule ) {
			$schedule = isset( $existing[ $schedule ] ) ? $schedule : '';
			if ( (string) wp_get_schedule( $hook ) === $schedule ) {
				continue;
			}
			wp_clear_scheduled_hook( $hook );
			if ( '' !== $schedule ) {
				wp_schedule_event( time(), $schedule, $hook );
			}
		}
	}

	/**
	 * Remove everything the plugin stored. Imported posts and files are only removed when the
	 * setting asks for it; otherwise they keep their Notion IDs, so a new installation finds them.
	 */
	public static function uninstall(): void {
		global $wpdb;
		$delete_content = (bool) Settings::get( 'delete_on_uninstall' );
		self::deactivate();
		Database_Index::drop();

		if ( $delete_content ) {
			self::delete_content( "p.post_type <> 'attachment' AND m.meta_key = '_notion_page_id'" );
			self::delete_content( "p.post_type = 'attachment' AND m.meta_key IN ('_notion_attachment_hash', '_notion_image_hash')" );
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", $wpdb->esc_like( '_notion_' ) . '%' ) );
		}

		$names = array();
		foreach ( array( 'foldship_', '_transient_foldship_', '_transient_timeout_foldship_' ) as $prefix ) {
			$names = array_merge( $names, $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( $prefix ) . '%' ) ) );
		}
		array_map( 'delete_option', $names );
		Logger::delete_log_directory();
		Cover_Font::delete_all();
	}

	/** $condition is one of the constant strings above. */
	private static function delete_content( string $condition ): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Constant conditions only.
		$ids = $wpdb->get_col( "SELECT DISTINCT p.ID FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID WHERE {$condition}" );
		foreach ( $ids as $id ) {
			wp_delete_post( (int) $id, true );
		}
	}
}
