<?php
declare(strict_types=1);

namespace NTWP\Services;

use DateTime;
use Exception;
use NTWP\Core\Logger;
use NTWP\Core\Performance_Monitor;
use NTWP\Handlers\Integrator;
use NTWP\Utils\Database_Helper;
use NTWP\Utils\Helper;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Sync_Manager {

	private static int $timestamp_tolerance = 1;

	public static function filter_pages_for_incremental_sync( array $pages, string $database_id = '' ): array {
		Logger::info_log( '开始增量同步过滤，输入页面数量: ' . count( $pages ), 'Incremental Sync Debug' );
		if ( empty( $pages ) ) {
			return array();
		}

		$notion_ids   = array_column( $pages, 'id' );
		$sync_times   = Database_Helper::batch_get_sync_times( $notion_ids, $database_id );
		$post_mapping = Database_Helper::batch_get_posts_by_notion_ids( $notion_ids, $database_id );
		$changes_map  = Incremental_Detector::batch_detect_changes( $pages, $post_mapping );
		Logger::debug_log( sprintf( '增量检测结果: %d个页面有变化', count( $changes_map ) ), 'Incremental Sync' );

		$pages_to_sync = array();
		foreach ( $pages as $page ) {
			$page_id            = $page['id'];
			$notion_last_edited = $page['last_edited_time'] ?? '';
			if ( empty( $notion_last_edited ) ) {
				$pages_to_sync[] = $page;
				continue;
			}

			$sync_entry      = $sync_times[ $page_id ] ?? null;
			$local_last_sync = is_array( $sync_entry ) ? (string) ( $sync_entry['sync_time'] ?? '' ) : (string) ( $sync_entry ?? '' );
			if ( empty( $local_last_sync ) ) {
				$pages_to_sync[] = $page;
				continue;
			}

			$should_sync = ( isset( $post_mapping[ $page_id ] ) && $post_mapping[ $page_id ] > 0 )
				? ! Incremental_Detector::should_skip_sync( $page, $post_mapping[ $page_id ] )
				: self::should_sync_page( $notion_last_edited, $local_last_sync );

			if ( $should_sync ) {
				$pages_to_sync[] = $page;
			}
		}

		Logger::info_log(
			sprintf( '增量同步检测完成，总页面: %d, 需要同步: %d', count( $pages ), count( $pages_to_sync ) ),
			'Incremental Sync'
		);
		return $pages_to_sync;
	}

	private static function should_sync_page( string $notion_last_edited, string $local_last_sync ): bool {
		$notion_ts = strtotime( $notion_last_edited );
		$local_ts  = strtotime( $local_last_sync );
		if ( false === $notion_ts || false === $local_ts ) {
			Logger::error_log( "时间戳转换失败: Notion='{$notion_last_edited}', Local='{$local_last_sync}'", 'Time Comparison Error' );
			return true;
		}
		return $notion_ts > $local_ts + self::$timestamp_tolerance;
	}

	public static function update_page_sync_time( string $page_id, string $notion_last_edited, string $database_id = '' ): void {
		global $wpdb;
		$query   = '' === $database_id
			? $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_notion_page_id' AND meta_value = %s LIMIT 1", $page_id )
			: $wpdb->prepare(
				"SELECT page_meta.post_id FROM {$wpdb->postmeta} page_meta
				INNER JOIN {$wpdb->postmeta} source_meta
					ON source_meta.post_id = page_meta.post_id AND source_meta.meta_key = %s AND source_meta.meta_value = %s
				WHERE page_meta.meta_key = %s AND page_meta.meta_value = %s LIMIT 1",
				Database_Config::META_DATABASE_ID,
				$database_id,
				'_notion_page_id',
				$page_id
			);
		$post_id = (int) $wpdb->get_var( $query );
		if ( ! $post_id ) {
			return;
		}

		$wpdb->query( 'START TRANSACTION' );
		try {
			update_post_meta( $post_id, '_notion_last_sync_time', gmdate( 'Y-m-d H:i:s' ) );
			update_post_meta( $post_id, '_notion_last_edited_time', $notion_last_edited );
			$wpdb->query( 'COMMIT' );
		} catch ( Exception $e ) {
			$wpdb->query( 'ROLLBACK' );
			throw $e;
		}
		Logger::debug_log( "更新页面同步时间: {$page_id}, 编辑时间: {$notion_last_edited}", 'Incremental Sync' );
	}

	public static function super_batch_sync( array $pages, API $notion_api, string $database_id = '' ): array {
		$start_time = microtime( true );
		$stats      = array(
			'total'           => count( $pages ),
			'created'         => 0,
			'updated'         => 0,
			'skipped'         => 0,
			'errors'          => 0,
			'processing_time' => 0,
		);
		if ( empty( $pages ) ) {
			return $stats;
		}

		Performance_Monitor::start_timer( 'super_batch_sync' );
		$notion_ids       = array_column( $pages, 'id' );
		$existing_mapping = Database_Helper::batch_get_posts_by_notion_ids( $notion_ids, $database_id );
		$sync_times       = Database_Helper::batch_get_sync_times( $notion_ids, $database_id );
		$pages_to_create  = array();
		$pages_to_update  = array();

		foreach ( $pages as $page ) {
			$notion_id  = $page['id'];
			$post_id    = $existing_mapping[ $notion_id ] ?? 0;
			$sync_entry = $sync_times[ $notion_id ] ?? null;
			$last_sync  = is_array( $sync_entry ) ? (string) ( $sync_entry['sync_time'] ?? '' ) : (string) ( $sync_entry ?? '' );

			if ( 0 === $post_id ) {
				$pages_to_create[] = $page;
			} elseif ( '' === $last_sync || ( $page['last_edited_time'] ?? '' ) > $last_sync ) {
				$page['post_id']   = $post_id;
				$pages_to_update[] = $page;
			} else {
				++$stats['skipped'];
			}
		}

		if ( ! empty( $pages_to_create ) ) {
			$create_stats     = self::super_batch_create_posts( $pages_to_create, $database_id );
			$stats['created'] += $create_stats['success'];
			$stats['errors']  += $create_stats['errors'];
		}
		if ( ! empty( $pages_to_update ) ) {
			$update_stats     = self::super_batch_update_posts( $pages_to_update, $database_id );
			$stats['updated'] += $update_stats['success'];
			$stats['errors']  += $update_stats['errors'];
		}

		Performance_Monitor::end_timer( 'super_batch_sync' );
		$stats['processing_time'] = microtime( true ) - $start_time;
		return $stats;
	}

	private static function super_batch_create_posts( array $pages, string $database_id ): array {
		$stats      = array( 'success' => 0, 'errors' => 0 );
		$batch_size = Helper::get_optimal_batch_size( 'database_operations' );
		Helper::monitor_memory_usage( 'Batch Create Posts' );

		foreach ( array_chunk( $pages, $batch_size ) as $chunk_index => $chunk ) {
			$posts_data = array();
			foreach ( $chunk as $page ) {
				$posts_data[] = array(
					'post_title'  => $page['properties']['Name']['title'][0]['plain_text'] ?? 'Untitled',
					'post_status' => 'publish',
					'post_type'   => 'post',
					'meta_input'  => array(
						'_notion_page_id'                 => $page['id'],
						Database_Config::META_DATABASE_ID => $database_id,
						'_notion_last_sync'               => current_time( 'mysql' ),
					),
				);
			}
			$result           = Integrator::batch_insert_posts( $posts_data );
			$stats['success'] += count( $result['success'] );
			$stats['errors']  += count( $result['failed'] );
			if ( 0 === $chunk_index % 3 ) {
				Helper::force_garbage_collection();
			}
		}
		return $stats;
	}

	private static function super_batch_update_posts( array $pages, string $database_id ): array {
		$stats      = array( 'success' => 0, 'errors' => 0 );
		$batch_size = Helper::get_optimal_batch_size( 'database_operations' );
		Helper::monitor_memory_usage( 'Batch Update Posts' );

		foreach ( array_chunk( $pages, $batch_size ) as $chunk_index => $chunk ) {
			$meta_updates = array();
			foreach ( $chunk as $page ) {
				$post_id = $page['post_id'];
				try {
					wp_update_post(
						array(
							'ID'         => $post_id,
							'post_title' => $page['properties']['Name']['title'][0]['plain_text'] ?? 'Untitled',
						)
					);
					$meta_updates[ $post_id ] = array(
						'_notion_last_sync'               => current_time( 'mysql' ),
						Database_Config::META_DATABASE_ID => $database_id,
					);
					++$stats['success'];
				} catch ( Exception $e ) {
					++$stats['errors'];
					Logger::error_log( "更新文章失败 (ID: {$post_id}): " . $e->getMessage(), 'Batch Update' );
				}
			}
			if ( ! empty( $meta_updates ) ) {
				Integrator::batch_update_post_meta( $meta_updates );
			}
			if ( 0 === $chunk_index % 3 ) {
				Helper::force_garbage_collection();
			}
		}
		return $stats;
	}

	public static function api_filtered_incremental_sync( string $database_id, $notion_api, array $sync_options = array() ): array {
		$stats = array(
			'total_pages'     => 0,
			'filtered_pages'  => 0,
			'bandwidth_saved' => 0,
			'processing_time' => 0,
			'method_used'     => 'api_filtered',
			'success'         => true,
		);

		$start_time   = microtime( true );
		$start_memory = memory_get_usage( true );
		Performance_Monitor::start_timer( 'api_filtered_sync' );

		try {
			$last_sync_time = get_option( "notion_last_sync_time_{$database_id}", '' );
			if ( empty( $last_sync_time ) ) {
				$last_sync_time = ( new DateTime() )->modify( '-24 hours' )->format( 'c' );
			}

			$additional_filters = array();
			if ( ! empty( $sync_options['exclude_archived'] ) ) {
				$additional_filters[] = array( 'property' => 'Status', 'select' => array( 'does_not_equal' => 'Archived' ) );
			}
			if ( ! empty( $sync_options['custom_filters'] ) && is_array( $sync_options['custom_filters'] ) ) {
				$additional_filters = array_merge( $additional_filters, $sync_options['custom_filters'] );
			}

			$full_pages = array();
			if ( ! empty( $sync_options['compare_bandwidth'] ) ) {
				$full_start               = microtime( true );
				$full_pages               = $notion_api->get_database_pages( $database_id, array(), false );
				$stats['full_fetch_time'] = microtime( true ) - $full_start;
				$stats['total_pages']     = count( $full_pages );
			}

			$fetch_result = $notion_api->smart_incremental_fetch_enhanced( $database_id, $last_sync_time, $additional_filters, true );
			if ( ! $fetch_result->is_success() ) {
				$stats['success'] = false;
				$stats['error']   = $fetch_result->error_message ?? '增量页面查询失败';
				return $stats;
			}

			$filtered_pages          = is_array( $fetch_result->data ) ? $fetch_result->data : array();
			$stats['filtered_pages'] = count( $filtered_pages );

			if ( ! empty( $full_pages ) ) {
				$full_size                          = strlen( serialize( $full_pages ) );
				$filtered_size                      = strlen( serialize( $filtered_pages ) );
				$stats['bandwidth_saved']           = max( 0, $full_size - $filtered_size );
				$stats['bandwidth_save_percentage'] = $full_size > 0 ? round( ( $stats['bandwidth_saved'] / $full_size ) * 100, 1 ) : 0;
			}

			if ( ! empty( $filtered_pages ) ) {
				$notion_ids   = array_column( $filtered_pages, 'id' );
				$post_mapping = Database_Helper::batch_get_posts_by_notion_ids( $notion_ids, $database_id );
				$sync_updates = array();
				foreach ( $filtered_pages as $page ) {
					$post_id = $post_mapping[ $page['id'] ] ?? 0;
					if ( $post_id > 0 ) {
						$sync_updates[ $post_id ] = array(
							'sync_time'    => current_time( 'mysql' ),
							'content_hash' => md5( serialize( $page ) ),
						);
					}
				}
				if ( ! empty( $sync_updates ) ) {
					$stats['success'] = Database_Helper::batch_update_sync_status( $sync_updates );
				}
				update_option( "notion_last_sync_time_{$database_id}", current_time( 'c' ) );
			}
		} catch ( Exception $e ) {
			$stats['success'] = false;
			$stats['error']   = $e->getMessage();
			Logger::error_log( sprintf( 'API过滤同步失败: %s', $e->getMessage() ), 'API Filtered Sync' );
		}

		$stats['processing_time'] = microtime( true ) - $start_time;
		$stats['memory_used']     = memory_get_usage( true ) - $start_memory;
		Performance_Monitor::end_timer( 'api_filtered_sync' );
		Performance_Monitor::record_custom_metric( 'api_filtered_sync_time', $stats['processing_time'] );
		Performance_Monitor::record_custom_metric( 'api_filtered_pages', $stats['filtered_pages'] );

		return $stats;
	}
}
