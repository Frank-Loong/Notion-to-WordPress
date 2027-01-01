<?php
declare(strict_types=1);

use Foldship\Utils\Helper;
use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__, 2 ) . '/includes/utils/Helper.php';

/**
 * People write "Post" or "文章" in Notion. WordPress needs the exact key: it stores any other one, but never shows the post.
 */
final class HelperNormalizePostTypeTest extends TestCase {

	protected function setUp(): void {
		$GLOBALS['__wp_registered_post_types'] = array( 'post', 'page' );
	}

	protected function tearDown(): void {
		$GLOBALS['__wp_registered_post_types'] = array( 'post', 'page' );
	}

	/**
	 * @dataProvider provide_normalized_values
	 */
	public function test_normalize_post_type( string $input, string $expected ): void {
		self::assertSame( $expected, Helper::normalize_post_type( $input ) );
	}

	public function provide_normalized_values(): array {
		return array(
			'lowercase passthrough'   => array( 'post', 'post' ),
			'capitalized'             => array( 'Post', 'post' ),
			'padded'                  => array( '  POST  ', 'post' ),
			'chinese post alias'      => array( '文章', 'post' ),
			'chinese page alias'      => array( '页面', 'page' ),
			'plural page alias'       => array( 'Pages', 'page' ),
			'empty falls back'        => array( '', 'post' ),
			'whitespace falls back'   => array( '   ', 'post' ),
			'symbols only fall back'  => array( '!!!', 'post' ),
			'unregistered falls back' => array( 'book', 'post' ),
		);
	}

	public function test_registered_custom_type_is_preserved_after_sanitizing(): void {
		$GLOBALS['__wp_registered_post_types'][] = 'mytype';

		// Like sanitize_key(): no spaces and exclamation marks.
		self::assertSame( 'mytype', Helper::normalize_post_type( 'My Type!' ) );
	}

	public function test_sanitized_key_falls_back_when_not_registered(): void {
		self::assertSame( 'post', Helper::normalize_post_type( 'My Type!' ) );
	}
}
