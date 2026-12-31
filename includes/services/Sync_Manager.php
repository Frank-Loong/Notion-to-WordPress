<?php
declare(strict_types=1);

namespace NTWP\Services;

use NTWP\Core\Logger;
use NTWP\Handlers\Import_Coordinator;
use NTWP\Utils\Sync_Lock;
use Throwable;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Runs a sync of all configured databases as one job.
 *
 * The job is stored after every page and advanced in steps, each within the time
 * one web request may take. A step that is cut off loses at most the page it was
 * working on; whoever comes next (browser, WP-Cron, webhook) continues from there.
 */
class Sync_Manager {

	public const CRON_HOOK     = 'notion_cron_import';
	public const CONTINUE_HOOK = 'ntwp_continue_sync';

	private const JOB_OPTION     = 'ntwp_sync_job';
	private const REQUEST_OPTION = 'ntwp_sync_request';
	private const CANCEL_OPTION  = 'ntwp_sync_cancel';

	private const BACKGROUND_SECONDS = 240;
	public const INTERACTIVE_SECONDS = 15;

	/**
	 * Ask for a sync. A running one is joined, or replaced when it does less than requested.
	 *
	 * @return true|WP_Error
	 */
	public static function start( string $trigger, bool $incremental, bool $check_deletions ) {
		$options = get_option( 'notion_to_wordpress_options', array() );
		if ( empty( $options['notion_api_key'] ) || ! Database_Config::get_configured_databases( $options ) ) {
			return new WP_Error( 'not_configured', __( '请先配置 API 密钥和数据库 ID', 'notion-to-wordpress' ) );
		}
		delete_option( self::CANCEL_OPTION );
		update_option( self::REQUEST_OPTION, compact( 'trigger', 'incremental', 'check_deletions' ), false );
		return true;
	}

	/** Work on the current job for about $seconds. Returns false when another process is doing so. */
	public static function step( int $seconds ): bool {
		$lock = new Sync_Lock();
		if ( ! $lock->acquire() ) {
			return false;
		}
		self::allow_long_run();
		try {
			$job = self::take_request( self::fresh_option( self::JOB_OPTION ) );
			if ( self::is_running( $job ) ) {
				self::advance( $job, $lock, microtime( true ) + $seconds );
			}
		} finally {
			$lock->release();
		}
		return true;
	}

	/** Scheduled sync, and the continuation of any unfinished one. */
	public static function run_in_background( bool $start = true ): void {
		$options = get_option( 'notion_to_wordpress_options', array() );
		if ( $start && ! self::is_running( self::fresh_option( self::JOB_OPTION ) ) ) {
			$started = self::start( 'cron', (bool) ( $options['cron_incremental_sync'] ?? true ), (bool) ( $options['cron_check_deletions'] ?? true ) );
			if ( is_wp_error( $started ) ) {
				Logger::warning_log( '定时同步未执行: ' . $started->get_error_message(), 'Sync' );
				return;
			}
		}
		self::step( self::BACKGROUND_SECONDS );
		if ( self::is_running( self::fresh_option( self::JOB_OPTION ) ) ) {
			self::schedule_continuation( 10 );
		}
	}

	/** Make WP-Cron finish the job if nobody else does. */
	public static function schedule_continuation( int $delay ): void {
		if ( ! wp_next_scheduled( self::CONTINUE_HOOK ) ) {
			wp_schedule_single_event( time() + $delay, self::CONTINUE_HOOK );
		}
	}

	public static function cancel(): void {
		$lock = new Sync_Lock();
		delete_option( self::REQUEST_OPTION );
		if ( ! $lock->acquire() ) {
			// The working process sees this after the current page.
			update_option( self::CANCEL_OPTION, 1, false );
			return;
		}
		$job = self::fresh_option( self::JOB_OPTION );
		if ( self::is_running( $job ) ) {
			self::finish( $job, 'cancelled' );
		}
		$lock->release();
	}

	/**
	 * Import single pages of a database right away.
	 *
	 * @param array<string, int> $pages Parent post ID by Notion ID.
	 * @return bool False when another sync is running.
	 * @throws API_Exception When Notion is unavailable.
	 */
	public static function sync_pages( API $api, string $database_id, array $pages ): bool {
		return self::run_now( $api, $database_id, Import_Coordinator::new_page_run( $pages ) );
	}

	/**
	 * Sync one database right away, outside the job. Returns false when another sync is running.
	 *
	 * @throws API_Exception When Notion is unavailable.
	 */
	public static function sync_database( API $api, string $database_id, bool $incremental, bool $check_deletions ): bool {
		return self::run_now( $api, $database_id, Import_Coordinator::new_run( $check_deletions, $incremental ) );
	}

	/** @param array<string, mixed> $run */
	private static function run_now( API $api, string $database_id, array $run ): bool {
		$lock = new Sync_Lock();
		if ( ! $lock->acquire() ) {
			return false;
		}
		self::allow_long_run();
		try {
			self::coordinator( $api, $database_id )->advance( $run, static fn(): bool => $lock->refresh() );
			self::log_result( 'webhook', $database_id, $run['stats'] );
		} finally {
			$lock->release();
		}
		return true;
	}

	/** @return array<string, mixed> State of the current or last job, for display. */
	public static function status(): array {
		$job   = self::fresh_option( self::JOB_OPTION );
		$run   = $job['run'] ?? array();
		$stats = self::add_stats( $job['stats'] ?? array(), $run['stats'] ?? array() );
		$ready = false !== get_option( self::REQUEST_OPTION );
		return array(
			'status'    => $ready ? 'running' : ( $job['status'] ?? 'idle' ),
			'trigger'   => $job['trigger'] ?? '',
			'phase'     => $run['phase'] ?? 'list',
			'database'  => min( ( $job['index'] ?? 0 ) + 1, count( $job['databases'] ?? array() ) ),
			'databases' => count( $job['databases'] ?? array() ),
			'found'     => count( $run['seen'] ?? array() ),
			'processed' => $run['done'] ?? 0,
			'total'     => ( $run['done'] ?? 0 ) + count( $run['queue'] ?? array() ),
			'stats'     => $stats,
			'finished'  => $job['finished'] ?? 0,
		);
	}

	// ==================== Job ====================

	/**
	 * @param array<string, mixed> $job
	 * @return array<string, mixed>
	 */
	private static function take_request( array $job ): array {
		$request = self::fresh_option( self::REQUEST_OPTION );
		delete_option( self::REQUEST_OPTION );
		if ( ! $request ) {
			return $job;
		}
		if ( self::is_running( $job ) && ( $request['incremental'] || ! $job['incremental'] ) && ( $job['check_deletions'] || ! $request['check_deletions'] ) ) {
			return $job;
		}
		$options = get_option( 'notion_to_wordpress_options', array() );
		return array(
			'status'          => 'running',
			'trigger'         => $request['trigger'],
			'incremental'     => $request['incremental'],
			'check_deletions' => $request['check_deletions'],
			'databases'       => array_column( Database_Config::get_configured_databases( $options ), 'id' ),
			'index'           => 0,
			'run'             => array(),
			'stats'           => array(),
			'started'         => time(),
		);
	}

	/** @param array<string, mixed> $job */
	private static function advance( array $job, Sync_Lock $lock, float $deadline ): void {
		$options = get_option( 'notion_to_wordpress_options', array() );
		$api     = new API( (string) ( $options['notion_api_key'] ?? '' ) );
		while ( isset( $job['databases'][ $job['index'] ] ) ) {
			$database_id = $job['databases'][ $job['index'] ];
			if ( ! $job['run'] ) {
				$job['run']          = Import_Coordinator::new_run( $job['check_deletions'], $job['incremental'] );
				$job['run']['fresh'] = 'manual' === $job['trigger'];
			}
			$owned      = true;
			$cancelled  = false;
			$saved_at   = 0.0;
			// After a crash every step is stored, which identifies the page that causes it.
			$interval   = '' !== $job['run']['current'] ? 0.0 : 1.0;
			$checkpoint = static function ( array $run ) use ( &$job, &$owned, &$cancelled, &$saved_at, $interval, $lock, $deadline ): bool {
				$now = microtime( true );
				if ( $now >= $deadline ) {
					return false;
				}
				if ( $now - $saved_at < $interval ) {
					return true;
				}
				$owned     = $lock->refresh();
				$cancelled = (bool) self::fresh_option( self::CANCEL_OPTION );
				if ( ! $owned || $cancelled ) {
					return false;
				}
				$job['run'] = $run;
				self::save( $job );
				$saved_at = $now;
				return true;
			};
			$run        = $job['run'];
			try {
				$finished = self::coordinator( $api, $database_id )->advance( $run, $checkpoint );
			} catch ( Throwable $error ) {
				Logger::error_log( sprintf( '数据库 %s 同步失败: %s', $database_id, $error->getMessage() ), 'Sync' );
				$run['stats']['errors'][] = array( 'page' => self::database_label( $database_id, $options ), 'message' => $error->getMessage() );
				$run['stats']['aborted']  = 1;
				$finished                 = true;
			}
			if ( ! $owned ) {
				return;
			}
			$job['run'] = $run;
			if ( $cancelled ) {
				self::finish( $job, 'cancelled' );
				return;
			}
			if ( ! $finished ) {
				self::save( $job );
				return;
			}
			self::log_result( $job['trigger'], $database_id, $run['stats'] );
			$job['stats'] = self::add_stats( $job['stats'], $run['stats'] );
			$job['run']   = array();
			++$job['index'];
			self::save( $job );
		}
		self::finish( $job, 'completed' );
	}

	/** @param array<string, mixed> $job */
	private static function finish( array $job, string $status ): void {
		$job['stats']    = self::add_stats( $job['stats'], $job['run']['stats'] ?? array() );
		$job['run']      = array();
		$job['status']   = $status;
		$job['finished'] = time();
		self::save( $job );
		delete_option( self::CANCEL_OPTION );
		wp_clear_scheduled_hook( self::CONTINUE_HOOK );
		if ( 'completed' === $status && 0 === $job['stats']['aborted'] ) {
			update_option( 'notion_to_wordpress_last_sync', current_time( 'mysql' ), false );
		}
	}

	/** @param array<string, mixed> $job */
	private static function save( array $job ): void {
		update_option( self::JOB_OPTION, $job, false );
	}

	/** @param array<string, mixed> $job */
	private static function is_running( array $job ): bool {
		return 'running' === ( $job['status'] ?? '' );
	}

	/**
	 * @param array<string, mixed> $a
	 * @param array<string, mixed> $b
	 * @return array<string, mixed>
	 */
	private static function add_stats( array $a, array $b ): array {
		$sum = array();
		foreach ( array( 'imported', 'updated', 'deleted', 'failed', 'aborted' ) as $key ) {
			$sum[ $key ] = ( $a[ $key ] ?? 0 ) + ( $b[ $key ] ?? 0 );
		}
		$sum['errors'] = array_slice( array_merge( $a['errors'] ?? array(), $b['errors'] ?? array() ), 0, 50 );
		return $sum;
	}

	// ==================== Helpers ====================

	private static function coordinator( API $api, string $database_id ): Import_Coordinator {
		$options  = get_option( 'notion_to_wordpress_options', array() );
		$database = Database_Config::find_configured_database( $database_id, $options );
		return new Import_Coordinator( $api, $database_id, $database['field_mapping'] ?? array() );
	}

	/** @param array<string, mixed> $options */
	private static function database_label( string $database_id, array $options ): string {
		$name = Database_Config::find_configured_database( $database_id, $options )['name'] ?? '';
		return '' !== $name ? $name : $database_id;
	}

	/** @param array<string, mixed> $stats */
	private static function log_result( string $trigger, string $database_id, array $stats ): void {
		Logger::info_log(
			sprintf( '同步完成 (%s, 库 %s): 新增 %d, 更新 %d, 移除 %d, 失败 %d', $trigger, $database_id, $stats['imported'], $stats['updated'], $stats['deleted'], $stats['failed'] ),
			'Sync'
		);
	}

	/**
	 * Read an option that another process may have changed since this request started.
	 *
	 * @return array<mixed>
	 */
	private static function fresh_option( string $name ): array {
		global $wpdb;
		$value = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name ) );
		wp_cache_delete( $name, 'options' );
		return null === $value ? array() : (array) maybe_unserialize( $value );
	}

	private static function allow_long_run(): void {
		ignore_user_abort( true );
		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 0 );
		}
		wp_raise_memory_limit( 'admin' );
	}
}
