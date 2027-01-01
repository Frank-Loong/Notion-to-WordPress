<?php
declare(strict_types=1);

namespace Foldship\Utils;

use Foldship\Core\Logger;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Paths of the plugin, and the words people use in Notion for WordPress's post types. */
class Helper {

	public static function plugin_path( string $path = '' ): string {
		return dirname( __DIR__, 2 ) . '/' . ltrim( $path, '/\\' );
	}

	public static function plugin_url( string $path = '' ): string {
		return plugin_dir_url( dirname( __DIR__, 2 ) . '/uninstall.php' ) . ltrim( $path, '/\\' );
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

	/**
	 * Key of the post type that people name in Notion, for example "Page" or "页面".
	 *
	 * WordPress stores any key, but hides posts whose type does not exist, so those become normal posts.
	 */
	public static function normalize_post_type( string $notion_post_type ): string {
		$key = self::find_post_type( $notion_post_type );
		if ( '' === $key && '' !== trim( $notion_post_type ) ) {
			Logger::warning_log( sprintf( 'The post type "%s" does not exist, so the page becomes a normal post', $notion_post_type ), 'Metadata Extraction' );
		}
		return '' === $key ? 'post' : $key;
	}

	/** The same, or nothing if there is no such type. */
	public static function find_post_type( string $notion_post_type ): string {
		$key     = strtolower( trim( $notion_post_type ) );
		$aliases = array(
			'文章'       => 'post',
			'帖子'       => 'post',
			'博客'       => 'post',
			'posts'    => 'post',
			'页面'       => 'page',
			'pages'    => 'page',
			'商品'       => 'product',
			'产品'       => 'product',
			'products' => 'product',
		);
		$key     = sanitize_key( $aliases[ $key ] ?? $key );
		return '' !== $key && post_type_exists( $key ) ? $key : '';
	}
}
