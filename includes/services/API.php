<?php
declare(strict_types=1);

namespace NTWP\Services;

use DateTime;
use DateTimeZone;
use Exception;
use NTWP\Core\Logger;
use NTWP\Core\Security;
use NTWP\Utils\API_Result;
use NTWP\Utils\Concurrent_Network_Manager;
use NTWP\Utils\Smart_Cache;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class API {

	private string $api_key;
	private string $api_base = 'https://api.notion.com/v1/';

	private static array $cache_strategies = array(
		'users/me'          => array( 'ttl' => 3600, 'real_time' => false, 'type' => 'user_info' ),
		'databases/'        => array( 'ttl' => 1800, 'real_time' => false, 'type' => 'database_structure' ),
		'pages/'            => array( 'ttl' => 300,  'real_time' => true,  'type' => 'page_content' ),
		'blocks/'           => array( 'ttl' => 180,  'real_time' => true,  'type' => 'block_content' ),
		'databases/*/query' => array( 'ttl' => 60,   'real_time' => true,  'type' => 'query_results' ),
	);

	public function __construct( string $api_key ) {
		if ( '' === trim( $api_key ) ) {
			$api_key = '';
		} elseif ( ! Security::validate_notion_api_key( $api_key )['is_valid'] ) {
			$api_key = '';
			Logger::warning_log( 'Notion API Key 尚未配置或格式无效，插件以未配置状态启动。', 'API Configuration' );
		}

		$this->api_key = $api_key;
		get_option( 'notion_to_wordpress_options', array() );

		if ( ! defined( 'NOTION_PERFORMANCE_MODE' ) ) {
			define( 'NOTION_PERFORMANCE_MODE', true );
		}
	}

	public function is_api_key_set(): bool {
		return ! empty( $this->api_key );
	}

	private function get_cache_strategy( string $endpoint, string $method = 'GET' ): ?array {
		if ( 'GET' !== $method ) {
			return null;
		}
		foreach ( self::$cache_strategies as $pattern => $strategy ) {
			$regex = '/^' . str_replace( '\*', '.*', preg_quote( $pattern, '/' ) ) . '/';
			if ( 1 === preg_match( $regex, $endpoint ) ) {
				return $strategy;
			}
		}
		return null;
	}

	public function get_database_view_snapshot( string $database_id ): array {
		$options = get_option( 'notion_to_wordpress_options', array() );
		$key     = strtolower( str_replace( '-', '', $database_id ) );
		$view_id = $options['embedded_database_view_ids'][ $key ] ?? '';
		if ( '' === $view_id ) {
			$views   = $this->send_request( 'views?database_id=' . rawurlencode( $database_id ) );
			$view_id = $views['results'][0]['id'] ?? '';
		}
		if ( '' === $view_id ) {
			return array();
		}

		$view      = $this->send_request( 'views/' . rawurlencode( $view_id ) );
		$parent_id = strtolower( str_replace( '-', '', $view['parent']['database_id'] ?? '' ) );
		if ( $parent_id !== $key ) {
			throw new \RuntimeException( '所选视图不属于当前内嵌数据库。' );
		}
		$source_id = $view['data_source_id'] ?? '';
		if ( '' === $source_id ) {
			return array();
		}

		$records = array();
		$cursor  = null;
		$seen    = array();
		do {
			$data = array( 'page_size' => 100 );
			if ( ! empty( $view['filter'] ) ) {
				$data['filter'] = $view['filter'];
			}
			foreach ( ( $view['quick_filters'] ?? array() ) as $property => $condition ) {
				if ( ! empty( $condition ) ) {
					$quick_filter   = array_merge( array( 'property' => $property ), $condition );
					$data['filter'] = isset( $data['filter'] ) ? array( 'and' => array( $data['filter'], $quick_filter ) ) : $quick_filter;
				}
			}
			if ( ! empty( $view['sorts'] ) ) {
				$data['sorts'] = $view['sorts'];
			}
			if ( null !== $cursor ) {
				$data['start_cursor'] = $cursor;
			}
			$page    = $this->send_request( 'data_sources/' . rawurlencode( $source_id ) . '/query', 'POST', $data );
			$records = array_merge( $records, $page['results'] ?? array() );
			$cursor  = ! empty( $page['has_more'] ) ? ( $page['next_cursor'] ?? null ) : null;
			if ( null !== $cursor ) {
				if ( isset( $seen[ $cursor ] ) ) {
					throw new \RuntimeException( 'Notion 视图分页游标重复，已中止以避免内容不完整。' );
				}
				$seen[ $cursor ] = true;
			} elseif ( ! empty( $page['has_more'] ) ) {
				throw new \RuntimeException( 'Notion 视图分页缺少下一页游标。' );
			}
		} while ( null !== $cursor );

		return array( 'view' => $view, 'records' => $records );
	}

	/**
	 * @param array<string, mixed> $data
	 * @return array<string, mixed>
	 * @throws Exception
	 */
	public function send_request( string $endpoint, string $method = 'GET', array $data = array() ): array {
		if ( ! $this->is_api_key_set() ) {
			throw new \InvalidArgumentException( esc_html( __( '尚未配置有效的 Notion API Key。', 'notion-to-wordpress' ) ) );
		}

		$cache_strategy  = $this->get_cache_strategy( $endpoint, $method );
		$cache_key       = '';
		if ( $cache_strategy ) {
			$cache_key       = 'ntwp_smart_cache_full_' . $cache_strategy['type'] . '_' . md5( $endpoint . serialize( $data ) );
			$cached_response = Smart_Cache::get_tiered( $cache_strategy['type'], $cache_key );
			if ( false !== $cached_response ) {
				return $cached_response;
			}
		}

		$version = defined( 'NOTION_TO_WORDPRESS_VERSION' ) ? NOTION_TO_WORDPRESS_VERSION : '2.0.0-beta.2';
		$args    = array(
			'method'      => $method,
			'headers'     => array(
				'Authorization'  => 'Bearer ' . $this->api_key,
				'Content-Type'   => 'application/json',
				'Notion-Version' => preg_match( '#^(views(?:[/?]|$)|data_sources/)#', $endpoint ) ? '2026-03-11' : '2022-06-28',
			),
			'timeout'     => 45,
			'sslverify'   => true,
			'httpversion' => '1.1',
			'user-agent'  => 'Notion-to-WordPress/' . $version . ' (WordPress)',
			'redirection' => 5,
			'blocking'    => true,
		);
		if ( ! empty( $data ) && 'GET' !== $method ) {
			$args['body'] = json_encode( $data );
		}

		$response = null;
		$delay    = 1;
		for ( $attempt = 1; $attempt <= 3; $attempt++ ) {
			$response = wp_remote_request( $this->api_base . $endpoint, $args );
			if ( ! is_wp_error( $response ) ) {
				break;
			}
			$msg = $response->get_error_message();
			if ( $attempt < 3 && ( str_contains( $msg, 'SSL_ERROR_SYSCALL' ) || str_contains( $msg, 'SSL_connect' ) || str_contains( $msg, 'cURL error 35' ) ) ) {
				sleep( $delay );
				$delay *= 2;
				continue;
			}
			break;
		}

		if ( is_wp_error( $response ) ) {
			throw new Exception( esc_html__( 'API请求失败: ', 'notion-to-wordpress' ) . esc_html( $response->get_error_message() ) );
		}

		$response_code = wp_remote_retrieve_response_code( $response );
		if ( $response_code < 200 || $response_code >= 300 ) {
			$error_body    = json_decode( wp_remote_retrieve_body( $response ), true );
			$error_message = esc_html( (string) ( $error_body['message'] ?? wp_remote_retrieve_body( $response ) ) );
			throw new Exception( esc_html( sprintf( __( 'API错误 (%1$d): %2$s', 'notion-to-wordpress' ), (int) $response_code, $error_message ) ) );
		}

		$decoded_response = json_decode( wp_remote_retrieve_body( $response ), true ) ?: array();
		if ( $cache_strategy ) {
			Smart_Cache::set_tiered( $cache_strategy['type'], $cache_key, $decoded_response, array(), $cache_strategy['ttl'] );
		}
		return $decoded_response;
	}

	/**
	 * @param array<string, mixed> $filter
	 * @return array<string, mixed>
	 * @throws Exception
	 */
	public function get_database_pages( string $database_id, array $filter = array(), bool $with_details = false ): array {
		$cache_enabled = $this->is_api_cache_enabled() && empty( $filter ) && ! $with_details;
		$cache_key     = 'ntwp_api_dbpages_' . md5( $database_id );
		if ( $cache_enabled ) {
			$cached = get_transient( $cache_key );
			if ( is_array( $cached ) ) {
				return $cached;
			}
		}

		$options      = get_option( 'notion_to_wordpress_options', array() );
		$page_size    = min( 100, max( 1, (int) ( $options['api_page_size'] ?? 100 ) ) );
		$all_results  = array();
		$has_more     = true;
		$start_cursor = null;

		while ( $has_more ) {
			$data = array( 'page_size' => $page_size );
			if ( $this->is_valid_filter( $filter ) ) {
				$data['filter'] = $filter;
			}
			if ( $start_cursor ) {
				$data['start_cursor'] = $start_cursor;
			}

			$response = $this->send_request( 'databases/' . $database_id . '/query', 'POST', $data );
			if ( isset( $response['results'] ) ) {
				$all_results = array_merge( $all_results, $response['results'] );
			}
			$has_more     = $response['has_more'] ?? false;
			$start_cursor = $response['next_cursor'] ?? null;
		}

		if ( $with_details && ! empty( $all_results ) ) {
			$all_results = $this->enrich_pages_with_details( $all_results );
		}

		if ( $cache_enabled && ! empty( $all_results ) ) {
			set_transient( $cache_key, $all_results, $this->get_api_cache_ttl() );
		}

		return $all_results;
	}

	public function is_api_cache_enabled(): bool {
		$options = get_option( 'notion_to_wordpress_options', array() );
		return ! empty( $options['api_cache_enabled'] ) && empty( $options['webhook_enabled'] );
	}

	public function get_api_cache_ttl(): int {
		$options     = get_option( 'notion_to_wordpress_options', array() );
		$ttl_minutes = max( 1, min( 60, (int) ( $options['api_cache_ttl_minutes'] ?? 5 ) ) );
		return $ttl_minutes * MINUTE_IN_SECONDS;
	}

	public function clear_api_cache( string $database_id = '' ): void {
		if ( empty( $database_id ) ) {
			$options     = get_option( 'notion_to_wordpress_options', array() );
			$database_id = $options['notion_database_id'] ?? '';
		}
		if ( ! empty( $database_id ) ) {
			delete_transient( 'ntwp_api_dbpages_' . md5( $database_id ) );
		}
	}

	/**
	 * @return array<string, mixed>
	 * @throws Exception
	 */
	public function get_page_content( string $block_id, int $depth = 0, int $max_depth = 5 ): array {
		if ( 0 === $depth ) {
			return $this->get_page_content_batch_optimized( $block_id, $max_depth );
		}
		if ( $depth >= $max_depth ) {
			return array();
		}

		$skip_types = array( 'child_database', 'child_page', 'link_preview', 'unsupported' );
		$blocks     = $this->get_block_children( $block_id );
		foreach ( $blocks as $i => $block ) {
			if ( empty( $block['has_children'] ) || ( isset( $block['type'] ) && in_array( $block['type'], $skip_types, true ) ) ) {
				continue;
			}
			try {
				$blocks[ $i ]['children'] = $this->get_page_content( $block['id'], $depth + 1, $max_depth );
			} catch ( Exception $e ) {
				if ( false === strpos( $e->getMessage(), '404' ) ) {
					throw $e;
				}
			}
		}
		return $blocks;
	}

	private function get_page_content_batch_optimized( string $page_id, int $max_depth = 5 ): array {
		$all_blocks        = array();
		$blocks_to_process = array( $page_id => 0 );
		$processed_blocks  = array();
		$skip_types        = array( 'child_database', 'child_page', 'link_preview', 'unsupported' );
		$start_time        = microtime( true );

		while ( ! empty( $blocks_to_process ) && count( $processed_blocks ) < 1000 ) {
			if ( ( microtime( true ) - $start_time ) > 18 ) {
				Logger::warning_log( '批量内容获取超时保护触发，已处理 ' . count( $processed_blocks ) . ' 个块', 'Timeout Protection' );
				break;
			}

			$current_batch  = array();
			$current_depths = array();
			foreach ( $blocks_to_process as $block_id => $depth ) {
				if ( $depth < $max_depth && ! isset( $processed_blocks[ $block_id ] ) ) {
					$current_batch[]               = $block_id;
					$current_depths[ $block_id ]   = $depth;
					$processed_blocks[ $block_id ] = true;
				}
			}
			if ( empty( $current_batch ) ) {
				break;
			}

			try {
				$batch_results = $this->batch_get_block_children_optimized( $current_batch );
				foreach ( $batch_results as $block_id => $children ) {
					$depth = $current_depths[ $block_id ];
					if ( $block_id === $page_id ) {
						$all_blocks = $children;
					} else {
						$this->attach_children_to_parent( $all_blocks, $block_id, $children );
					}
					foreach ( $children as $child ) {
						if ( ! empty( $child['has_children'] ) && ! isset( $processed_blocks[ $child['id'] ] )
							&& ( ! isset( $child['type'] ) || ! in_array( $child['type'], $skip_types, true ) ) ) {
							$blocks_to_process[ $child['id'] ] = $depth + 1;
						}
					}
				}
			} catch ( Exception $e ) {
				Logger::warning_log( '批量获取块内容失败: ' . $e->getMessage(), 'Batch Content' );
				// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Previous exception is not output.
				throw new Exception( esc_html( '页面内容获取失败: ' . $e->getMessage() ), 0, $e );
			}

			foreach ( $current_batch as $block_id ) {
				unset( $blocks_to_process[ $block_id ] );
			}
		}
		return $all_blocks;
	}

	private function attach_children_to_parent( array &$blocks, string $parent_id, array $children ): void {
		foreach ( $blocks as &$block ) {
			if ( $block['id'] === $parent_id ) {
				$block['children'] = $children;
				return;
			}
			if ( isset( $block['children'] ) && is_array( $block['children'] ) ) {
				$this->attach_children_to_parent( $block['children'], $parent_id, $children );
			}
		}
	}

	private function batch_get_block_children_optimized( array $block_ids ): array {
		if ( empty( $block_ids ) ) {
			return array();
		}

		$all_results = array();
		$batches     = array_chunk( $block_ids, 5 );
		$last_index  = count( $batches ) - 1;

		foreach ( $batches as $batch_index => $batch ) {
			try {
				$all_results = array_merge( $all_results, $this->batch_get_block_children( $batch ) );
				if ( $batch_index < $last_index ) {
					usleep( 200000 );
				}
			} catch ( Exception $e ) {
				Logger::warning_log( '批次 ' . ( $batch_index + 1 ) . ' 处理失败，回退到单个处理: ' . $e->getMessage(), 'Batch Fallback' );
				foreach ( $batch as $block_id ) {
					try {
						$all_results[ $block_id ] = $this->get_block_children( $block_id );
					} catch ( Exception $fallback_error ) {
						// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Previous exception is not output.
						throw new Exception( esc_html( sprintf( '块 %s 的批量请求和单页降级请求均失败: %s', $block_id, $fallback_error->getMessage() ) ), 0, $fallback_error );
					}
				}
			}
		}
		return $all_results;
	}

	/**
	 * @return array<string, mixed>
	 * @throws Exception
	 */
	public function get_block_children( string $block_id ): array {
		$all_results  = array();
		$has_more     = true;
		$start_cursor = null;

		while ( $has_more ) {
			$endpoint = 'blocks/' . $block_id . '/children?page_size=100' . ( $start_cursor ? '&start_cursor=' . $start_cursor : '' );
			try {
				$response = $this->send_request( $endpoint, 'GET' );
				if ( isset( $response['results'] ) ) {
					$all_results = array_merge( $all_results, $response['results'] );
				}
				$has_more     = $response['has_more'] ?? false;
				$start_cursor = $response['next_cursor'] ?? null;
			} catch ( Exception $e ) {
				if ( false !== strpos( $e->getMessage(), '404' ) ) {
					break;
				}
				Logger::error_log( 'get_block_children异常: ' . $e->getMessage(), 'API Error' );
				throw $e;
			}
		}
		return $all_results;
	}

	/** @return array<string, mixed> */
	public function get_database( string $database_id ): array {
		return $this->send_request( 'databases/' . $database_id );
	}

	/** @return true|WP_Error */
	public function test_connection( string $database_id = '' ) {
		try {
			$this->send_request( 'users/me' );
			if ( ! empty( $database_id ) ) {
				$this->get_database( $database_id );
			}
			return true;
		} catch ( Exception $e ) {
			return new WP_Error( 'connection_failed', __( '连接测试失败: ', 'notion-to-wordpress' ) . $e->getMessage() );
		}
	}

	/** @return array<string, mixed> */
	public function get_page( string $page_id ): array {
		return $this->send_request( 'pages/' . $page_id );
	}

	/** @return array<string, mixed> */
	public function get_page_details( string $page_id ): array {
		try {
			return $this->get_page( $page_id );
		} catch ( Exception $e ) {
			Logger::error_log( '页面详情获取失败: ' . $page_id . ', 错误: ' . $e->getMessage(), 'Page Details' );
			return array();
		}
	}

	/**
	 * @param array<int, array<string, mixed>> $pages
	 * @return array<int, array<string, mixed>>
	 */
	private function enrich_pages_with_details( array $pages ): array {
		if ( count( $pages ) > 20 ) {
			return $pages;
		}
		$enriched     = array();
		$failed_count = 0;
		foreach ( $pages as $page ) {
			$page_id = $page['id'] ?? '';
			if ( empty( $page_id ) || $failed_count >= 5 ) {
				$enriched[] = $page;
				continue;
			}
			$details = $this->get_page_details( $page_id );
			if ( ! empty( $details ) ) {
				$enriched[] = array_merge(
					$page,
					array(
						'cover' => $details['cover'] ?? null,
						'icon'  => $details['icon'] ?? null,
						'url'   => $details['url'] ?? $page['url'] ?? null,
					)
				);
			} else {
				$enriched[] = $page;
				++$failed_count;
			}
		}
		return $enriched;
	}

	public function batch_send_requests( array $endpoints, string $method = 'GET', array $data_array = array(), int $max_retries = 2, int $base_delay = 1000 ): array {
		if ( empty( $endpoints ) ) {
			return array();
		}

		$options     = get_option( 'notion_to_wordpress_options', array() );
		$concurrency = max( 1, min( 10, (int) ( $options['concurrent_requests'] ?? 5 ) ) );
		$timeout     = $concurrency > 8 ? 45 : ( $concurrency <= 3 ? 20 : 30 );
		$manager     = new Concurrent_Network_Manager( $concurrency );

		foreach ( $endpoints as $index => $endpoint ) {
			$args = array(
				'method'  => $method,
				'headers' => array(
					'Authorization'  => 'Bearer ' . $this->api_key,
					'Content-Type'   => 'application/json',
					'Notion-Version' => '2022-06-28',
				),
				'timeout' => $timeout,
			);
			$data = $data_array[ $index ] ?? array();
			if ( ! empty( $data ) && 'GET' !== $method ) {
				$args['body'] = json_encode( $data );
			}
			$manager->add_request( $this->api_base . $endpoint, $args );
		}

		$responses = $manager->execute_with_retry( $max_retries, $base_delay );
		$results   = array();
		foreach ( $responses as $index => $response ) {
			if ( is_wp_error( $response ) ) {
				$results[ $index ] = new Exception( esc_html( sprintf( '批量请求失败 (#%d): %s', (int) $index, $response->get_error_message() ) ) );
			} else {
				$code = $response['response']['code'];
				if ( $code < 200 || $code >= 300 ) {
					$error_body        = json_decode( $response['body'], true );
					$error_message     = (string) ( $error_body['message'] ?? $response['body'] );
					$results[ $index ] = new Exception( esc_html( sprintf( 'API错误 (#%d, %d): %s', (int) $index, (int) $code, $error_message ) ) );
				} else {
					$results[ $index ] = json_decode( $response['body'], true ) ?: array();
				}
			}
		}
		return $results;
	}

	public function batch_get_block_children( array $block_ids ): array {
		if ( empty( $block_ids ) ) {
			return array();
		}

		$endpoints      = array_map( static fn( $id ) => 'blocks/' . $id . '/children', $block_ids );
		$responses      = $this->batch_send_requests( $endpoints );
		$block_contents = array();

		foreach ( $block_ids as $index => $block_id ) {
			$response = $responses[ $index ] ?? new Exception( '批量响应缺失' );
			if ( $response instanceof Exception ) {
				Logger::warning_log( "批量获取块内容失败，尝试单页降级 ({$block_id}): " . $response->getMessage(), 'Batch Blocks' );
				try {
					$block_contents[ $block_id ] = $this->get_block_children( $block_id );
					continue;
				} catch ( Exception $fallback_error ) {
					// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Previous exception is not output.
					throw new Exception( esc_html( sprintf( '块 %s 的批量请求和单页降级请求均失败: %s', $block_id, $fallback_error->getMessage() ) ), 0, $fallback_error );
				}
			}

			if ( ! array_key_exists( 'results', $response ) || ! is_array( $response['results'] ) ) {
				throw new Exception( esc_html( sprintf( '块 %s 的 API 响应缺少 results 数组', $block_id ) ) );
			}
			$block_contents[ $block_id ] = $response['results'];
		}
		return $block_contents;
	}

	public function batch_get_databases( array $database_ids ): array {
		if ( empty( $database_ids ) ) {
			return array();
		}
		$endpoints = array_map( static fn( $id ) => 'databases/' . $id, $database_ids );
		try {
			$responses = $this->batch_send_requests( $endpoints );
		} catch ( Exception $e ) {
			Logger::error_log( '批量获取数据库信息异常: ' . $e->getMessage(), 'Batch Database Info' );
			return array();
		}

		$fetched = array();
		foreach ( $responses as $index => $response ) {
			if ( ! ( $response instanceof Exception ) ) {
				$fetched[ $database_ids[ $index ] ] = $response;
			} else {
				Logger::error_log( "获取数据库信息失败 ({$database_ids[$index]}): " . $response->getMessage(), 'Batch Database Info' );
			}
		}
		return $fetched;
	}

	public function smart_incremental_fetch_enhanced( string $database_id, string $last_sync_time = '', array $additional_filters = array(), bool $with_details = false ): API_Result {
		$start_time = microtime( true );
		$filters    = $additional_filters;

		if ( '' !== $last_sync_time ) {
			$formatted = $this->format_timestamp_for_api( $last_sync_time );
			if ( '' !== $formatted ) {
				array_unshift(
					$filters,
					array(
						'timestamp'        => 'last_edited_time',
						'last_edited_time' => array( 'after' => $formatted ),
					)
				);
			}
		}

		$final_filter = count( $filters ) === 1 ? $filters[0] : ( count( $filters ) > 1 ? array( 'and' => $filters ) : array() );
		if ( ! empty( $final_filter ) && ! $this->is_valid_filter( $final_filter ) ) {
			$final_filter = array();
		}

		try {
			$pages   = $this->get_database_pages( $database_id, $final_filter, $with_details );
			$elapsed = (int) round( ( microtime( true ) - $start_time ) * 1000 );
			return API_Result::success( $pages, false, null, 0, $elapsed, array( 'database_id' => $database_id, 'filter_used' => ! empty( $final_filter ), 'page_count' => count( $pages ) ) );
		} catch ( Exception $e ) {
			$error_type = $this->classify_api_error( $e );
			$elapsed    = (int) round( ( microtime( true ) - $start_time ) * 1000 );
			if ( 'AUTH_ERROR' === $error_type ) {
				return API_Result::failure( $error_type, $e->getMessage(), 0, $elapsed );
			}

			$strategy        = ( 'FILTER_ERROR' === $error_type && isset( $final_filter['and'] ) ) ? 'SIMPLIFIED_FILTER' : 'FULL_SYNC';
			$fallback_filter = 'SIMPLIFIED_FILTER' === $strategy
				? array_values( array_filter( $final_filter['and'], static fn( $c ) => ! isset( $c['timestamp'] ) && ! isset( $c['last_edited_time'] ) ) )
				: array();
			if ( 'SIMPLIFIED_FILTER' === $strategy ) {
				$fallback_filter = count( $fallback_filter ) > 0 ? array( 'and' => $fallback_filter ) : array();
			}

			try {
				$fallback_pages = $this->get_database_pages( $database_id, $fallback_filter, $with_details );
				return API_Result::fallback_success( $fallback_pages, $strategy, 1, $elapsed, array( 'database_id' => $database_id, 'original_error' => $error_type ) );
			} catch ( Exception $fallback_exception ) {
				return API_Result::failure( $error_type, "原始错误: {$e->getMessage()}, 降级失败: {$fallback_exception->getMessage()}", 1, $elapsed );
			}
		}
	}

	private function classify_api_error( Exception $e ): string {
		$msg = strtolower( $e->getMessage() );
		if ( preg_match( '/filter.*validation|last_edited_time.*not.*exist|invalid.*timestamp|bad.*request.*filter|unsupported.*filter/i', $msg ) ) {
			return 'FILTER_ERROR';
		}
		if ( preg_match( '/\b(401|403)\b|unauthorized|forbidden|invalid.*token|expired.*token/i', $msg ) ) {
			return 'AUTH_ERROR';
		}
		if ( preg_match( '/\b429\b|rate.*limit|too.*many.*requests/i', $msg ) ) {
			return 'RATE_LIMIT_ERROR';
		}
		if ( preg_match( '/timeout|connection|curl.*error|ssl.*error|network|dns/i', $msg ) ) {
			return 'NETWORK_ERROR';
		}
		return preg_match( '/\b5\d{2}\b/', $msg ) ? 'SERVER_ERROR' : 'UNKNOWN_ERROR';
	}

	public function format_timestamp_for_api( string $timestamp ): string {
		if ( '' === trim( $timestamp ) ) {
			return '';
		}
		if ( preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(\.\d{3})?Z?$/', $timestamp ) ) {
			return rtrim( $timestamp, 'Z' ) . 'Z';
		}
		try {
			$date = new DateTime( $timestamp );
			$date->setTimezone( new DateTimeZone( 'UTC' ) );
			return $date->format( 'Y-m-d\TH:i:s\Z' );
		} catch ( Exception $e ) {
			Logger::warning_log( "时间戳格式化失败: {$timestamp} - " . $e->getMessage(), 'API Time Format' );
			return '';
		}
	}

	public function is_valid_filter( array $filter ): bool {
		if ( empty( $filter ) ) {
			return false;
		}
		$valid_keys = array(
			'and', 'or', 'title', 'rich_text', 'number', 'checkbox', 'select', 'multi_select',
			'status', 'date', 'people', 'files', 'url', 'email', 'phone_number', 'relation',
			'created_by', 'created_time', 'last_edited_by', 'last_edited_time', 'formula',
			'unique_id', 'rollup', 'timestamp', 'property',
		);
		foreach ( $filter as $key => $value ) {
			if ( in_array( $key, $valid_keys, true ) && ! empty( $value ) ) {
				return true;
			}
		}
		return false;
	}
}
