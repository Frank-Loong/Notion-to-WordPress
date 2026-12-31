<?php
declare(strict_types=1);

namespace NTWP\Utils;

use NTWP\Core\Logger;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Paths of the plugin, and the words people use in Notion for WordPress's statuses and types. */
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

	/**
	 * A style or script to put into the page. As a file, it could come from the cache of a browser or CDN
	 * that ignores "?ver=", and belong to another version of the plugin than the page does.
	 */
	public static function asset( string $path ): string {
		return (string) file_get_contents( self::plugin_path( 'assets/dist/' . $path ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- A file of the plugin.
	}

	public static function asset_version( string $path, string $fallback ): string {
		$file     = self::plugin_path( $path );
		$modified = is_file( $file ) ? filemtime( $file ) : false;
		return false === $modified ? $fallback : $fallback . '.' . $modified;
	}

	public static function normalize_post_status( string $notion_status ): string {
		$mapping = array(
			'published'    => 'publish',
			'已发布'          => 'publish',
			'publish'      => 'publish',
			'public'       => 'publish',
			'公开'           => 'publish',
			'live'         => 'publish',
			'上线'           => 'publish',
			'private'      => 'private',
			'privacy'      => 'private',
			'私密'           => 'private',
			'private_post' => 'private',
			'draft'        => 'draft',
			'草稿'           => 'draft',
			'unpublished'  => 'draft',
			'未发布'          => 'draft',
		);
		return $mapping[ strtolower( trim( $notion_status ) ) ] ?? 'draft';
	}

	/**
	 * Key of the post type that people name in Notion, for example "Page" or "页面".
	 *
	 * WordPress stores any key, but hides posts whose type does not exist, so those become normal posts.
	 */
	public static function normalize_post_type( string $notion_post_type ): string {
		$key     = strtolower( trim( $notion_post_type ) );
		$aliases = array(
			'文章'    => 'post',
			'帖子'    => 'post',
			'博客'    => 'post',
			'posts' => 'post',
			'页面'    => 'page',
			'pages' => 'page',
		);
		$key     = sanitize_key( $aliases[ $key ] ?? $key );
		if ( '' !== $key && ! post_type_exists( $key ) ) {
			Logger::warning_log( sprintf( '未注册的 WordPress 文章类型 "%s"，已回落到 post', $key ), 'Metadata Extraction' );
			$key = '';
		}
		return '' === $key ? 'post' : $key;
	}
}
