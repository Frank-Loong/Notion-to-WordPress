<?php
declare(strict_types=1);

use Foldship\Handlers\Integrator;
use PHPUnit\Framework\TestCase;

/** Ensures dry-run previews never write revisions while real adoption preserves prior text. */
final class PostAdoptTest extends TestCase {
	protected function setUp(): void {
		$GLOBALS['__wp_get_posts_result']  = array( (object) array( 'ID' => 42 ) );
		$GLOBALS['__wp_revisions_enabled'] = true;
		$GLOBALS['__wp_saved_revisions']   = array();
	}

	protected function tearDown(): void {
		$GLOBALS['__wp_get_posts_result']  = array();
		$GLOBALS['__wp_revisions_enabled'] = true;
		$GLOBALS['__wp_saved_revisions']   = array();
	}

	public function test_preview_lookup_does_not_save_a_revision(): void {
		$post_id = Integrator::find_post_to_adopt( array( 'slug' => 'existing-post' ), false );
		$this->assertSame( 42, $post_id );
		$this->assertSame( array(), $GLOBALS['__wp_saved_revisions'] );
	}

	public function test_adoption_saves_a_revision_by_default(): void {
		$post_id = Integrator::find_post_to_adopt( array( 'slug' => 'existing-post' ) );
		$this->assertSame( 42, $post_id );
		$this->assertSame( array( 42 ), $GLOBALS['__wp_saved_revisions'] );
	}

	public function test_post_without_revisions_is_not_adopted(): void {
		$GLOBALS['__wp_revisions_enabled'] = false;
		$this->assertSame( 0, Integrator::find_post_to_adopt( array( 'slug' => 'existing-post' ), false ) );
		$this->assertSame( array(), $GLOBALS['__wp_saved_revisions'] );
	}

	public function test_empty_slug_returns_zero(): void {
		$this->assertSame( 0, Integrator::find_post_to_adopt( array( 'slug' => '' ) ) );
		$this->assertSame( array(), $GLOBALS['__wp_saved_revisions'] );
	}
}
