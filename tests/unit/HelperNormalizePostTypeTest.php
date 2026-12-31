<?php
declare(strict_types=1);

use NTWP\Utils\Helper;
use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__, 2 ) . '/includes/utils/Helper.php';

/**
 * Notion 的 select 值是展示文案（首字母常大写、中英混用），WordPress 的 post_type
 * 是区分大小写的注册键；wp_insert_post() 不做校验，写入 'Post' 会产生后台不可见的坏数据。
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
			'lowercase passthrough'  => array( 'post', 'post' ),
			'capitalized'            => array( 'Post', 'post' ),
			'padded'                 => array( '  POST  ', 'post' ),
			'chinese post alias'     => array( '文章', 'post' ),
			'chinese page alias'     => array( '页面', 'page' ),
			'plural page alias'      => array( 'Pages', 'page' ),
			'empty falls back'       => array( '', 'post' ),
			'whitespace falls back'  => array( '   ', 'post' ),
			'symbols only fall back' => array( '!!!', 'post' ),
			'unregistered falls back' => array( 'book', 'post' ),
		);
	}

	public function test_registered_custom_type_is_preserved_after_sanitizing(): void {
		$GLOBALS['__wp_registered_post_types'][] = 'mytype';

		// 与 sanitize_key() 同字符集：空格与感叹号被剔除。
		self::assertSame( 'mytype', Helper::normalize_post_type( 'My Type!' ) );
	}

	public function test_sanitized_key_falls_back_when_not_registered(): void {
		self::assertSame( 'post', Helper::normalize_post_type( 'My Type!' ) );
	}
}
