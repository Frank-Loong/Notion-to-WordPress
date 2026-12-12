<?php
declare(strict_types=1);

namespace NTWP\Utils;

use Exception;
use NTWP\Core\Logger;
use NTWP\Core\Performance_Monitor;
use NTWP\Services\Database_Config;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Database_Helper {

	public static function batch_get_posts_by_notion_ids( array $notion_ids, string $database_id = '' ): array {
		$notion_ids = array_values( array_filter( $notion_ids, fn( $id ) => is_string( $id ) && '' !== $id ) );
		if ( empty( $notion_ids ) ) {
			return array();
		}

		global $wpdb;
		$mapping      = array_fill_keys( $notion_ids, 0 );
		$placeholders = implode( ',', array_fill( 0, count( $notion_ids ), '%s' ) );
		$source_join  = '';
		$parameters   = array( '_notion_page_id' );

		if ( '' !== $database_id ) {
			$source_join = " INNER JOIN {$wpdb->postmeta} source_meta ON source_meta.post_id = pm.post_id AND source_meta.meta_key = %s AND source_meta.meta_value = %s ";
			$parameters  = array( Database_Config::META_DATABASE_ID, $database_id, '_notion_page_id' );
		}

		$results = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT pm.meta_value as notion_id, pm.post_id
				FROM {$wpdb->postmeta} pm
				INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
				{$source_join}
				WHERE pm.meta_key = %s
				AND pm.meta_value IN ($placeholders)
				AND p.post_status != 'trash'",
				...array_merge( $parameters, $notion_ids )
			)
		);

		if ( $results ) {
			foreach ( $results as $row ) {
				$mapping[ $row->notion_id ] = intval( $row->post_id );
			}
		}
		return $mapping;
	}

	public static function batch_get_sync_times( array $notion_ids, string $database_id = '' ): array {
		$notion_ids = array_values( array_filter( $notion_ids, fn( $id ) => is_string( $id ) && '' !== $id ) );
		if ( empty( $notion_ids ) ) {
			return array();
		}

		global $wpdb;
		$mapping      = array_fill_keys( $notion_ids, null );
		$placeholders = implode( ',', array_fill( 0, count( $notion_ids ), '%s' ) );
		$source_join  = '';
		$parameters   = array( '_notion_page_id' );

		if ( '' !== $database_id ) {
			$source_join = " INNER JOIN {$wpdb->postmeta} source_meta ON source_meta.post_id = p1.post_id AND source_meta.meta_key = %s AND source_meta.meta_value = %s ";
			$parameters  = array( Database_Config::META_DATABASE_ID, $database_id, '_notion_page_id' );
		}

		$results = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT p1.meta_value as notion_id, p2.meta_value as sync_time, p3.meta_value as content_hash
				FROM {$wpdb->postmeta} p1
				{$source_join}
				LEFT JOIN {$wpdb->postmeta} p2 ON p1.post_id = p2.post_id AND p2.meta_key = '_notion_last_sync_time'
				LEFT JOIN {$wpdb->postmeta} p3 ON p1.post_id = p3.post_id AND p3.meta_key = '_notion_content_hash'
				WHERE p1.meta_key = %s
				AND p1.meta_value IN ({$placeholders})",
				...array_merge( $parameters, $notion_ids )
			)
		);

		if ( $results ) {
			foreach ( $results as $row ) {
				$mapping[ $row->notion_id ] = array(
					'sync_time'    => $row->sync_time,
					'content_hash' => $row->content_hash ?? '',
				);
			}
		}
		return $mapping;
	}

	public static function ultra_batch_get_sync_data( array $notion_ids ): array {
		if ( empty( $notion_ids ) ) {
			return array();
		}
		if ( count( $notion_ids ) < 100 ) {
			return self::batch_get_sync_times( $notion_ids );
		}

		global $wpdb;
		$start_time   = microtime( true );
		$start_memory = memory_get_usage( true );
		$mapping      = array_fill_keys( $notion_ids, null );
		$temp_table   = $wpdb->prefix . 'temp_notion_sync_' . uniqid();

		try {
			if ( false === $wpdb->query( "CREATE TEMPORARY TABLE {$temp_table} (notion_id VARCHAR(255) NOT NULL, INDEX idx_notion_id (notion_id)) ENGINE=MEMORY" ) ) {
				throw new Exception( 'Failed to create temporary table: ' . $wpdb->last_error );
			}

			$insert_values = array_map( fn( $id ) => $wpdb->prepare( '(%s)', $id ), $notion_ids );
			foreach ( array_chunk( $insert_values, 500 ) as $batch ) {
				if ( false === $wpdb->query( "INSERT INTO {$temp_table} (notion_id) VALUES " . implode( ',', $batch ) ) ) {
					throw new Exception( 'Failed to insert into temporary table: ' . $wpdb->last_error );
				}
			}

			$results = $wpdb->get_results(
				"SELECT t.notion_id, p1.post_id, p2.meta_value as sync_time, p3.meta_value as content_hash, p4.meta_value as properties
				FROM {$temp_table} t
				LEFT JOIN {$wpdb->postmeta} p1 ON t.notion_id = p1.meta_value AND p1.meta_key = '_notion_page_id'
				LEFT JOIN {$wpdb->postmeta} p2 ON p1.post_id = p2.post_id AND p2.meta_key = '_notion_last_sync_time'
				LEFT JOIN {$wpdb->postmeta} p3 ON p1.post_id = p3.post_id AND p3.meta_key = '_notion_content_hash'
				LEFT JOIN {$wpdb->postmeta} p4 ON p1.post_id = p4.post_id AND p4.meta_key = '_notion_properties'"
			);
			if ( $results ) {
				foreach ( $results as $row ) {
					$mapping[ $row->notion_id ] = array(
						'post_id'      => $row->post_id ? intval( $row->post_id ) : 0,
						'sync_time'    => $row->sync_time,
						'content_hash' => $row->content_hash ?? '',
						'properties'   => $row->properties ?? '',
					);
				}
			}
			$wpdb->query( "DROP TEMPORARY TABLE IF EXISTS {$temp_table}" );
		} catch ( Exception $e ) {
			$wpdb->query( "DROP TEMPORARY TABLE IF EXISTS {$temp_table}" );
			Logger::warning_log( sprintf( '临时表查询失败，回退到标准方法: %s', $e->getMessage() ), 'Database Helper' );
			return self::batch_get_sync_times( $notion_ids );
		}

		Performance_Monitor::record_custom_metric( 'ultra_batch_sync_time', microtime( true ) - $start_time );
		Performance_Monitor::record_custom_metric( 'ultra_batch_sync_count', count( $notion_ids ) );
		Performance_Monitor::record_custom_metric( 'ultra_batch_memory_usage', memory_get_usage( true ) - $start_memory );
		return $mapping;
	}

	public static function batch_update_sync_status( array $sync_updates ): bool {
		if ( empty( $sync_updates ) ) {
			return true;
		}
		global $wpdb;
		$start_time    = microtime( true );
		$success_count = 0;

		try {
			$wpdb->query( 'START TRANSACTION' );
			$sync_time_cases    = array();
			$content_hash_cases = array();
			$post_ids           = array();

			foreach ( $sync_updates as $post_id => $data ) {
				$pid        = intval( $post_id );
				$post_ids[] = $pid;
				if ( isset( $data['sync_time'] ) ) {
					$sync_time_cases[] = $wpdb->prepare( 'WHEN %d THEN %s', $pid, $data['sync_time'] );
				}
				if ( isset( $data['content_hash'] ) ) {
					$content_hash_cases[] = $wpdb->prepare( 'WHEN %d THEN %s', $pid, $data['content_hash'] );
				}
			}

			$ids_list = implode( ',', $post_ids );
			foreach ( array( '_notion_last_sync_time' => $sync_time_cases, '_notion_content_hash' => $content_hash_cases ) as $key => $cases ) {
				if ( empty( $cases ) ) {
					continue;
				}
				$result = $wpdb->query(
					"UPDATE {$wpdb->postmeta} SET meta_value = CASE post_id " . implode( ' ', $cases ) . " END WHERE meta_key = '{$key}' AND post_id IN ({$ids_list})"
				);
				if ( false === $result ) {
					throw new Exception( "Failed to update {$key}: " . $wpdb->last_error );
				}
				$success_count += $result;
			}
			$wpdb->query( 'COMMIT' );
		} catch ( Exception $e ) {
			$wpdb->query( 'ROLLBACK' );
			Logger::error_log( sprintf( '批量更新同步状态失败: %s', $e->getMessage() ), 'Database Helper' );
			return false;
		}

		Performance_Monitor::record_custom_metric( 'batch_update_time', microtime( true ) - $start_time );
		Performance_Monitor::record_custom_metric( 'batch_update_success_count', $success_count );
		return true;
	}

	public static function get_optimization_suggestions(): array {
		global $wpdb;
		$suggestions = array();
		if ( empty( $wpdb->get_results( "SHOW INDEX FROM {$wpdb->postmeta} WHERE Key_name LIKE '%meta_key%'" ) ) ) {
			$suggestions[] = "建议在 {$wpdb->postmeta}.meta_key 上创建索引以提升查询性能";
		}
		if ( empty( $wpdb->get_results( "SHOW INDEX FROM {$wpdb->postmeta} WHERE Key_name LIKE '%meta_key_value%'" ) ) ) {
			$suggestions[] = '建议创建 (meta_key, meta_value) 复合索引以优化批量查询';
		}
		return $suggestions;
	}

	public static function get_index_status(): array {
		global $wpdb;
		$status = array(
			'meta_key_index'  => false,
			'composite_index' => false,
			'total_indexes'   => 0,
			'table_size'      => 0,
			'recommendations' => array(),
		);
		try {
			$all_indexes = $wpdb->get_results( "SHOW INDEX FROM {$wpdb->postmeta}" );
			if ( is_array( $all_indexes ) ) {
				$status['total_indexes'] = count( $all_indexes );
				foreach ( $all_indexes as $index ) {
					if ( false !== strpos( $index->Key_name, 'meta_key' ) && 1 == $index->Seq_in_index && 'meta_key' === $index->Column_name ) {
						if ( isset( $all_indexes[1] ) && 'meta_value' === $all_indexes[1]->Column_name ) {
							$status['composite_index'] = true;
						} else {
							$status['meta_key_index'] = true;
						}
					}
				}
			}
			$table_status = $wpdb->get_row( "SHOW TABLE STATUS LIKE '{$wpdb->postmeta}'" );
			if ( $table_status ) {
				$status['table_size'] = $table_status->Data_length + $table_status->Index_length;
			}
			if ( ! $status['meta_key_index'] && ! $status['composite_index'] ) {
				$status['recommendations'] = array( '建议创建meta_key索引以提升查询性能', '建议创建复合索引以优化批量查询' );
			}
		} catch ( Exception $e ) {
			Logger::error_log( '获取索引状态失败: ' . $e->getMessage(), 'Database Index Optimizer' );
		}
		return $status;
	}

	public static function remove_performance_indexes(): array {
		$results = array( 'success' => true, 'removed_indexes' => array(), 'errors' => array() );
		try {
			foreach ( array( 'idx_notion_meta_key', 'idx_notion_meta_key_value' ) as $index_name ) {
				if ( Database_Index_Manager::drop_index( 'postmeta', $index_name ) ) {
					$results['removed_indexes'][] = $index_name;
				} else {
					$results['errors'][] = $index_name . '索引删除失败';
					$results['success']  = false;
				}
			}
			if ( $results['success'] ) {
				Logger::info_log( '成功删除性能优化索引', 'Database Index Optimizer' );
			}
		} catch ( Exception $e ) {
			$results['success']  = false;
			$results['errors'][] = $e->getMessage();
			Logger::error_log( '删除索引失败: ' . $e->getMessage(), 'Database Index Optimizer' );
		}
		return $results;
	}

	public static function get_notion_specific_optimization_suggestions(): array {
		global $wpdb;
		$suggestions        = array();
		$performance_impact = array();
		$checks             = array(
			'notion_page_id' => array( 'notion_meta_page_id', 50, '🔥 高优先级：创建 _notion_page_id 专用索引，预计提升50%查询速度' ),
			'sync_time'      => array( 'notion_meta_sync_time', 40, '🔥 高优先级：创建同步时间复合索引，预计提升40%批量查询速度' ),
			'covering'       => array( 'notion_meta_covering', 25, '⚡ 中优先级：创建覆盖索引，避免回表查询，预计提升25%性能' ),
		);
		foreach ( $checks as $key => list( $index_name, $impact, $msg ) ) {
			if ( empty( $wpdb->get_results( "SHOW INDEX FROM {$wpdb->postmeta} WHERE Key_name = '{$index_name}'" ) ) ) {
				$suggestions[]              = $msg;
				$performance_impact[ $key ] = $impact;
			}
		}
		$total_impact = array_sum( $performance_impact );
		if ( $total_impact > 0 ) {
			$suggestions[] = '📈 总体预期性能提升：' . min( $total_impact, 100 ) . '%';
		}
		return array(
			'suggestions'                => $suggestions,
			'performance_impact'         => $performance_impact,
			'total_expected_improvement' => min( $total_impact, 100 ),
		);
	}
}
