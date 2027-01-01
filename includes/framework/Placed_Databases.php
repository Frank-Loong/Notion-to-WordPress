<?php
declare(strict_types=1);

namespace Foldship\Framework;

use Foldship\Core\Logger;
use Foldship\Core\Settings;
use Foldship\Handlers\Cache_Purger;
use Foldship\Services\API;
use Foldship\Services\Attachment_Processor;
use Foldship\Services\Database_Renderer;
use Foldship\Utils\Sync_Lock;
use Throwable;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shows Notion databases on any page of the site, via the [foldship_database] shortcode.
 *
 * Only databases from the settings can be shown. Otherwise everybody who may write a draft
 * could read whatever the integration has access to. Every sync renders them again, so
 * visitors never wait for Notion, and still see the last state while it is down.
 */
final class Placed_Databases {

	public const SHORTCODE    = 'foldship_database';
	public const REFRESH_HOOK = 'foldship_refresh_databases';

	private const OPTION_PREFIX = 'foldship_placed_';

	public static function register(): void {
		add_shortcode( self::SHORTCODE, array( self::class, 'shortcode' ) );
		add_action( self::REFRESH_HOOK, array( self::class, 'refresh_later' ) );
		// Before Cache_Purger clears the pages it has been told about.
		add_action( 'foldship_sync_finished', array( self::class, 'after_sync' ), 5, 3 );
	}

	/** @param array<string, mixed>|string $atts */
	public static function shortcode( $atts = array() ): string {
		$atts = shortcode_atts( array( 'link' => '' ), is_array( $atts ) ? $atts : array(), self::SHORTCODE );
		$link = Settings::view_address( (string) $atts['link'] );
		if ( ! in_array( $link, (array) Settings::get( 'placed_databases' ), true ) ) {
			return self::note( __( 'This database is not in the list under Foldship → Content, so it is not shown.', 'foldship' ) );
		}
		$stored = self::stored( $link );
		if ( '' !== $stored['html'] ) {
			return Frontend::prepare_fragment( $stored['html'] );
		}
		self::schedule( '' === $stored['error'] ? 0 : 10 * MINUTE_IN_SECONDS );
		return self::note( '' !== $stored['error'] ? $stored['error'] : __( 'This database is being read from Notion. Reload the page in a minute.', 'foldship' ) );
	}

	/** Visitors see nothing rather than a message that is not meant for them. */
	private static function note( string $text ): string {
		return current_user_can( 'edit_posts' ) ? '<p><em>' . esc_html( $text ) . '</em></p>' : '';
	}

	/** Read the databases soon, in the background. */
	public static function schedule( int $delay = 0 ): void {
		if ( Settings::get( 'placed_databases' ) && ! wp_next_scheduled( self::REFRESH_HOOK ) ) {
			wp_schedule_single_event( time() + $delay, self::REFRESH_HOOK );
		}
	}

	/** Outside of a sync. Both store files, so they must not run at the same time. */
	public static function refresh_later(): void {
		$lock = new Sync_Lock();
		if ( ! $lock->acquire() ) {
			self::schedule( MINUTE_IN_SECONDS );
			return;
		}
		try {
			self::refresh();
		} finally {
			$lock->release();
		}
	}

	/** @param array<string, mixed> $stats */
	public static function after_sync( array $stats, string $status, string $trigger ): void {
		if ( 'completed' !== $status ) {
			return;
		}
		// Somebody is waiting for the end of these.
		if ( in_array( $trigger, array( 'manual', 'post' ), true ) ) {
			self::schedule();
		} else {
			self::refresh();
		}
	}

	private static function refresh(): void {
		$links = array_map( 'strval', (array) Settings::get( 'placed_databases' ) );
		self::forget_others( $links );
		if ( ! $links || '' === (string) Settings::get( 'notion_api_key' ) ) {
			return;
		}
		$api     = new API( (string) Settings::get( 'notion_api_key' ) );
		$changed = false;
		foreach ( $links as $link ) {
			$stored = self::stored( $link );
			$new    = array( 'error' => '' ) + $stored;
			try {
				Attachment_Processor::reset();
				list( $database_id, $view_id ) = explode( '?v=', $link . '?v=' );
				$new['html']                   = Database_Renderer::render_current( $database_id, '', $api, $view_id );
			} catch ( Throwable $error ) {
				// What visitors see stays as it is.
				$new['error'] = $error->getMessage();
				Logger::warning_log( sprintf( 'The database %s for [%s] could not be read: %s', $link, self::SHORTCODE, $new['error'] ), 'Database View' );
			}
			if ( $new !== $stored ) {
				update_option( self::option_name( $link ), $new, false );
				$changed = $changed || $new['html'] !== $stored['html'];
			}
		}
		if ( $changed ) {
			self::clear_caches();
		}
	}

	/** @return array{html: string, error: string} */
	private static function stored( string $link ): array {
		$stored = get_option( self::option_name( $link ), array() );
		return array(
			'html'  => (string) ( $stored['html'] ?? '' ),
			'error' => (string) ( $stored['error'] ?? '' ),
		);
	}

	private static function option_name( string $link ): string {
		return self::OPTION_PREFIX . md5( $link );
	}

	/** @param array<int, string> $links Databases that are still in the settings. */
	private static function forget_others( array $links ): void {
		global $wpdb;
		$names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( self::OPTION_PREFIX ) . '%' ) );
		array_map( 'delete_option', array_diff( $names, array_map( array( self::class, 'option_name' ), $links ) ) );
	}

	/** Pages made by a cache plugin still contain the old rows. */
	private static function clear_caches(): void {
		global $wpdb;
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_content LIKE %s", '%' . $wpdb->esc_like( '[' . self::SHORTCODE ) . '%' ) );
		array_map( array( Cache_Purger::class, 'queue' ), $ids );
	}
}
