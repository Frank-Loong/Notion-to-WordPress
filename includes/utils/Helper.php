<?php
declare(strict_types=1);

namespace NTWP\Utils;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Helper {

	public static function plugin_path( string $path = '' ): string {
		$plugin_file = defined( 'NOTION_TO_WORDPRESS_FILE' )
			? constant( 'NOTION_TO_WORDPRESS_FILE' )
			: dirname( __DIR__, 2 ) . '/notion-to-wordpress.php';
		return plugin_dir_path( $plugin_file ) . ltrim( $path, '/\\' );
	}

	public static function plugin_url( string $path = '' ): string {
		$plugin_file = defined( 'NOTION_TO_WORDPRESS_FILE' )
			? constant( 'NOTION_TO_WORDPRESS_FILE' )
			: dirname( __DIR__, 2 ) . '/notion-to-wordpress.php';
		return plugin_dir_url( $plugin_file ) . ltrim( $path, '/\\' );
	}

	public static function asset_version( string $path, string $fallback ): string {
		$file     = self::plugin_path( $path );
		$modified = is_file( $file ) ? filemtime( $file ) : false;
		return false === $modified ? $fallback : $fallback . '.' . $modified;
	}

	public static function normalize_post_status( string $notion_status ): string {
		$mapping = array(
			'published'    => 'publish',
			'已发布'       => 'publish',
			'publish'      => 'publish',
			'public'       => 'publish',
			'公开'         => 'publish',
			'live'         => 'publish',
			'上线'         => 'publish',
			'private'      => 'private',
			'privacy'      => 'private',
			'私密'         => 'private',
			'private_post' => 'private',
			'draft'        => 'draft',
			'草稿'         => 'draft',
			'unpublished'  => 'draft',
			'未发布'       => 'draft',
		);
		return $mapping[ strtolower( trim( $notion_status ) ) ] ?? 'draft';
	}

	/**
	 * 把 Notion 的文章类型属性值归一化为 WordPress post_type key。
	 *
	 * Notion 的 select 值是展示文案（首字母常大写、中英混用），而 WordPress 的
	 * post_type 是区分大小写的注册键：写入 'Post' 会让文章在后台不可见、不可编辑。
	 * 因此这里统一转小写、映射常见别名、剔除非法字符；空值或未注册的 post_type
	 * 回落到 'post'，避免静默写入一条“坏数据”。
	 */
	public static function normalize_post_type( string $notion_post_type ): string {
		$key = strtolower( trim( $notion_post_type ) );
		if ( '' === $key ) {
			return 'post';
		}

		$aliases = array(
			'文章'  => 'post',
			'帖子'  => 'post',
			'博客'  => 'post',
			'post'  => 'post',
			'posts' => 'post',
			'页面'  => 'page',
			'page'  => 'page',
			'pages' => 'page',
		);
		$key     = $aliases[ $key ] ?? $key;

		// 与 WordPress sanitize_key() 的字符集保持一致，但不依赖该函数，便于纯逻辑单测。
		$key = preg_replace( '/[^a-z0-9_\-]/', '', $key ) ?? '';
		if ( '' === $key ) {
			return 'post';
		}

		if ( function_exists( 'post_type_exists' ) && ! post_type_exists( $key ) ) {
			\NTWP\Core\Logger::warning_log(
				sprintf( '未注册的 WordPress 文章类型 "%s"，已回落到 post', $key ),
				'Metadata Extraction'
			);
			return 'post';
		}

		return $key;
	}

	/**
	 * @param int|string $timestamp
	 */
	public static function format_datetime_by_plugin_language( $timestamp ): string {
		if ( empty( $timestamp ) ) {
			return '';
		}
		if ( ! is_numeric( $timestamp ) ) {
			$timestamp = strtotime( (string) $timestamp );
		}
		if ( $timestamp === false || (int) $timestamp <= 0 ) {
			return '';
		}

		$format = 0 === strpos( \NTWP\Framework\i18n::locale(), 'zh' ) ? 'Y年n月j日 H:i' : 'M j, Y H:i';
		return (string) wp_date( $format, (int) $timestamp );
	}
}
