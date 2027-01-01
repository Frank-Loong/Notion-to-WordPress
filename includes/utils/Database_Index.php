<?php
declare(strict_types=1);

namespace Foldship\Utils;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** An optional index for sites with many posts: finds the post of a Notion page without reading all of them. */
final class Database_Index {

	public static function exists(): bool {
		global $wpdb;
		return null !== $wpdb->get_var( "SHOW INDEX FROM {$wpdb->postmeta} WHERE Key_name = 'notion_meta_page_id'" );
	}

	public static function create(): bool {
		global $wpdb;
		return self::exists() || false !== $wpdb->query( "CREATE INDEX notion_meta_page_id ON {$wpdb->postmeta} (meta_key, meta_value(191), post_id)" );
	}

	public static function drop(): bool {
		global $wpdb;
		return ! self::exists() || false !== $wpdb->query( "DROP INDEX notion_meta_page_id ON {$wpdb->postmeta}" );
	}
}
