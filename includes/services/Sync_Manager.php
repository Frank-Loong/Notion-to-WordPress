<?php
declare(strict_types=1);

namespace Foldship\Services;

use Foldship\Core\Logger;
use Foldship\Core\Settings;
use Foldship\Handlers\Import_Coordinator;
use Foldship\Handlers\Integrator;
use Foldship\Utils\Sync_Lock;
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
	public const CONTINUE_HOOK = 'foldship_continue_sync';

	private const JOB_OPTION     = 'foldship_sync_job';
	private const REQUEST_OPTION = 'foldship_sync_request';
	private const CANCEL_OPTION  = 'foldship_sync_cancel';
	private const HISTORY_OPTION = 'foldship_sync_history';
	private const HISTORY_LENGTH = 20;

	private const BACKGROUND_SECONDS = 240;
	public const INTERACTIVE_SECONDS = 15;

	/**
	 * Ask for a sync. A running one is joined, or replaced when it does less than requested.
	 *
	 * @return true|WP_Error
	 */
	public static function start( string $trigger, bool $incremental, bool $check_deletions ) {
		if ( ! Settings::is_configured() ) {
			return new WP_Error( 'not_configured', __( 'Enter the Notion key and a database first.', 'foldship' ) );
		}
		delete_option( self::CANCEL_OPTION );
		update_option(
			self::REQUEST_OPTION,
			array(
				'trigger'         => $trigger,
				'incremental'     => $incremental,
				'check_deletions' => $check_deletions,
			),
			false
		);
		return true;
	}

	/** Work on the current job for about $seconds. Returns false when another process is doing so. */
	public static function step( int $seconds ): bool {
		$lock = new Sync_Lock();
		if ( ! $lock->acquire() ) {
			return false;
		}
		self::prepare_long_run();
		try {
			$job = self::take_request( self::fresh_option( self::JOB_OPTION ) );
			if ( self::is_running( $job ) ) {
				self::advance( $job, $lock, microtime( true ) + $seconds );
			}
		} finally {
			self::end_long_run();
			$lock->release();
		}
		return true;
	}

	/** Scheduled sync, and the continuation of any unfinished one. */
	public static function run_in_background( bool $start = true ): void {
		if ( $start && ! self::is_running( self::fresh_option( self::JOB_OPTION ) ) ) {
			$started = self::start( 'cron', (bool) Settings::get( 'cron_incremental_sync' ), (bool) Settings::get( 'cron_check_deletions' ) );
			if ( is_wp_error( $started ) ) {
				Logger::warning_log( 'The scheduled sync did not start: ' . $started->get_error_message(), 'Sync' );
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
		return null !== self::run_now( 'webhook', $api, $database_id, Import_Coordinator::new_page_run( $pages ) );
	}

	/**
	 * Import the pages of some posts again, whether they have changed or not.
	 *
	 * @param array<int, int> $post_ids
	 * @return array<string, mixed>|WP_Error Statistics.
	 */
	public static function sync_posts( array $post_ids ) {
		$pages = array();
		foreach ( $post_ids as $post_id ) {
			$database = Database_Config::find( (string) get_post_meta( $post_id, Database_Config::META_DATABASE_ID, true ) );
			$page_id  = Database_Config::normalize_hex_id( (string) get_post_meta( $post_id, '_notion_page_id', true ) );
			if ( null !== $database && '' !== $page_id ) {
				$pages[ $database['id'] ][ $page_id ] = (int) get_post_meta( $post_id, '_notion_parent_post_id', true );
			}
		}
		if ( ! $pages ) {
			return new WP_Error( 'not_synced', __( 'These items do not belong to a connected Notion database.', 'foldship' ) );
		}
		return self::import_now( new API( (string) Settings::get( 'notion_api_key' ) ), $pages );
	}

	/**
	 * Import a single page, which may be new, whether it has changed or not.
	 *
	 * @return array<string, mixed>|WP_Error Statistics.
	 */
	public static function sync_page( string $page_id ) {
		$post_id = Integrator::get_post_by_notion_id( $page_id );
		if ( $post_id > 0 ) {
			return self::sync_posts( array( $post_id ) );
		}
		$api = new API( (string) Settings::get( 'notion_api_key' ) );
		try {
			$parent = $api->get_page( $page_id )['parent'] ?? array();
		} catch ( Throwable $error ) {
			return new WP_Error( 'failed', $error->getMessage() );
		}
		$parent_post = 0;
		$database    = Database_Config::find( (string) ( $parent['database_id'] ?? '' ) ) ?? Database_Config::find( $page_id );
		if ( null === $database ) {
			// A subpage belongs to the database of the page it is in.
			$parent_post = Integrator::get_post_by_notion_id( (string) ( $parent['page_id'] ?? '' ) );
			$database    = $parent_post > 0 ? Database_Config::find( (string) get_post_meta( $parent_post, Database_Config::META_DATABASE_ID, true ) ) : null;
		}
		if ( null === $database ) {
			return new WP_Error( 'not_synced', __( 'These items do not belong to a connected Notion database.', 'foldship' ) );
		}
		return self::import_now( $api, array( $database['id'] => array( Database_Config::normalize_hex_id( $page_id ) => $parent_post ) ) );
	}

	/**
	 * @param array<string, array<string, int>> $pages Parent post ID by Notion ID, by database.
	 * @return array<string, mixed>|WP_Error Statistics.
	 */
	private static function import_now( API $api, array $pages ) {
		$total = array();
		foreach ( $pages as $database_id => $ids ) {
			try {
				$stats = self::run_now( 'post', $api, (string) $database_id, Import_Coordinator::new_page_run( $ids, true ) );
			} catch ( Throwable $error ) {
				return new WP_Error( 'failed', $error->getMessage() );
			}
			if ( null === $stats ) {
				return new WP_Error( 'busy', __( 'Another sync is running. Please try again later.', 'foldship' ) );
			}
			$total = self::add_stats( $total, $stats );
		}
		return $total;
	}

	/**
	 * Sync one database right away, outside the job. Returns false when another sync is running.
	 *
	 * @throws API_Exception When Notion is unavailable.
	 */
	public static function sync_database( API $api, string $database_id, bool $incremental, bool $check_deletions ): bool {
		return null !== self::run_now( 'webhook', $api, $database_id, Import_Coordinator::new_run( $check_deletions, $incremental ) );
	}

	/**
	 * @param array<string, mixed> $run
	 * @return array<string, mixed>|null Statistics, or null when another sync is running.
	 */
	private static function run_now( string $trigger, API $api, string $database_id, array $run ): ?array {
		$lock = new Sync_Lock();
		if ( ! $lock->acquire() ) {
			return null;
		}
		self::prepare_long_run();
		try {
			self::coordinator( $api, $database_id )->advance( $run, static fn(): bool => $lock->refresh() );
			self::record( $trigger, 'completed', self::add_stats( array(), $run['stats'] ) );
		} finally {
			self::end_long_run();
			$lock->release();
		}
		return $run['stats'];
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
		return array(
			'status'          => 'running',
			'trigger'         => $request['trigger'],
			'incremental'     => $request['incremental'],
			'check_deletions' => $request['check_deletions'],
			'databases'       => array_column( Database_Config::all(), 'id' ),
			'index'           => 0,
			'run'             => array(),
			'stats'           => array(),
			'started'         => time(),
		);
	}

	/** @param array<string, mixed> $job */
	private static function advance( array $job, Sync_Lock $lock, float $deadline ): void {
		$api = new API( (string) Settings::get( 'notion_api_key' ) );
		while ( isset( $job['databases'][ $job['index'] ] ) ) {
			$database_id = $job['databases'][ $job['index'] ];
			if ( ! $job['run'] ) {
				$job['run']          = Import_Coordinator::new_run( $job['check_deletions'], $job['incremental'] );
				$job['run']['fresh'] = 'manual' === $job['trigger'];
			}
			$owned     = true;
			$cancelled = false;
			$saved_at  = 0.0;
			// After a crash every step is stored, which identifies the page that causes it.
			$interval = 1.0;
			if ( '' !== $job['run']['current'] ) {
				$interval = 0.0;
				self::recount_terms();
			}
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
				Logger::error_log( sprintf( 'Database %s could not be synced: %s', $database_id, $error->getMessage() ), 'Sync' );
				$run['stats']['errors'][] = array(
					'page'    => self::database_label( $database_id ),
					'message' => $error->getMessage(),
				);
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
			update_option( 'foldship_last_sync', current_time( 'mysql' ), false );
		}
		self::record( $job['trigger'], $status, $job['stats'] );
	}

	/**
	 * Keep the result for the history, unless a routine sync found nothing to do.
	 *
	 * @param array<string, mixed> $stats
	 */
	private static function record( string $trigger, string $status, array $stats ): void {
		$changes = $stats['imported'] + $stats['updated'] + $stats['deleted'] + $stats['failed'] + $stats['aborted'];
		if ( $changes > 0 || 'manual' === $trigger ) {
			$entry   = array(
				'time'    => time(),
				'trigger' => $trigger,
				'status'  => $status,
				'stats'   => array_diff_key( $stats, array( 'errors' => true ) ),
			);
			$history = array_slice( array_merge( array( $entry ), self::fresh_option( self::HISTORY_OPTION ) ), 0, self::HISTORY_LENGTH );
			update_option( self::HISTORY_OPTION, $history, false );
		}
		Logger::info_log( sprintf( 'Sync %s (%s): %d new, %d updated, %d removed, %d failed', 'completed' === $status ? 'completed' : 'stopped', $trigger, $stats['imported'], $stats['updated'], $stats['deleted'], $stats['failed'] ), 'Sync' );

		/**
		 * A sync has ended.
		 *
		 * @param array<string, mixed> $stats   Number of "imported", "updated", "deleted" and "failed" pages, and the "errors".
		 * @param string               $status  "completed" or "cancelled".
		 * @param string               $trigger "cron", "manual", "webhook", "post" or "cli".
		 */
		do_action( 'foldship_sync_finished', $stats, $status, $trigger );
	}

	/** When all databases were last synced without a problem, or 0. */
	public static function last_success(): int {
		$time = (string) get_option( 'foldship_last_sync', '' );
		return '' === $time ? 0 : (int) get_gmt_from_date( $time, 'U' );
	}

	/** @return array<int, array{time: int, trigger: string, status: string, stats: array<string, int>}> Latest first. */
	public static function history(): array {
		return array_values( (array) get_option( self::HISTORY_OPTION, array() ) );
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

	/**
	 * What a sync of all databases would do now.
	 *
	 * @param bool $fresh   Whether someone asks for the sync, instead of the schedule.
	 * @param int  $seconds Stop reading after this time, 0 for no limit.
	 * @return array{complete: bool, pages: array<int, array{id: string, title: string, action: string, status: string}>} See Import_Coordinator::preview().
	 */
	public static function preview( bool $incremental, bool $fresh = false, int $seconds = 0 ): array {
		$api      = new API( (string) Settings::get( 'notion_api_key' ) );
		$deadline = microtime( true ) + $seconds;
		$go_on    = static fn(): bool => 0 === $seconds || microtime( true ) < $deadline;
		$preview  = array(
			'complete' => true,
			'pages'    => array(),
		);
		foreach ( Database_Config::all() as $database ) {
			if ( ! $go_on() ) {
				$preview['complete'] = false;
				break;
			}
			$part                = self::coordinator( $api, $database['id'] )->preview( $incremental, $fresh, $go_on );
			$preview['complete'] = $preview['complete'] && $part['complete'];
			$preview['pages']    = array_merge( $preview['pages'], $part['pages'] );
		}
		return $preview;
	}

	private static function coordinator( API $api, string $database_id ): Import_Coordinator {
		$database = Database_Config::find( $database_id );
		if ( null === $database ) {
			throw new \RuntimeException( esc_html__( 'This database is no longer in the settings.', 'foldship' ) );
		}
		return new Import_Coordinator( $api, $database );
	}

	private static function database_label( string $database_id ): string {
		$name = Database_Config::find( $database_id )['name'] ?? '';
		return '' !== $name ? $name : $database_id;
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

	/** The process that crashed took its list of categories to count with it. */
	private static function recount_terms(): void {
		foreach ( get_taxonomies( array( 'show_ui' => true ) ) as $taxonomy ) {
			$ids = get_terms(
				array(
					'taxonomy'   => $taxonomy,
					'hide_empty' => false,
					'fields'     => 'tt_ids',
				)
			);
			if ( is_array( $ids ) && $ids ) {
				wp_update_term_count( $ids, $taxonomy );
			}
		}
	}

	private static function prepare_long_run(): void {
		ignore_user_abort( true );
		if ( function_exists( 'set_time_limit' ) ) {
			set_time_limit( 0 );
		}
		wp_raise_memory_limit( 'admin' );
		// Count the posts of each category once at the end, not after every post.
		wp_defer_term_counting( true );
		Integrator::use_index( true );
	}

	private static function end_long_run(): void {
		wp_defer_term_counting( false );
		Integrator::use_index( false );
	}
}
