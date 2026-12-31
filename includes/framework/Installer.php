<?php
declare(strict_types=1);

namespace Foldship\Framework;

use Foldship\Core\Logger;
use Foldship\Core\Settings;
use Foldship\Handlers\Webhook;
use Foldship\Services\Database_Config;
use Foldship\Services\Sync_Manager;
use Foldship\Utils\Database_Index_Manager;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Activation, upgrades from older versions, and removal. */
class Installer {

	public const LOG_CLEANUP_HOOK = 'foldship_log_cleanup';

	private const SCHEMA       = 2;
	public const SCHEMA_OPTION = 'foldship_schema';

	/** Settings of older versions that no longer exist or never had an effect. */
	private const OBSOLETE_OPTIONS = array(
		'database_sync_state',
		'last_sync_time',
		'database_source_migration_complete',
		'config_migrated',
		'performance_level',
		'enable_performance_mode',
		'api_page_size',
		'batch_size',
		'log_buffer_size',
		'api_cache_enabled',
		'api_cache_ttl_minutes',
		'allowed_image_types',
		'max_image_size',
		'enable_asset_compression',
		'compression_level',
		'enhanced_lazy_loading',
		'preload_threshold',
		'performance_monitoring',
		'performance_report_interval',
		'webhook_delete_action',
		'force_english_ui',
		'enable_math_support',
		'enable_mermaid_support',
		'max_log_size',
		'max_log_files',
		'field_template',
		'notion_database_id',
		'notion_databases',
	);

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
		self::maybe_upgrade();
		Settings::update( Settings::all() );
		self::ensure_schedules();
	}

	public static function deactivate(): void {
		foreach ( array( Sync_Manager::CRON_HOOK, Sync_Manager::CONTINUE_HOOK, Webhook::PROCESS_HOOK, self::LOG_CLEANUP_HOOK ) as $hook ) {
			wp_unschedule_hook( $hook );
		}
		Former_Name::unschedule();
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

	/** Adjust data written by older versions, once. */
	public static function maybe_upgrade(): void {
		Former_Name::take_over_data();
		$version = (int) get_option( self::SCHEMA_OPTION, 0 );
		if ( self::SCHEMA === $version ) {
			return;
		}
		// Of several simultaneous requests only the one that changes the option continues.
		if ( ! ( 0 === $version ? add_option( self::SCHEMA_OPTION, self::SCHEMA ) : update_option( self::SCHEMA_OPTION, self::SCHEMA ) ) ) {
			return;
		}
		$options = get_option( Settings::OPTION, array() );
		if ( ! is_array( $options ) || ! $options ) {
			return;
		}
		if ( $version < 1 ) {
			$options = self::upgrade_data( $options );
		}
		update_option( Settings::OPTION, array_diff_key( self::upgrade_databases( $options ), array_flip( self::OBSOLETE_OPTIONS ) ) );
	}

	/**
	 * Versions before 2.0.0-beta.4.
	 *
	 * @param array<string, mixed> $options
	 * @return array<string, mixed>
	 */
	private static function upgrade_data( array $options ): array {
		$options['deletion_action'] = $options['deletion_action'] ?? ( 'draft' === ( $options['webhook_delete_action'] ?? '' ) ? 'draft' : 'trash' );
		// These were off unless saved. The defaults of a new installation must not switch them on.
		$options['sync_schedule']                  = $options['sync_schedule'] ?? 'manual';
		$options['webhook_signature_verification'] = $options['webhook_signature_verification'] ?? 0;

		$options['concurrent_requests'] = max( 1, min( 10, (int) ( $options['concurrent_requests'] ?? 5 ) ) );
		if ( ! empty( $options['force_english_ui'] ) && 'auto' === ( $options['plugin_language'] ?? 'auto' ) ) {
			$options['plugin_language'] = 'en_US';
		}
		self::assign_database_to_old_posts( trim( (string) ( $options['notion_database_id'] ?? '' ) ) );
		foreach ( array( '_notion_content_hash', '_notion_last_sync', '_notion_last_sync_time', '_notion_properties' ) as $meta_key ) {
			delete_post_meta_by_key( $meta_key );
		}
		Database_Index_Manager::drop_obsolete_indexes();
		return $options;
	}

	/**
	 * Versions before 2.0.0-beta.5 had one main database and a list of others.
	 *
	 * @param array<string, mixed> $options
	 * @return array<string, mixed>
	 */
	private static function upgrade_databases( array $options ): array {
		if ( isset( $options['databases'] ) ) {
			return $options;
		}
		$databases = array();
		foreach ( array_merge( array( $options['notion_database_id'] ?? '' ), (array) ( $options['notion_databases'] ?? array() ) ) as $database ) {
			$database = is_array( $database ) ? $database : array( 'id' => (string) $database );
			$id       = Database_Config::normalize_hex_id( trim( (string) ( $database['id'] ?? '' ) ) );
			if ( '' !== $id ) {
				$databases[ $id ] = array_merge( $databases[ $id ] ?? array(), $database );
			}
		}
		$options['databases'] = array_values( $databases );
		// Fields that are new in this version must not change existing posts until somebody asks for it.
		$options['field_mapping'] = array_merge(
			array_fill_keys( array( 'slug', 'author', 'seo_title', 'seo_description', 'seo_keyword' ), '' ),
			(array) ( $options['field_mapping'] ?? array() )
		);
		return $options;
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
		Former_Name::take_over_data();
		$delete_content = (bool) Settings::get( 'delete_on_uninstall' );
		self::deactivate();
		Database_Index_Manager::drop_recommended_indexes();
		Database_Index_Manager::drop_obsolete_indexes();

		if ( $delete_content ) {
			self::delete_content( "p.post_type <> 'attachment' AND m.meta_key = '_notion_page_id'" );
			self::delete_content( "p.post_type = 'attachment' AND m.meta_key IN ('_notion_attachment_hash', '_notion_image_hash', '_notion_base_url', '_notion_file_url', '_notion_original_url')" );
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", $wpdb->esc_like( '_notion_' ) . '%' ) );
		}

		$names = array();
		foreach ( array_merge( array( 'foldship_' ), Former_Name::PREFIXES ) as $prefix ) {
			foreach ( array( '', '_transient_', '_transient_timeout_' ) as $kind ) {
				$names = array_merge( $names, $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( $kind . $prefix ) . '%' ) ) );
			}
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
