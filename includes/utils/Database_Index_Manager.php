<?php
declare(strict_types=1);

namespace NTWP\Utils;

use Exception;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Database_Index_Manager {

	/** @var array<int, string> */
	private const MANAGED_TABLES = array( 'postmeta', 'posts' );

	public const RECOMMENDED_INDEXES = array(
		'notion_meta_page_id'      => array(
			'table'       => 'postmeta',
			'columns'     => array( 'meta_key', 'meta_value(191)', 'post_id' ),
			'description' => '优化 _notion_page_id 查询',
		),
		'notion_meta_sync_time'    => array(
			'table'       => 'postmeta',
			'columns'     => array( 'meta_key', 'post_id', 'meta_value(20)' ),
			'description' => '优化同步时间和内容哈希查询',
		),
		'notion_posts_status_type' => array(
			'table'       => 'posts',
			'columns'     => array( 'post_type', 'post_status', 'ID' ),
			'description' => '优化文章状态查询',
		),
		'notion_meta_key_post'     => array(
			'table'       => 'postmeta',
			'columns'     => array( 'post_id', 'meta_key' ),
			'description' => '优化按文章ID获取meta数据',
		),
		'notion_meta_covering'     => array(
			'table'       => 'postmeta',
			'columns'     => array( 'meta_key', 'meta_value(191)', 'post_id', 'meta_id' ),
			'description' => '覆盖索引，避免回表查询',
		),
	);

	public static function index_exists( string $table_name, string $index_name ): bool {
		global $wpdb;
		$full_table = self::get_managed_table_name( $table_name );
		if ( $full_table === null || ! self::is_safe_identifier( $index_name ) ) {
			return false;
		}
		return ! empty( $wpdb->get_var( $wpdb->prepare( 'SHOW INDEX FROM `' . $full_table . '` WHERE Key_name = %s', $index_name ) ) );
	}

	/** @param array<int, string> $columns */
	public static function create_index( string $table_name, string $index_name, array $columns, string $description = '' ): bool {
		unset( $description );
		global $wpdb;
		$full_table = self::get_managed_table_name( $table_name );
		if ( $full_table === null || ! self::is_safe_identifier( $index_name ) || ! self::are_safe_columns( $columns ) ) {
			return false;
		}
		if ( self::index_exists( $table_name, $index_name ) ) {
			return true;
		}
		$columns_str = implode( ', ', array_map( array( self::class, 'quote_column_definition' ), $columns ) );
		try {
			return $wpdb->query( 'CREATE INDEX `' . $index_name . '` ON `' . $full_table . '` (' . $columns_str . ')' ) !== false;
		} catch ( Exception $e ) {
			return false;
		}
	}

	public static function drop_index( string $table_name, string $index_name ): bool {
		global $wpdb;
		$full_table = self::get_managed_table_name( $table_name );
		if ( $full_table === null || ! self::is_safe_identifier( $index_name ) ) {
			return false;
		}
		if ( ! self::index_exists( $table_name, $index_name ) ) {
			return true;
		}
		try {
			return $wpdb->query( 'DROP INDEX `' . $index_name . '` ON `' . $full_table . '`' ) !== false;
		} catch ( Exception $e ) {
			\NTWP\Core\Logger::error_log( "删除索引异常: {$index_name} - " . $e->getMessage(), 'Database Index Manager' );
			return false;
		}
	}

	/** @return array<string, mixed> */
	public static function create_recommended_indexes(): array {
		$stats = array(
			'total'   => count( self::RECOMMENDED_INDEXES ),
			'created' => 0,
			'skipped' => 0,
			'failed'  => 0,
			'details' => array(),
		);
		foreach ( self::RECOMMENDED_INDEXES as $name => $cfg ) {
			$existed = self::index_exists( $cfg['table'], $name );
			$ok      = self::create_index( $cfg['table'], $name, $cfg['columns'], $cfg['description'] );
			$status  = $ok ? ( $existed ? 'skipped' : 'created' ) : 'failed';
			++$stats[ $status ];
			$stats['details'][ $name ] = $status;
		}
		return $stats;
	}

	/** @return array<string, mixed> */
	public static function drop_recommended_indexes(): array {
		$stats = array(
			'total'   => count( self::RECOMMENDED_INDEXES ),
			'dropped' => 0,
			'skipped' => 0,
			'failed'  => 0,
			'details' => array(),
		);
		foreach ( self::RECOMMENDED_INDEXES as $name => $cfg ) {
			if ( self::drop_index( $cfg['table'], $name ) ) {
				$status = self::index_exists( $cfg['table'], $name ) ? 'skipped' : 'dropped';
			} else {
				$status = 'failed';
			}
			++$stats[ $status ];
			$stats['details'][ $name ] = $status;
		}
		return $stats;
	}

	/** @return array<string, array<string, mixed>> */
	public static function get_index_status(): array {
		$status = array();
		foreach ( self::RECOMMENDED_INDEXES as $name => $cfg ) {
			$status[ $name ] = array(
				'exists'      => self::index_exists( $cfg['table'], $name ),
				'table'       => $cfg['table'],
				'columns'     => $cfg['columns'],
				'description' => $cfg['description'],
			);
		}
		return $status;
	}

	/** @return array<string, mixed> */
	public static function optimize_all_notion_indexes(): array {
		$start = microtime( true );
		$stats = self::create_recommended_indexes();

		$created = array_keys( array_filter( $stats['details'], fn( $s ) => $s === 'created' ) );
		$skipped = array_keys( array_filter( $stats['details'], fn( $s ) => $s === 'skipped' ) );
		$failed  = array_keys( array_filter( $stats['details'], fn( $s ) => $s === 'failed' ) );

		return array(
			'success'         => empty( $failed ),
			'total_time'      => round( microtime( true ) - $start, 3 ),
			'created_indexes' => $created,
			'skipped_indexes' => $skipped,
			'failed_indexes'  => $failed,
			'details'         => array(
				'total_recommended'    => $stats['total'],
				'successfully_created' => count( $created ),
				'already_existed'      => count( $skipped ),
				'creation_failed'      => count( $failed ),
			),
		);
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
		if ( $columns === array() ) {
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
			throw new \InvalidArgumentException( '无效的索引列定义。' );
		}
		return '`' . $m[1] . '`' . ( $m[2] ?? '' );
	}
}
