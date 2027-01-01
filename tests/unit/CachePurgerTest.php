<?php
declare(strict_types=1);

use Foldship\Handlers\Cache_Purger;
use PHPUnit\Framework\TestCase;

final class CachePurgerTest extends TestCase {
	protected function setUp(): void {
		Cache_Purger::reset();
		$GLOBALS['__wp_actions']       = array();
		$GLOBALS['__wp_filters']       = array();
		$GLOBALS['__wp_cleaned_posts'] = array();
	}

	public function test_flush_does_nothing_when_queue_is_empty(): void {
		self::assertSame( array(), Cache_Purger::flush() );
		self::assertSame( array(), $GLOBALS['__wp_actions'] );
		self::assertSame( array(), $GLOBALS['__wp_cleaned_posts'] );
	}

	public function test_flush_deduplicates_posts_and_triggers_cache_hooks(): void {
		Cache_Purger::queue( 42 );
		Cache_Purger::queue( 42 );
		Cache_Purger::queue( 99 );
		Cache_Purger::queue( 0 );

		$purged = Cache_Purger::flush( array( 'updated' => 2 ), 'completed', 'manual' );

		self::assertSame( array( 42, 99 ), $purged );
		self::assertSame( array( 42, 99 ), $GLOBALS['__wp_cleaned_posts'] );

		$tags = array_column( $GLOBALS['__wp_actions'], 0 );
		self::assertContains( 'litespeed_purge_post', $tags );
		self::assertContains( 'cache_enabler_clear_page_cache_by_post_id', $tags );
		self::assertContains( 'flying_press_purge_pages', $tags );
		self::assertContains( 'rt_nginx_helper_purge_url', $tags );
		self::assertContains( 'cloudflare_purge_by_url', $tags );
		self::assertContains( 'breeze_clear_varnish', $tags );
		self::assertContains( 'foldship_cache_purged', $tags );

		// A second flush without new edits is a no-op.
		$GLOBALS['__wp_actions'] = array();
		self::assertSame( array(), Cache_Purger::flush() );
		self::assertSame( array(), $GLOBALS['__wp_actions'] );
	}

	public function test_filter_can_disable_automatic_purging(): void {
		Cache_Purger::queue( 7 );
		$GLOBALS['__wp_filters']['foldship_purge_cache'] = array( static fn(): bool => false );

		self::assertSame( array(), Cache_Purger::flush() );
		self::assertSame( array(), $GLOBALS['__wp_actions'] );
		self::assertSame( array(), $GLOBALS['__wp_cleaned_posts'] );
	}
}
