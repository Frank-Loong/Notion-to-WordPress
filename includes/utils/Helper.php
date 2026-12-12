<?php
declare(strict_types=1);

namespace NTWP\Utils;

use Throwable;
use WP_Error;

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

		$options         = get_option( 'notion_to_wordpress_options', array() );
		$plugin_language = $options['plugin_language'] ?? 'auto';
		if ( $plugin_language === 'auto' && ! empty( $options['force_english_ui'] ) ) {
			$plugin_language = 'en_US';
		}

		if ( $plugin_language === 'zh_CN' || ( $plugin_language === 'auto' && strpos( get_locale(), 'zh' ) === 0 ) ) {
			$format = 'Y年n月j日 A g:i';
		} else {
			$format = 'M j, Y g:i A';
		}

		return (string) date_i18n( $format, (int) $timestamp );
	}

	/** @return array<string, int|float> */
	public static function get_memory_usage(): array {
		$current = memory_get_usage( true );
		$peak    = memory_get_peak_usage( true );
		$limit   = function_exists( 'wp_convert_hr_to_bytes' )
			? wp_convert_hr_to_bytes( (string) ini_get( 'memory_limit' ) )
			: ( 256 * 1024 * 1024 );
		$limit   = $limit > 0 ? $limit : 256 * 1024 * 1024;

		return array(
			'current'          => $current,
			'peak'             => $peak,
			'limit'            => $limit,
			'current_mb'       => round( $current / 1048576, 2 ),
			'peak_mb'          => round( $peak / 1048576, 2 ),
			'limit_mb'         => round( $limit / 1048576, 2 ),
			'usage_percentage' => round( ( $current / $limit ) * 100, 2 ),
			'peak_percentage'  => round( ( $peak / $limit ) * 100, 2 ),
		);
	}

	public static function is_memory_warning(): bool {
		return self::get_memory_usage()['usage_percentage'] >= 80;
	}

	public static function force_garbage_collection(): void {
		gc_collect_cycles();
		gc_mem_caches();
	}

	public static function monitor_memory_usage( string $operation = 'Unknown' ): void {
		$usage = self::get_memory_usage();
		if ( $usage['usage_percentage'] > 90 ) {
			\NTWP\Core\Logger::warning_log(
				sprintf( '内存使用率过高: %s%% (操作: %s)', $usage['usage_percentage'], $operation ),
				'Memory Monitor'
			);
			self::force_garbage_collection();
		}
	}

	public static function get_optimal_batch_size( string $operation_type = 'default' ): int {
		$usage = self::get_memory_usage()['usage_percentage'];
		$base  = $operation_type === 'database_operations' ? 30 : 20;
		if ( $usage > 80 ) {
			return max( 5, (int) ( $base * 0.5 ) );
		}
		return $usage < 40 ? min( 100, (int) ( $base * 1.5 ) ) : $base;
	}

	/** @param array<string, mixed> $context */
	public static function exception_to_wp_error( Throwable $e, array $context = array() ): WP_Error {
		$code = $e->getCode() ? (string) $e->getCode() : 'exception_error';
		return new WP_Error( $code, $e->getMessage(), $context );
	}
}
