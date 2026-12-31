<?php
declare(strict_types=1);

namespace Foldship\Utils;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Optional database indexes for sites with many posts. */
class Database_Index_Manager {

	// Names cannot be placeholders before WordPress 6.2. All of them pass is_safe_identifier() or get_managed_table_name().
	// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared

	/** @var array<int, string> */
	private const MANAGED_TABLES = array( 'postmeta', 'posts' );

	/** Lets WordPress find a post by its Notion ID without reading every row of that meta key. */
	public const RECOMMENDED_INDEXES = array(
		'notion_meta_page_id' => array(
			'table'   => 'postmeta',
			'columns' => array( 'meta_key', 'meta_value(191)', 'post_id' ),
		),
	);

	/** Created by older versions. They repeat WordPress's own indexes and only slow down writing. */
	private const OBSOLETE_INDEXES = array(
		'notion_meta_sync_time'    => 'postmeta',
		'notion_meta_key_post'     => 'postmeta',
		'notion_meta_covering'     => 'postmeta',
		'notion_posts_status_type' => 'posts',
	);

	public static function index_exists( string $table_name, string $index_name ): bool {
		global $wpdb;
		$full_table = self::get_managed_table_name( $table_name );
		if ( null === $full_table || ! self::is_safe_identifier( $index_name ) ) {
			return false;
		}
		return ! empty( $wpdb->get_var( $wpdb->prepare( 'SHOW INDEX FROM `' . $full_table . '` WHERE Key_name = %s', $index_name ) ) );
	}

	/** @param array<int, string> $columns */
	public static function create_index( string $table_name, string $index_name, array $columns ): bool {
		global $wpdb;
		$full_table = self::get_managed_table_name( $table_name );
		if ( null === $full_table || ! self::is_safe_identifier( $index_name ) || ! self::are_safe_columns( $columns ) ) {
			return false;
		}
		if ( self::index_exists( $table_name, $index_name ) ) {
			return true;
		}
		$columns_str = implode( ', ', array_map( array( self::class, 'quote_column_definition' ), $columns ) );
		return $wpdb->query( 'CREATE INDEX `' . $index_name . '` ON `' . $full_table . '` (' . $columns_str . ')' ) !== false;
	}

	public static function drop_index( string $table_name, string $index_name ): bool {
		global $wpdb;
		$full_table = self::get_managed_table_name( $table_name );
		if ( null === $full_table || ! self::is_safe_identifier( $index_name ) ) {
			return false;
		}
		if ( ! self::index_exists( $table_name, $index_name ) ) {
			return true;
		}
		return $wpdb->query( 'DROP INDEX `' . $index_name . '` ON `' . $full_table . '`' ) !== false;
	}

	public static function has_recommended_indexes(): bool {
		foreach ( self::RECOMMENDED_INDEXES as $name => $index ) {
			if ( ! self::index_exists( $index['table'], $name ) ) {
				return false;
			}
		}
		return true;
	}

	public static function create_recommended_indexes(): bool {
		$created = true;
		foreach ( self::RECOMMENDED_INDEXES as $name => $index ) {
			$created = self::create_index( $index['table'], $name, $index['columns'] ) && $created;
		}
		return $created;
	}

	public static function drop_recommended_indexes(): bool {
		$dropped = true;
		foreach ( self::RECOMMENDED_INDEXES as $name => $index ) {
			$dropped = self::drop_index( $index['table'], $name ) && $dropped;
		}
		return $dropped;
	}

	public static function drop_obsolete_indexes(): void {
		foreach ( self::OBSOLETE_INDEXES as $name => $table ) {
			self::drop_index( $table, $name );
		}
	}

	private static function get_managed_table_name( string $table_name ): ?string {
		global $wpdb;
		if ( ! in_array( $table_name, self::MANAGED_TABLES, true ) || ! isset( $wpdb->prefix ) || preg_match( '/\A[A-Za-z0-9_]+\z/', (string) $wpdb->prefix ) !== 1 ) {
			return null;
		}
		return $wpdb->prefix . $table_name;
	}

	private static function is_safe_identifier( string $identifier ): bool {
		return preg_match( '/\A[A-Za-z_][A-Za-z0-9_]{0,63}\z/', $identifier ) === 1;
	}

	/** @param array<int, string> $columns */
	private static function are_safe_columns( array $columns ): bool {
		if ( array() === $columns ) {
			return false;
		}
		foreach ( $columns as $col ) {
			if ( preg_match( '/\A[A-Za-z_][A-Za-z0-9_]*(?:\((?:[1-9]|[1-9][0-9]{1,2})\))?\z/', $col ) !== 1 ) {
				return false;
			}
		}
		return true;
	}

	private static function quote_column_definition( string $definition ): string {
		if ( preg_match( '/\A([A-Za-z_][A-Za-z0-9_]*)(\([1-9][0-9]{0,2}\))?\z/', $definition, $m ) !== 1 ) {
			throw new \InvalidArgumentException( 'The definition of the index is not valid.' );
		}
		return '`' . $m[1] . '`' . ( $m[2] ?? '' );
	}
}
