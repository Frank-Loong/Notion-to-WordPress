<?php
declare(strict_types=1);

namespace Foldship\Handlers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Purges page caches after Notion content is created, updated, or removed.
 *
 * Collects changed post IDs during a sync run and clears their cached pages once
 * the run (or request) ends, across popular WordPress caching plugins. Cloudflare, Nginx Helper
 * and Breeze are not among them: they notice changed posts on their own, and offer no hook for it.
 */
final class Cache_Purger {

	/** @var array<int, true> */
	private static array $queued = array();

	public static function register(): void {
		add_action( 'foldship_page_imported', array( self::class, 'queue' ), 10, 1 );
		add_action( 'foldship_page_removed', array( self::class, 'queue' ), 10, 1 );
		add_action( 'foldship_sync_finished', array( self::class, 'flush_after_sync' ), 10, 3 );
		add_action( 'shutdown', array( self::class, 'flush_pending' ) );
	}

	/** @param int $post_id */
	public static function queue( $post_id ): void {
		$post_id = (int) $post_id;
		if ( $post_id > 0 ) {
			self::$queued[ $post_id ] = true;
		}
	}

	/**
	 * @param array<string, mixed> $stats
	 */
	public static function flush_after_sync( array $stats, string $status, string $trigger ): void {
		self::flush( $stats, $status, $trigger );
	}

	/** Flush posts updated during a multi-step sync request that paused before finishing. */
	public static function flush_pending(): void {
		self::flush( array(), 'partial', 'step' );
	}

	/** Clear queued IDs (for tests). */
	public static function reset(): void {
		self::$queued = array();
	}

	/**
	 * @param array<string, mixed> $stats
	 * @return array<int, int> Post IDs that were purged.
	 */
	public static function flush( array $stats = array(), string $status = 'completed', string $trigger = '' ): array {
		if ( ! self::$queued ) {
			return array();
		}
		$post_ids     = array_keys( self::$queued );
		self::$queued = array();

		/**
		 * Return false to handle cache invalidation yourself instead of purging automatically.
		 *
		 * @param bool                 $purge
		 * @param array<int, int>      $post_ids
		 * @param array<string, mixed> $stats
		 * @param string               $status
		 * @param string               $trigger
		 */
		if ( ! apply_filters( 'foldship_purge_cache', true, $post_ids, $stats, $status, $trigger ) ) {
			return array();
		}

		$urls = self::urls( $post_ids );
		foreach ( $post_ids as $post_id ) {
			self::purge_post( $post_id );
		}
		self::purge_urls( $urls );
		self::purge_home();

		/**
		 * Fires after Foldship has purged caches for changed posts.
		 *
		 * @param array<int, int>    $post_ids
		 * @param array<int, string> $urls
		 */
		do_action( 'foldship_cache_purged', $post_ids, $urls );

		return $post_ids;
	}

	private static function purge_post( int $post_id ): void {
		clean_post_cache( $post_id );

		// WP Rocket, W3 Total Cache, WP Super Cache, WP Fastest Cache.
		self::call_if_exists( 'rocket_clean_post', $post_id );
		self::call_if_exists( 'w3tc_flush_post', $post_id );
		if ( ! self::call_if_exists( 'wpsc_delete_post_cache', $post_id ) ) {
			self::call_if_exists( 'wp_cache_post_change', $post_id );
		}
		self::call_if_exists( 'wpfc_clear_post_cache_by_id', $post_id );

		// LiteSpeed Cache & Cache Enabler.
		do_action( 'litespeed_purge_post', $post_id );
		do_action( 'cache_enabler_clear_page_cache_by_post', $post_id );
	}

	/** @param array<int, string> $urls */
	private static function purge_urls( array $urls ): void {
		if ( ! $urls ) {
			return;
		}
		$flying_press = array( 'FlyingPress\Purge', 'purge_urls' );
		if ( is_callable( $flying_press ) ) {
			$flying_press( $urls );
		}
		// SiteGround Speed Optimizer.
		foreach ( $urls as $url ) {
			self::call_if_exists( 'sg_cachepress_purge_cache', $url );
		}
	}

	private static function purge_home(): void {
		self::call_if_exists( 'rocket_clean_home' );
	}

	/** @param mixed ...$args */
	private static function call_if_exists( string $callback, ...$args ): bool {
		if ( ! function_exists( $callback ) ) {
			return false;
		}
		$callback( ...$args );
		return true;
	}

	/**
	 * Permalinks of the changed posts plus the site home URL, deduplicated.
	 *
	 * @param array<int, int> $post_ids
	 * @return array<int, string>
	 */
	private static function urls( array $post_ids ): array {
		$urls = array();
		foreach ( $post_ids as $post_id ) {
			$url = get_permalink( $post_id );
			if ( is_string( $url ) && '' !== $url ) {
				$urls[] = $url;
			}
		}
		$home = home_url( '/' );
		if ( '' !== $home ) {
			$urls[] = $home;
		}
		return array_values( array_unique( $urls ) );
	}
}
