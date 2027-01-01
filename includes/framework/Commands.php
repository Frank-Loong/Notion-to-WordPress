<?php
declare(strict_types=1);

namespace Foldship\Framework;

use Foldship\Core\Settings;
use Foldship\Services\API;
use Foldship\Services\Database_Config;
use Foldship\Services\Page_Check;
use Foldship\Services\Sync_Manager;
use WP_CLI;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Publishes content from Notion. */
final class Commands {

	/**
	 * Syncs all databases.
	 *
	 * ## OPTIONS
	 *
	 * [--full]
	 * : Import every page again, not only those that have changed.
	 *
	 * [--dry-run]
	 * : Show what would be done, without changing anything.
	 *
	 * ## EXAMPLES
	 *
	 *     # Import new and edited pages.
	 *     $ wp notion sync
	 *     Success: 2 imported, 1 updated, 0 removed.
	 *
	 *     # See what a sync would do.
	 *     $ wp notion sync --dry-run
	 *
	 * @param array<int, string>         $args
	 * @param array<string, string|bool> $options
	 */
	public function sync( array $args, array $options ): void {
		self::require_configuration();
		$incremental = empty( $options['full'] );
		if ( ! empty( $options['dry-run'] ) ) {
			WP_CLI\Utils\format_items( 'table', Sync_Manager::preview( $incremental )['pages'], array( 'action', 'title', 'status', 'id' ) );
			return;
		}

		Sync_Manager::start( 'cli', $incremental, true );
		$shown = '';
		do {
			if ( ! Sync_Manager::step( 5 ) ) {
				sleep( 2 );
			}
			$job  = Sync_Manager::status();
			$line = sprintf( 'Database %d of %d: %d of %d pages', $job['database'], $job['databases'], $job['processed'], $job['total'] );
			if ( 'running' === $job['status'] && $line !== $shown ) {
				WP_CLI::log( $line );
				$shown = $line;
			}
		} while ( 'running' === $job['status'] );
		self::report( $job['stats'] );
	}

	/**
	 * Imports single posts again.
	 *
	 * ## OPTIONS
	 *
	 * <id>...
	 * : One or more post IDs.
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp notion update 42
	 *     Success: 0 imported, 1 updated, 0 removed.
	 *
	 * @param array<int, string> $args
	 */
	public function update( array $args ): void {
		$stats = Sync_Manager::sync_posts( array_map( 'intval', $args ) );
		if ( is_wp_error( $stats ) ) {
			WP_CLI::error( $stats );
		}
		self::report( $stats );
	}

	/**
	 * Shows the databases, and whether Notion lets this site read them.
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp notion status
	 */
	public function status(): void {
		self::require_configuration();
		$api  = new API( (string) Settings::get( 'notion_api_key' ) );
		$rows = array();
		foreach ( Database_Config::all() as $database ) {
			$connected = $api->test_connection( $database['id'] );
			$rows[]    = array(
				'name'   => $database['name'],
				'id'     => $database['id'],
				'access' => is_wp_error( $connected ) ? $connected->get_error_message() : 'ok',
			);
		}
		WP_CLI\Utils\format_items( 'table', $rows, array( 'name', 'id', 'access' ) );
		$last = Sync_Manager::last_success();
		$next = (int) wp_next_scheduled( Sync_Manager::CRON_HOOK );
		WP_CLI::log( 'Last sync: ' . ( $last > 0 ? wp_date( 'Y-m-d H:i', $last ) : 'never' ) );
		WP_CLI::log( 'Next sync: ' . ( $next > 0 ? wp_date( 'Y-m-d H:i', $next ) : 'not scheduled' ) );
	}

	/**
	 * Opens published posts the way a visitor does, and lists their problems.
	 *
	 * ## OPTIONS
	 *
	 * <id>...
	 * : One or more post IDs.
	 *
	 * ## EXAMPLES
	 *
	 *     $ wp notion check 42
	 *     Success: No problems found.
	 *
	 * @param array<int, string> $args
	 */
	public function check( array $args ): void {
		$count = 0;
		foreach ( array_map( 'intval', $args ) as $post_id ) {
			$result = Page_Check::run( $post_id );
			if ( is_wp_error( $result ) ) {
				WP_CLI::error( $result );
			}
			foreach ( $result['problems'] as $problem ) {
				++$count;
				WP_CLI::warning( implode( "\n  ", array_merge( array( $result['url'] . ': ' . $problem['details'] ), $problem['items'] ?? array() ) ) );
			}
		}
		if ( $count > 0 ) {
			WP_CLI::error( 1 === $count ? 'One problem found.' : sprintf( '%d problems found.', $count ) );
		}
		WP_CLI::success( 'No problems found.' );
	}

	private static function require_configuration(): void {
		if ( ! Settings::is_configured() ) {
			WP_CLI::error( 'Enter a Notion key and a database on the settings page first.' );
		}
	}

	/** @param array<string, mixed> $stats */
	private static function report( array $stats ): void {
		foreach ( $stats['errors'] as $error ) {
			WP_CLI::warning( $error['page'] . ': ' . $error['message'] );
		}
		$summary = sprintf( '%d imported, %d updated, %d removed', $stats['imported'], $stats['updated'], $stats['deleted'] );
		if ( $stats['failed'] + $stats['aborted'] > 0 ) {
			WP_CLI::error( $summary . sprintf( ', %d failed.', $stats['failed'] ) );
		}
		WP_CLI::success( $summary . '.' );
	}
}
