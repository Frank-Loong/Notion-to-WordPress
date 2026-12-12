<?php
declare(strict_types=1);

namespace NTWP\Handlers;

use Exception;
use NTWP\Core\Logger;
use NTWP\Core\Performance_Monitor;
use NTWP\Core\Progress_Tracker;
use NTWP\Core\Security;
use NTWP\Services\API;
use NTWP\Services\Content_Converter;
use NTWP\Services\Database_Config;
use NTWP\Services\Image_Processor;
use NTWP\Services\Incremental_Detector;
use NTWP\Services\Metadata_Extractor;
use NTWP\Services\Sync_Manager;
use NTWP\Utils\Database_Helper;
use NTWP\Utils\Database_Index_Manager;
use Throwable;
use WP_Error;

/**
 * Notion 导入协调器类
 *
 * @since      1.0.9
 * @version    2.0.0-beta.2
 * @package    Notion_To_WordPress
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Import_Coordinator {

	private array $child_page_ids = array();
	private array $child_parent_posts = array();
	private array $active_page_imports = array();
	private array $synced_child_pages = array();

	public API $notion_api;
	private string $database_id;
	private array $field_mapping;
	private array $custom_field_mappings = array();
	private ?string $task_id = null;
	private ?Progress_Tracker $progress_tracker = null;

	public function __construct( API $notion_api, string $database_id, array $field_mapping = array() ) {
		$this->notion_api    = $notion_api;
		$this->database_id   = $database_id;
		$this->field_mapping = $field_mapping;
	}

	public function set_custom_field_mappings( array $mappings ): void {
		$this->custom_field_mappings = $mappings;
	}

	public function setProgressTracker( string $task_id, Progress_Tracker $progress_tracker ): void {
		$this->task_id          = $task_id;
		$this->progress_tracker = $progress_tracker;
	}

	public function get_page_data( string $page_id ): array {
		return $this->notion_api->get_page( $page_id );
	}

	public function get_database_id(): string {
		return $this->database_id;
	}

	public function get_notion_api(): API {
		return $this->notion_api;
	}

	private function sync_child_pages( string $page_id, int $parent_post_id, bool $force ): bool {
		$children = $this->child_page_ids[ $page_id ] ?? get_post_meta( $parent_post_id, '_notion_child_page_ids', true );
		$children = is_array( $children ) ? $children : array();
		foreach ( $children as $child_id ) {
			if ( isset( $this->synced_child_pages[ $child_id ] ) ) {
				continue;
			}
			$child = $this->notion_api->get_page( $child_id );
			if ( ! empty( $child['archived'] ) || ! empty( $child['in_trash'] ) ) {
				$child_post = Integrator::get_post_by_notion_id( $child_id, $this->database_id );
				if ( $child_post > 0 ) {
					wp_trash_post( $child_post );
				}
				continue;
			}
			$this->child_parent_posts[ $child_id ] = $parent_post_id;
			try {
				if ( $this->import_notion_page( $child, $force ) === false ) {
					return false;
				}
				$this->synced_child_pages[ $child_id ] = true;
			} finally {
				unset( $this->child_parent_posts[ $child_id ] );
			}
		}
		update_post_meta( $parent_post_id, '_notion_child_page_ids', $children );
		return true;
	}

	private function sync_known_child_pages( array &$stats, bool $force ): void {
		if ( ! function_exists( 'get_posts' ) ) {
			return;
		}
		$posts = get_posts(
			array(
				'post_type'      => 'any',
				'post_status'    => array( 'publish', 'draft', 'private', 'pending', 'trash' ),
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'meta_query'     => array(
					array( 'key' => '_notion_parent_post_id', 'compare' => 'EXISTS' ),
					array( 'key' => Database_Config::META_DATABASE_ID, 'value' => $this->database_id ),
				),
			)
		);
		foreach ( $posts as $post_id ) {
			$child_id = (string) get_post_meta( $post_id, '_notion_page_id', true );
			if ( $child_id === '' || isset( $this->synced_child_pages[ $child_id ] ) ) {
				continue;
			}
			try {
				$page = $this->notion_api->get_page( $child_id );
				if ( ! empty( $page['archived'] ) || ! empty( $page['in_trash'] ) ) {
					if ( get_post_status( $post_id ) !== 'trash' ) {
						wp_trash_post( $post_id );
					}
					continue;
				}
				$this->child_parent_posts[ $child_id ] = (int) get_post_meta( $post_id, '_notion_parent_post_id', true );
				$result                                = $this->import_notion_page( $page, $force || get_post_status( $post_id ) === 'trash' );
				if ( $result === false ) {
					++$stats['failed'];
				} elseif ( $result !== 'skipped' ) {
					++$stats['updated'];
				}
			} catch ( Exception $error ) {
				++$stats['failed'];
				Logger::warning_log( '子页面同步失败，保留本地内容。', 'Child Page' );
			} finally {
				unset( $this->child_parent_posts[ $child_id ] );
			}
		}
	}

	/**
	 * 导入单个 Notion 页面
	 *
	 * @return bool|string 成功返回 true，失败返回 false，跳过返回 'skipped'
	 */
	public function import_notion_page( array $page, $force_refresh = false ) {
		if ( empty( $page ) || ! isset( $page['id'] ) ) {
			Logger::error_log( '页面数据为空或缺少ID', 'Page Import' );
			return false;
		}

		$page_id = $page['id'];
		if ( isset( $this->active_page_imports[ $page_id ] ) || count( $this->active_page_imports ) >= 32 ) {
			return false;
		}

		$validation = Security::validate_notion_page_id( $page_id );
		if ( ! $validation['is_valid'] ) {
			Logger::error_log( 'Page ID验证失败: ' . $validation['error_message'] . ' (ID: ' . $page_id . ')', 'Page Import' );
			return false;
		}

		$page_title = $page['properties']['title']['title'][0]['plain_text'] ?? $page['properties']['Name']['title'][0]['plain_text'] ?? '未知页面';

		try {
			$this->active_page_imports[ $page_id ] = true;
			$this->updatePageProgress( 'processing', "正在处理页面: {$page_title}" );

			$parent_post_id = $this->child_parent_posts[ $page_id ] ?? 0;
			if ( ! $force_refresh ) {
				$existing_post_id = Database_Helper::batch_get_posts_by_notion_ids( array( $page_id ), $this->database_id )[ $page_id ] ?? 0;
				if ( $existing_post_id > 0 && $parent_post_id > 0 ) {
					$parent          = get_post( $parent_post_id );
					$expected_status = $parent && $parent->post_status === 'publish' ? 'publish' : 'draft';
					$expected_parent = $parent && $parent->post_type === 'page' ? $parent_post_id : 0;
					$existing        = get_post( $existing_post_id );
					if ( $existing && ( $existing->post_status !== $expected_status || (int) $existing->post_parent !== $expected_parent ) ) {
						$force_refresh = true;
					}
				}
				if ( $existing_post_id > 0 && ! $force_refresh && Incremental_Detector::should_skip_sync( $page, $existing_post_id ) ) {
					$this->updatePageProgress( 'processing', "页面无变化，跳过: {$page_title}" );
					return $this->sync_child_pages( $page_id, $existing_post_id, false ) ? 'skipped' : false;
				}
			}

			$metadata = Metadata_Extractor::extract_page_metadata( $page, $this->field_mapping, $this->custom_field_mappings );
			if ( $parent_post_id > 0 ) {
				$parent                = get_post( $parent_post_id );
				$metadata['post_type'] = 'page';
				$metadata['status']    = $parent && $parent->post_status === 'publish' ? 'publish' : 'draft';
			}
			if ( empty( $metadata['title'] ) ) {
				$metadata['title'] = sprintf( 'Untitled Page %s', substr( $page_id, -8 ) );
			}
			$page_title = $metadata['title'];

			$this->updatePageProgress( 'processing', "正在获取页面内容: {$page_title}" );
			$content = $this->coordinate_content_processing( $page_id );
			if ( $content === false ) {
				return false;
			}
			if ( $parent_post_id > 0 && get_post_status( $parent_post_id ) === 'publish' ) {
				$content = '<nav class="notion-parent-page"><a href="' . esc_url( get_permalink( $parent_post_id ) ) . '">' . esc_html( get_the_title( $parent_post_id ) ) . '</a></nav>' . $content;
			}

			$this->updatePageProgress( 'processing', "正在保存到WordPress: {$page_title}" );
			$post_id = $this->coordinate_wordpress_integration( $metadata, $content, $page_id );
			if ( is_wp_error( $post_id ) ) {
				return false;
			}
			if ( $parent_post_id > 0 ) {
				update_post_meta( $post_id, '_notion_parent_post_id', $parent_post_id );
				$parent = get_post( $parent_post_id );
				wp_update_post(
					array(
						'ID'          => $post_id,
						'post_parent' => $parent && $parent->post_type === 'page' ? $parent_post_id : 0,
					)
				);
			}
			if ( ! $this->sync_child_pages( $page_id, (int) $post_id, (bool) $force_refresh ) ) {
				return false;
			}
			if ( count( $this->active_page_imports ) === 1 ) {
				Integrator::process_delayed_link_conversion();
			}

			if ( ! empty( $page['last_edited_time'] ) ) {
				Sync_Manager::update_page_sync_time( $page_id, $page['last_edited_time'], $this->database_id );
			}
			Incremental_Detector::update_sync_hashes( $page, (int) $post_id );
			$this->updatePageProgress( 'processing', "页面处理完成: {$page_title}" );
			return true;
		} catch ( Exception $e ) {
			Logger::error_log( '页面导入异常: ' . $e->getMessage(), 'Page Import' );
			return false;
		} finally {
			unset( $this->active_page_imports[ $page_id ] );
		}
	}

	/**
	 * 导入数据库所有页面
	 *
	 * @return array|WP_Error
	 */
	public function import_pages( $check_deletions = true, $incremental = true, $force_refresh = false ) {
		try {
			$import_start_time   = microtime( true );
			$original_time_limit = intval( ini_get( 'max_execution_time' ) );
			$optimal_time_limit  = $this->calculate_optimal_timeout( (bool) $incremental );
			if ( $original_time_limit < $optimal_time_limit ) {
				set_time_limit( $optimal_time_limit );
			}

			$this->updateProgressStatus( 'fetching' );
			$this->updateProgress(
				array(
					'total'      => 0,
					'processed'  => 0,
					'percentage' => 0,
					'status'     => 'fetching',
					'message'    => '正在获取页面列表...',
				)
			);

			// 在查询之前记录游标，避免导入期间的新修改被跳过。
			$sync_cursor_candidate = current_time( 'mysql' );
			$pages                 = ( $incremental && ! $force_refresh )
				? $this->get_changed_pages_only( $this->get_last_sync_timestamp() )
				: $this->notion_api->get_database_pages( $this->database_id );

			$stats = array(
				'total'       => count( $pages ),
				'imported'    => 0,
				'updated'     => 0,
				'failed'      => 0,
				'deleted'     => 0,
				'skipped'     => 0,
				'created'     => 0,
				'errors'      => 0,
				'interrupted' => false,
			);

			$this->updateProgressStatus( 'processing' );
			$this->updateProgress(
				array(
					'total'      => $stats['total'],
					'processed'  => 0,
					'percentage' => 0,
					'status'     => 'processing',
					'message'    => sprintf( '准备处理 %d 个页面...', $stats['total'] ),
				)
			);

			// 删除检测必须使用完整页面清单，避免未变更页面被误删。
			if ( $check_deletions ) {
				$pages_for_deletion = ( $incremental && ! $force_refresh )
					? $this->notion_api->get_database_pages( $this->database_id )
					: $pages;
				try {
					$stats['deleted'] = $this->cleanup_deleted_pages( $pages_for_deletion );
				} catch ( Exception $e ) {
					Logger::error_log( '删除检测失败: ' . $e->getMessage(), 'Pages Import' );
					++$stats['errors'];
				}
			}

			if ( $incremental && ! $force_refresh && count( $pages ) > 50 ) {
				$pages          = Sync_Manager::filter_pages_for_incremental_sync( $pages );
				$stats['total'] = count( $pages );
			}

			if ( empty( $pages ) ) {
				$this->sync_known_child_pages( $stats, (bool) $force_refresh );
				if ( empty( $stats['failed'] ) ) {
					Database_Config::mark_database_sync_completed( $this->database_id, $sync_cursor_candidate );
				}
				return $stats;
			}

			$options             = get_option( 'notion_to_wordpress_options', array() );
			$performance_mode    = ! empty( $options['enable_performance_mode'] ?? 1 );
			$super_batch_enabled = ! empty( $options['enable_super_batch_sync'] );

			if ( $performance_mode && $super_batch_enabled && count( $pages ) >= 10 ) {
				$this->updateProgressStatus( 'batch_processing' );
				$batch_stats      = Sync_Manager::super_batch_sync( $pages, $this->notion_api, $this->database_id );
				$stats['created'] += $batch_stats['created'];
				$stats['updated'] += $batch_stats['updated'];
				$stats['skipped'] += $batch_stats['skipped'];
				$stats['errors']  += $batch_stats['errors'];
				$this->updateProgress(
					array(
						'total'      => count( $pages ),
						'processed'  => count( $pages ),
						'percentage' => 100,
						'status'     => 'batch_processing',
						'message'    => sprintf(
							'批量处理完成: 创建=%d, 更新=%d, 跳过=%d, 错误=%d',
							$batch_stats['created'],
							$batch_stats['updated'],
							$batch_stats['skipped'],
							$batch_stats['errors']
						),
					)
				);
			} else {
				$processed_count = 0;
				$total_pages     = count( $pages );
				foreach ( $pages as $page ) {
					$elapsed_pct = ( ( microtime( true ) - $import_start_time ) / $optimal_time_limit ) * 100;
					if ( $elapsed_pct >= 80 ) {
						$stats['interrupted'] = true;
						break;
					}

					try {
						$existing_post_id = Integrator::get_post_by_notion_id( $page['id'], $this->database_id );
						$result           = $this->import_notion_page( $page, $force_refresh );

						if ( $result === 'skipped' ) {
							++$stats['skipped'];
						} elseif ( $result ) {
							$existing_post_id ? ++$stats['updated'] : ++$stats['imported'];
						} else {
							++$stats['failed'];
						}
					} catch ( Throwable $e ) {
						Logger::error_log( '处理页面错误: ' . $e->getMessage(), 'Pages Import' );
						++$stats['failed'];
					}

					++$processed_count;
					if ( $processed_count % 10 === 0 || ( $stats['failed'] > 0 && $stats['failed'] <= 5 ) ) {
						if ( $processed_count % 10 === 0 ) {
							gc_collect_cycles();
						}
						$percentage = round( ( $processed_count / $total_pages ) * 100, 2 );
						$this->updateProgress(
							array(
								'total'      => $total_pages,
								'processed'  => $processed_count,
								'percentage' => $percentage,
								'failed'     => $stats['failed'],
								'status'     => 'processing',
								'message'    => sprintf( '已处理 %d/%d 个页面 (%s%%)', $processed_count, $total_pages, $percentage ),
							)
						);
					}
				}
			}

			$stats['performance'] = array(
				'total_time'            => microtime( true ) - $import_start_time,
				'api_calls'             => 0,
				'images_processed'      => 0,
				'concurrent_operations' => 0,
			);

			$this->sync_known_child_pages( $stats, (bool) $force_refresh );
			$stats['link_conversion'] = Integrator::process_delayed_link_conversion();

			if ( $original_time_limit !== intval( ini_get( 'max_execution_time' ) ) ) {
				set_time_limit( $original_time_limit );
			}

			if ( empty( $stats['interrupted'] ) && empty( $stats['failed'] ) && empty( $stats['errors'] ) ) {
				Database_Config::mark_database_sync_completed( $this->database_id, $sync_cursor_candidate );
			}

			$this->finalizeTaskStatus( 'completed', $stats );
			return $stats;
		} catch ( Exception $e ) {
			Logger::error_log( 'import_pages() 异常: ' . $e->getMessage(), 'Pages Import' );
			$this->finalizeTaskStatus( 'failed', array(), $e->getMessage() );
			return new WP_Error( 'import_failed', __( '导入失败: ', 'notion-to-wordpress' ) . $e->getMessage() );
		}
	}

	private function cleanup_deleted_pages( array $current_pages, int $batch_size = 1000 ): int {
		$this->ensure_database_indexes_optimized();
		$current_notion_ids = array_map(
			static fn( array $page ): string => $page['id'],
			$current_pages
		);

		global $wpdb;
		$start_time      = microtime( true );
		$batch_size      = max( 1, $batch_size );
		$last_post_id    = 0;
		$total_deleted   = 0;
		$total_processed = 0;

		do {
			$results          = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT p.ID as post_id, pm.meta_value as notion_id
					FROM {$wpdb->posts} p
					INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id
					INNER JOIN {$wpdb->postmeta} source_meta
						ON source_meta.post_id = p.ID
						AND source_meta.meta_key = %s
						AND source_meta.meta_value = %s
					WHERE pm.meta_key = '_notion_page_id'
					AND p.post_type NOT IN ('attachment', 'revision', 'nav_menu_item')
					AND p.post_status IN ('publish', 'draft', 'private', 'pending')
					AND p.ID > %d
					ORDER BY p.ID
					LIMIT %d",
					Database_Config::META_DATABASE_ID,
					$this->database_id,
					$last_post_id,
					$batch_size
				)
			);
			$batch_processed  = count( $results );
			$total_processed += $batch_processed;

			if ( $batch_processed > 0 ) {
				$total_deleted += $this->process_deletion_batch( $results, $current_notion_ids );
				$last_post_id   = (int) $results[ $batch_processed - 1 ]->post_id;
			}
		} while ( $batch_processed === $batch_size );

		$execution_time = microtime( true ) - $start_time;
		Performance_Monitor::record_custom_metric( 'deletion_detection_time', $execution_time );
		Performance_Monitor::record_custom_metric( 'deletion_detection_processed', $total_processed );
		Performance_Monitor::record_custom_metric( 'deletion_detection_deleted', $total_deleted );

		return $total_deleted;
	}

	private function process_deletion_batch( array $batch_results, array $current_notion_ids ): int {
		$batch_deleted   = 0;
		$notion_ids_hash = array_flip(
			array_map(
				static fn( string $id ): string => strtolower( str_replace( '-', '', $id ) ),
				$current_notion_ids
			)
		);

		foreach ( $batch_results as $row ) {
			$normalized = strtolower( str_replace( '-', '', $row->notion_id ) );
			if ( ! isset( $notion_ids_hash[ $normalized ] ) && $this->should_delete_post( (int) $row->post_id, $row->notion_id ) ) {
				if ( wp_trash_post( $row->post_id ) ) {
					++$batch_deleted;
				}
			}
		}

		return $batch_deleted;
	}

	private function should_delete_post( int $post_id, string $notion_id ): bool {
		if ( get_post_meta( $post_id, '_notion_protect_from_deletion', true ) === 'yes' ) {
			return false;
		}

		// 查询缺失可能是权限/过滤/移动，必须取得 archived/in_trash 明确证据才删除。
		try {
			$page = $this->notion_api->get_page( $notion_id );
			return ! empty( $page['archived'] ) || ! empty( $page['in_trash'] );
		} catch ( Exception $error ) {
			Logger::warning_log( '无法确认来源页面已删除，保留本地内容。', 'Deletion Guard' );
			return false;
		}
	}

	private function ensure_database_indexes_optimized(): void {
		$status = Database_Index_Manager::get_index_status();
		if ( empty( $status['notion_meta_page_id']['exists'] ) || empty( $status['notion_posts_status_type']['exists'] ) ) {
			Database_Index_Manager::create_recommended_indexes();
		}
	}

	/**
	 * @return string|false
	 */
	private function coordinate_content_processing( string $page_id ) {
		$validation = Security::validate_notion_page_id( $page_id );
		if ( ! $validation['is_valid'] ) {
			Logger::error_log( 'Content processing - Page ID验证失败: ' . $validation['error_message'] . ' (ID: ' . $page_id . ')', 'Page Import' );
			return false;
		}

		$this->updatePageProgress( 'processing', '正在从Notion获取页面内容...' );
		$blocks                           = $this->notion_api->get_page_content( $page_id );
		$this->child_page_ids[ $page_id ] = array();
		$pending                          = $blocks;
		while ( ! empty( $pending ) ) {
			$block = array_pop( $pending );
			if ( ( $block['type'] ?? '' ) === 'child_page' ) {
				$this->child_page_ids[ $page_id ][] = $block['id'];
			} else {
				$pending = array_merge( $pending, $block['children'] ?? array() );
			}
		}

		if ( empty( $blocks ) ) {
			return '';
		}

		$performance_config = get_option( 'notion_to_wordpress_performance_config', array() );
		if ( $performance_config['enable_concurrent_optimization'] ?? true ) {
			return $this->process_content_with_concurrent_optimization( $blocks );
		}
		return Security::custom_kses( Content_Converter::convert_blocks_to_html( $blocks, $this->notion_api ) );
	}

	private function process_content_with_concurrent_optimization( array $blocks ): string {
		$state_id = 'page_import_' . uniqid();
		try {
			$options             = get_option( 'notion_to_wordpress_options', array() );
			$optimal_concurrency = max( 1, min( 10, (int) ( $options['concurrent_requests'] ?? 5 ) ) );

			Image_Processor::enable_async_image_mode( $state_id );
			$raw_content = Content_Converter::convert_blocks_to_html( $blocks, $this->notion_api, $state_id );
			$processed   = Image_Processor::process_async_images( $raw_content, $state_id, $optimal_concurrency );
			return Security::custom_kses( $processed );
		} catch ( Exception $e ) {
			Logger::error_log( '并发图片处理失败，回退到传统模式: ' . $e->getMessage(), 'Page Import' );
			return Security::custom_kses( Content_Converter::convert_blocks_to_html( $blocks, $this->notion_api ) );
		} finally {
			Image_Processor::disable_async_image_mode( $state_id );
			Image_Processor::reset( $state_id );
		}
	}

	/**
	 * @return int|WP_Error
	 */
	private function coordinate_wordpress_integration( array $metadata, string $content, string $page_id ) {
		$existing_post_id = Integrator::get_post_by_notion_id( $page_id, $this->database_id );
		if ( $existing_post_id > 0 ) {
			$existing = get_post( $existing_post_id );
			if ( $existing ) {
				$metadata['post_type'] = $existing->post_type;
			}
		}

		$post_id = Integrator::create_or_update_post(
			$metadata,
			$content,
			Integrator::get_default_author_id(),
			$page_id,
			$existing_post_id,
			$this->database_id
		);
		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}

		Integrator::apply_taxonomies( (int) $post_id, $metadata );
		Integrator::apply_featured_image( (int) $post_id, $metadata );
		return $post_id;
	}

	private function get_last_sync_timestamp(): ?string {
		$options   = get_option( 'notion_to_wordpress_options', array() );
		$last_sync = Database_Config::get_last_sync_time( $options, $this->database_id );
		if ( empty( $last_sync ) || $last_sync === '0000-00-00 00:00:00' || strtotime( $last_sync ) === false ) {
			return null;
		}
		return date( 'c', strtotime( $last_sync ) );
	}

	private function get_changed_pages_only( ?string $last_sync_time ): array {
		if ( $last_sync_time === null || trim( $last_sync_time ) === '' ) {
			return $this->notion_api->get_database_pages( $this->database_id );
		}

		$formatted_time = $this->notion_api->format_timestamp_for_api( $last_sync_time );
		if ( empty( $formatted_time ) ) {
			return $this->notion_api->get_database_pages( $this->database_id );
		}

		$filter = array(
			'timestamp'        => 'last_edited_time',
			'last_edited_time' => array( 'after' => $formatted_time ),
		);
		$this->notion_api->is_valid_filter( $filter );

		try {
			return $this->notion_api->get_database_pages( $this->database_id, $filter, true );
		} catch ( Exception $e ) {
			$msg  = strtolower( $e->getMessage() );
			$code = (int) $e->getCode();
			Logger::error_log( '增量同步API过滤失败: ' . $e->getMessage(), 'Incremental Sync Error' );

			$is_transient = $code === 429 || ( $code >= 500 && $code < 600 ) || in_array( $code, array( 6, 7, 28 ), true )
				|| strpos( $msg, 'timeout' ) !== false || strpos( $msg, 'connection' ) !== false
				|| strpos( $msg, 'network' ) !== false || strpos( $msg, 'curl' ) !== false
				|| strpos( $msg, 'rate limit' ) !== false || strpos( $msg, 'too many requests' ) !== false;

			if ( $is_transient ) {
				try {
					sleep( 1 );
					return $this->notion_api->get_database_pages( $this->database_id, $filter, true );
				} catch ( Exception $retry_e ) {
					Logger::warning_log( '增量同步重试失败: ' . $retry_e->getMessage(), 'Incremental Sync Retry' );
				}
			}

			try {
				return $this->notion_api->get_database_pages( $this->database_id );
			} catch ( Exception $fallback_e ) {
				Logger::error_log( '全量获取也失败: ' . $fallback_e->getMessage(), 'Incremental Sync Critical' );
				return array();
			}
		}
	}

	private function calculate_optimal_timeout( bool $incremental ): int {
		$base_timeout = $incremental ? 300 : 600;
		$limit_str    = trim( (string) ini_get( 'memory_limit' ) );
		$unit         = strtolower( substr( $limit_str, -1 ) );
		$memory_bytes = intval( $limit_str ) * ( $unit === 'g' ? 1073741824 : ( $unit === 'm' ? 1048576 : ( $unit === 'k' ? 1024 : 1 ) ) );

		$factor = 1.0;
		if ( $memory_bytes >= 536870912 ) {
			$factor = 1.5;
		} elseif ( $memory_bytes >= 268435456 ) {
			$factor = 1.2;
		} elseif ( $memory_bytes < 134217728 ) {
			$factor = 0.8;
		}
		if ( php_sapi_name() === 'cli' ) {
			$factor *= 2.0;
		}

		return max( 300, min( 1800, intval( $base_timeout * $factor ) ) );
	}

	private function updateProgress( array $progress_data ): bool {
		if ( ! $this->progress_tracker || ! $this->task_id ) {
			return false;
		}
		try {
			return $this->progress_tracker->updateProgress( $this->task_id, $progress_data );
		} catch ( Exception $e ) {
			return false;
		}
	}

	private function updateProgressStatus( string $status ): bool {
		if ( ! $this->progress_tracker || ! $this->task_id ) {
			return false;
		}
		try {
			return $this->progress_tracker->updateStatus( $this->task_id, $status );
		} catch ( Exception $e ) {
			return false;
		}
	}

	private function updatePageProgress( string $status, string $message ): bool {
		if ( ! $this->progress_tracker || ! $this->task_id ) {
			return false;
		}
		try {
			$current_data = $this->progress_tracker->getProgress( $this->task_id );
			if ( ! $current_data ) {
				return false;
			}
			$progress = $current_data['progress'] ?? array();
			return $this->progress_tracker->updateProgress(
				$this->task_id,
				array(
					'total'      => $progress['total'] ?? 0,
					'processed'  => $progress['processed'] ?? 0,
					'percentage' => $progress['percentage'] ?? 0,
					'status'     => $status,
					'message'    => $message,
				)
			);
		} catch ( Exception $e ) {
			return false;
		}
	}

	public function finalizeTaskStatus( string $final_status, array $stats = array(), string $error_message = '' ): bool {
		if ( ! $this->progress_tracker || ! $this->task_id ) {
			return false;
		}

		try {
			$final_progress = array(
				'total'      => $stats['total'] ?? 0,
				'processed'  => $stats['total'] ?? 0,
				'percentage' => $final_status === 'completed' ? 100 : 0,
				'success'    => ( $stats['imported'] ?? 0 ) + ( $stats['updated'] ?? 0 ) + ( $stats['created'] ?? 0 ),
				'failed'     => $stats['failed'] ?? 0,
				'timing'     => array( 'endTime' => time() ),
			);

			if ( $final_status === 'failed' && ! empty( $error_message ) ) {
				$final_progress['error']   = $error_message;
				$final_progress['message'] = '同步失败: ' . $error_message;
			} elseif ( $final_status === 'completed' ) {
				$final_progress['message'] = sprintf(
					'同步完成: 总计=%d, 成功=%d, 失败=%d',
					$final_progress['total'],
					$final_progress['success'],
					$final_progress['failed']
				);
			}

			return $this->progress_tracker->updateStatus( $this->task_id, $final_status )
				&& $this->progress_tracker->updateProgress( $this->task_id, $final_progress );
		} catch ( Exception $e ) {
			Logger::error_log( sprintf( '任务状态原子性更新失败: %s', $e->getMessage() ), 'Import Coordinator' );
			return false;
		}
	}
}
