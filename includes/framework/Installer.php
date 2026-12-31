<?php
declare(strict_types=1);

namespace NTWP\Framework;

use NTWP\Core\Logger;
use NTWP\Core\Security;
use NTWP\Handlers\Webhook;
use NTWP\Services\Database_Config;
use NTWP\Services\Sync_Manager;
use NTWP\Utils\Config_Simplifier;
use NTWP\Utils\Database_Index_Manager;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Activation, upgrades from older versions, and removal. */
class Installer {

	public const LOG_CLEANUP_HOOK = 'notion_to_wordpress_log_cleanup';

	private const SCHEMA        = 1;
	private const SCHEMA_OPTION = 'ntwp_schema';

	/** Settings of older versions that no longer exist or never had an effect. */
	private const OBSOLETE_OPTIONS = array(
		'database_sync_state', 'last_sync_time', 'database_source_migration_complete', 'config_migrated',
		'performance_level', 'enable_performance_mode', 'api_page_size', 'batch_size', 'log_buffer_size',
		'api_cache_enabled', 'api_cache_ttl_minutes', 'allowed_image_types', 'max_image_size',
		'enable_asset_compression', 'compression_level', 'enhanced_lazy_loading', 'preload_threshold',
		'performance_monitoring', 'performance_report_interval', 'webhook_delete_action', 'force_english_ui',
		'enable_math_support', 'enable_mermaid_support',
	);

	/** @return array<string, mixed> */
	public static function default_options(): array {
		return array(
			'notion_api_key'                 => '',
			'notion_database_id'             => '',
			'notion_databases'               => array(),
			'sync_schedule'                  => 'ntwp_ten_minutes',
			'cron_incremental_sync'          => 1,
			'cron_check_deletions'           => 1,
			'deletion_action'                => 'trash',
			'webhook_enabled'                => 0,
			'webhook_incremental_sync'       => 1,
			'webhook_check_deletions'        => 1,
			'webhook_signature_verification' => 1,
			'webhook_ip_whitelist'           => '',
			'field_template'                 => 'mixed',
			'field_mapping'                  => Config_Simplifier::get_field_mapping_template( 'mixed' ),
			'custom_field_mappings'          => array(),
			'output_format'                  => 'classic',
			'embedded_database_view'         => 'auto',
			'iframe_whitelist'               => implode( ',', Security::DEFAULT_IFRAME_WHITELIST ),
			'concurrent_requests'            => 5,
			'debug_level'                    => Logger::DEBUG_LEVEL_ERROR,
			'log_retention_days'             => 30,
			'plugin_language'                => 'auto',
			'delete_on_uninstall'            => 0,
		);
	}

	public static function activate(): void {
		self::maybe_upgrade();
		Database_Config::update_options( array_merge( self::default_options(), (array) get_option( 'notion_to_wordpress_options', array() ) ) );
		self::ensure_schedules();
	}

	public static function deactivate(): void {
		foreach ( array( Sync_Manager::CRON_HOOK, Sync_Manager::CONTINUE_HOOK, Webhook::PROCESS_HOOK, self::LOG_CLEANUP_HOOK, 'notion_to_wordpress_cron_update' ) as $hook ) {
			wp_unschedule_hook( $hook );
		}
	}

	/** Make WP-Cron match the settings. Cheap enough to repair a lost event on any request. */
	public static function ensure_schedules(): void {
		$options  = (array) get_option( 'notion_to_wordpress_options', array() );
		$wanted   = array(
			Sync_Manager::CRON_HOOK => (string) ( $options['sync_schedule'] ?? 'manual' ),
			self::LOG_CLEANUP_HOOK  => (int) ( $options['log_retention_days'] ?? 0 ) > 0 ? 'daily' : 'manual',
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

	/** Adjust data written by older versions, once. */
	public static function maybe_upgrade(): void {
		if ( self::SCHEMA === (int) get_option( self::SCHEMA_OPTION, 0 ) ) {
			return;
		}
		// Of several simultaneous requests only the one that adds the option continues.
		if ( ! add_option( self::SCHEMA_OPTION, self::SCHEMA ) ) {
			return;
		}

		$options = get_option( 'notion_to_wordpress_options', array() );
		if ( ! is_array( $options ) || ! $options ) {
			return;
		}
		$options['deletion_action']     = $options['deletion_action'] ?? ( 'draft' === ( $options['webhook_delete_action'] ?? '' ) ? 'draft' : 'trash' );
		$options['concurrent_requests'] = max( 1, min( 10, (int) ( $options['concurrent_requests'] ?? 5 ) ) );
		if ( ! empty( $options['force_english_ui'] ) && 'auto' === ( $options['plugin_language'] ?? 'auto' ) ) {
			$options['plugin_language'] = 'en_US';
		}
		self::assign_database_to_old_posts( trim( (string) ( $options['notion_database_id'] ?? '' ) ) );
		update_option( 'notion_to_wordpress_options', array_diff_key( $options, array_flip( self::OBSOLETE_OPTIONS ) ) );

		foreach ( array( '_notion_content_hash', '_notion_last_sync', '_notion_last_sync_time', '_notion_properties' ) as $meta_key ) {
			delete_post_meta_by_key( $meta_key );
		}
		Database_Index_Manager::drop_obsolete_indexes();
	}

	/** Posts imported before several databases were supported belong to the main database. */
	private static function assign_database_to_old_posts( string $database_id ): void {
		global $wpdb;
		if ( '' === $database_id ) {
			return;
		}
		$wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$wpdb->postmeta} (post_id, meta_key, meta_value)
				SELECT DISTINCT page.post_id, %s, %s
				FROM {$wpdb->postmeta} page
				LEFT JOIN {$wpdb->postmeta} source ON source.post_id = page.post_id AND source.meta_key = %s
				WHERE page.meta_key = '_notion_page_id' AND source.meta_id IS NULL",
				Database_Config::META_DATABASE_ID,
				$database_id,
				Database_Config::META_DATABASE_ID
			)
		);
	}

	/**
	 * Remove everything the plugin stored. Imported posts and files are only removed when the
	 * setting asks for it; otherwise they keep their Notion IDs, so a new installation finds them.
	 */
	public static function uninstall(): void {
		global $wpdb;
		$options = (array) get_option( 'notion_to_wordpress_options', array() );
		self::deactivate();
		Database_Index_Manager::drop_recommended_indexes();
		Database_Index_Manager::drop_obsolete_indexes();

		if ( ! empty( $options['delete_on_uninstall'] ) ) {
			self::delete_content( "p.post_type <> 'attachment' AND m.meta_key = '_notion_page_id'" );
			self::delete_content( "p.post_type = 'attachment' AND m.meta_key IN ('_notion_attachment_hash', '_notion_image_hash', '_notion_base_url', '_notion_file_url', '_notion_original_url')" );
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", $wpdb->esc_like( '_notion_' ) . '%' ) );
		}

		$names = array();
		foreach ( array( 'notion_to_wordpress_', 'ntwp_', '_transient_ntwp_', '_transient_timeout_ntwp_', '_transient_notion_to_wordpress_', '_transient_timeout_notion_to_wordpress_' ) as $prefix ) {
			$names = array_merge( $names, $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( $prefix ) . '%' ) ) );
		}
		array_map( 'delete_option', $names );
		Logger::delete_log_directory();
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
