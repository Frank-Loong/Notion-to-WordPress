<?php
declare(strict_types=1);

namespace NTWP\Handlers;

use Exception;
use NTWP\Core\Logger;
use NTWP\Services\Database_Config;
use Throwable;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * Webhook 处理类
 *
 * @since      1.1.0
 * @version    2.0.0-beta.3
 * @package    Notion_To_WordPress
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Webhook {

	private Import_Coordinator $notion_pages;

	/** @var array<string, array<string, mixed>> */
	private array $prefetched_pages = array();

	public function __construct( Import_Coordinator $notion_pages ) {
		$this->notion_pages = $notion_pages;
	}

	/**
	 * 注册 REST API 路由
	 */
	public function register_routes() {
		$options = get_option( 'notion_to_wordpress_options', array() );
		if ( empty( $options['webhook_enabled'] ) || empty( $options['webhook_token'] ) ) {
			return;
		}

		register_rest_route(
			'notion-to-wordpress/v1',
			'/webhook/(?P<token>[a-zA-Z0-9]+)',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'handle_webhook' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'token' => array(
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);
	}

	/**
	 * 处理 Webhook 请求
	 */
	public function handle_webhook( WP_REST_Request $request ): WP_REST_Response {
		$this->prefetched_pages = array();

		$token_param    = (string) ( $request['token'] ?? '' );
		$options        = get_option( 'notion_to_wordpress_options', array() );
		$expected_token = (string) ( $options['webhook_token'] ?? '' );

		if ( '' === $expected_token || ! hash_equals( $expected_token, $token_param ) ) {
			Logger::warning_log( 'Webhook 拒绝：URL Token 不匹配', 'Notion Webhook' );
			return new WP_REST_Response(
				array(
					'status'  => 'error',
					'message' => __( 'Token mismatch', 'notion-to-wordpress' ),
				),
				403
			);
		}

		$body = $request->get_json_params();
		if ( ! is_array( $body ) ) {
			$body = array();
		}

		$event_type = (string) ( $body['type'] ?? ( $body['event']['type'] ?? '' ) );
		$event_id   = (string) ( $body['id'] ?? ( $body['event']['id'] ?? '' ) );
		$entity_str = (string) ( $body['entity']['type'] ?? '' ) . ':' . (string) ( $body['entity']['id'] ?? '' );
		Logger::info_log(
			sprintf( 'Webhook 收到请求: event=%s, id=%s, entity=%s', '' !== $event_type ? $event_type : '(none)', '' !== $event_id ? $event_id : '(none)', $entity_str ),
			'Notion Webhook'
		);

		if ( ! empty( $options['webhook_signature_verification'] )
			&& ! isset( $body['verification_token'] )
			&& ! isset( $body['challenge'] ) ) {
			$sig_result = $this->verify_notion_request( $request, $body );
			if ( is_wp_error( $sig_result ) ) {
				Logger::warning_log( 'Webhook 安全校验失败: ' . $sig_result->get_error_message(), 'Notion Webhook' );
				return new WP_REST_Response(
					array(
						'status'  => 'error',
						'message' => $sig_result->get_error_message(),
					),
					403
				);
			}
		}

		if ( isset( $body['verification_token'] ) && ! isset( $body['event'] ) ) {
			$verification_token = $body['verification_token'];
			update_option( 'notion_to_wordpress_last_verification_token', $verification_token, false );
			$options['webhook_verify_token'] = $verification_token;
			update_option( 'notion_to_wordpress_options', $options, false );
			Logger::info_log( 'Webhook 握手成功，已保存 verification_token', 'Notion Webhook' );
			return new WP_REST_Response( array( 'verification_token' => $verification_token ), 200 );
		}

		if ( isset( $body['challenge'] ) ) {
			Logger::info_log( 'Webhook 响应 challenge 握手请求', 'Notion Webhook' );
			return new WP_REST_Response( array( 'challenge' => $body['challenge'] ), 200 );
		}

		if ( empty( $body ) ) {
			Logger::warning_log( 'Webhook 拒绝：请求体为空或非 JSON', 'Notion Webhook' );
			return new WP_REST_Response(
				array(
					'status'  => 'error',
					'message' => __( '无效的请求体', 'notion-to-wordpress' ),
				),
				400
			);
		}

		if ( '' === $event_type ) {
			Logger::warning_log( 'Webhook 拒绝：缺少事件类型字段', 'Notion Webhook' );
			return new WP_REST_Response(
				array(
					'status'  => 'error',
					'message' => __( '缺少事件类型', 'notion-to-wordpress' ),
				),
				400
			);
		}

		if ( preg_match( '/^(page|block|database|data_source)\./', $event_type ) ) {
			Logger::info_log( '触发同步，事件类型: ' . $event_type, 'Notion Webhook' );

			$payload = array(
				'status'  => 'success',
				'message' => __( 'Webhook已接收，正在处理', 'notion-to-wordpress' ),
			);
			$finished_early = $this->finish_request_early( $payload );

			try {
				$result = $this->handle_specific_event( $event_type, $body );
				Logger::info_log( 'Webhook 处理完成: ' . $result, 'Notion Webhook' );
				if ( $finished_early ) {
					return new WP_REST_Response( $payload, 200 );
				}
				return new WP_REST_Response(
					array(
						'status'  => 'success',
						'message' => $result,
					),
					200
				);
			} catch ( Throwable $e ) {
				Logger::error_log( 'Webhook 同步失败: ' . $e->getMessage(), 'Notion Webhook' );
				if ( $finished_early ) {
					return new WP_REST_Response( $payload, 200 );
				}
				return new WP_REST_Response(
					array(
						'status'  => 'error',
						'message' => __( '同步过程中出错: ', 'notion-to-wordpress' ) . $e->getMessage(),
					),
					500
				);
			}
		}

		Logger::info_log( '忽略事件类型: ' . $event_type, 'Notion Webhook' );
		return new WP_REST_Response(
			array(
				'status'     => 'ignored',
				'event_type' => $event_type,
			),
			200
		);
	}

	/**
	 * 在 PHP-FPM 环境下提前返回单次 JSON 响应并继续后台执行同步，避免双 JSON 或连接中断终止进程。
	 */
	private function finish_request_early( array $payload ): bool {
		if ( ! function_exists( 'fastcgi_finish_request' ) || headers_sent() ) {
			return false;
		}

		if ( function_exists( 'ignore_user_abort' ) ) {
			ignore_user_abort( true );
		}

		$json = (string) wp_json_encode( $payload );
		status_header( 200 );
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Length: ' . strlen( $json ) );
		echo $json;

		while ( ob_get_level() > 0 ) {
			ob_end_flush();
		}
		flush();
		fastcgi_finish_request();

		add_filter( 'rest_pre_serve_request', '__return_true', PHP_INT_MAX );
		return true;
	}

	private function extract_page_id( array $body ): string {
		if ( ( $body['entity']['type'] ?? '' ) === 'page' && ! empty( $body['entity']['id'] ) ) {
			return (string) $body['entity']['id'];
		}
		foreach ( array(
			$body['data']['page_id'] ?? '',
			$body['event']['data']['page_id'] ?? '',
			$body['event']['data']['id'] ?? '',
			$body['event']['entity']['id'] ?? '',
			$body['page']['id'] ?? '',
			$body['block']['id'] ?? '',
		) as $candidate ) {
			if ( is_string( $candidate ) && trim( $candidate ) !== '' ) {
				return trim( $candidate );
			}
		}
		return '';
	}

	/**
	 * 将 Notion 事件类型分类为 page_deleted / page_updated / database_updated / sync。
	 */
	private function classify_event( string $event_type ): string {
		switch ( $event_type ) {
			case 'page.deleted':
				return 'page_deleted';

			case 'page.created':
			case 'page.properties_updated':
			case 'page.property_updated':
			case 'page.restored':
			case 'page.undeleted':
			case 'page.content_updated':
			case 'page.moved':
			case 'page.locked':
			case 'page.unlocked':
				return 'page_updated';

			case 'database.updated':
			case 'database.schema_updated':
			case 'database.content_updated':
			case 'database.moved':
			case 'data_source.content_updated':
			case 'data_source.schema_updated':
			case 'data_source.created':
			case 'data_source.moved':
			case 'data_source.deleted':
			case 'data_source.undeleted':
				return 'database_updated';

			default:
				return 'sync';
		}
	}

	/**
	 * 幂等性去重：事件 ID 优先，退回 object_id + last_edited_time 指纹（10 分钟窗口）。
	 */
	private function is_duplicate_event( string $event_type, array $body ): bool {
		$event_id = $body['id'] ?? ( $body['event']['id'] ?? '' );
		if ( ! empty( $event_id ) ) {
			$fingerprint = (string) $event_id;
		} else {
			$object_id   = $body['data']['id']
				?? ( $body['event']['data']['id']
				?? ( $body['entity']['id']
				?? ( $body['page']['id']
				?? ( $body['block']['id'] ?? '' ) ) ) );
			$last_edited = $body['data']['last_edited_time']
				?? ( $body['event']['data']['last_edited_time']
				?? ( $body['last_edited_time'] ?? '' ) );

			if ( empty( $object_id ) && empty( $last_edited ) ) {
				return false;
			}
			$fingerprint = $event_type . '|' . (string) $object_id . '|' . (string) $last_edited;
		}

		$key = 'ntwp_webhook_event_' . hash( 'sha256', $fingerprint );
		if ( get_transient( $key ) !== false ) {
			return true;
		}
		set_transient( $key, time(), 10 * MINUTE_IN_SECONDS );
		return false;
	}

	private function handle_specific_event( string $event_type, array $body ): string {
		if ( $this->is_duplicate_event( $event_type, $body ) ) {
			Logger::info_log( '检测到重复 Webhook 事件，已跳过: ' . $event_type, 'Notion Webhook' );
			return __( '重复事件，已跳过处理', 'notion-to-wordpress' );
		}

		$page_id = $this->extract_page_id( $body );
		if ( ! $this->select_database_context( $body, $page_id ) ) {
			Logger::warning_log( 'Webhook 已拒绝：无法确认事件来源数据库', 'Notion Webhook' );
			return __( '无法确认事件来源数据库，已跳过处理', 'notion-to-wordpress' );
		}

		$db_id = $this->notion_pages->get_database_id();
		if ( '' !== $db_id ) {
			delete_transient( 'ntwp_api_dbpages_' . md5( $db_id ) );
			$normalized_db_id = Database_Config::normalize_hex_id( $db_id );
			if ( $normalized_db_id !== $db_id ) {
				delete_transient( 'ntwp_api_dbpages_' . md5( $normalized_db_id ) );
			}
		}

		$classification = $this->classify_event( $event_type );
		Logger::info_log(
			sprintf( '处理事件: type=%s, action=%s, db=%s, page=%s', $event_type, $classification, $db_id, $page_id ),
			'Notion Webhook'
		);

		switch ( $classification ) {
			case 'page_deleted':
				return $this->handle_page_deleted( $page_id );

			case 'page_updated':
				return $this->handle_page_updated( $page_id, true );

			case 'database_updated':
				return $this->handle_database_updated();

			default:
				return $this->trigger_configured_sync( false );
		}
	}

	private function trigger_configured_sync( bool $allow_deletions ): string {
		$options             = get_option( 'notion_to_wordpress_options', array() );
		$webhook_incremental = ! empty( $options['webhook_incremental_sync'] ?? 1 );
		$check_deletions     = $allow_deletions && ! empty( $options['webhook_check_deletions'] ?? 1 );

		$this->notion_pages->import_pages( $check_deletions, $webhook_incremental );
		$sync_type = $webhook_incremental ? '增量同步' : '全量同步';
		if ( $allow_deletions ) {
			$deletion_check = $check_deletions ? '（含删除检测）' : '';
			return sprintf( __( '数据库已更新，已触发%1$s%2$s', 'notion-to-wordpress' ), $sync_type, $deletion_check );
		}
		return sprintf( __( '已触发%s', 'notion-to-wordpress' ), $sync_type );
	}

	private function handle_page_deleted( string $page_id ): string {
		if ( '' === $page_id ) {
			Logger::error_log( '页面ID为空，无法处理删除事件', 'Notion Webhook' );
			return __( '页面ID为空，无法处理删除事件', 'notion-to-wordpress' );
		}

		$post_id = $this->get_wordpress_post_by_notion_id( $page_id );
		if ( ! $post_id ) {
			Logger::info_log( '未找到对应的WordPress文章，页面ID: ' . $page_id, 'Notion Webhook' );
			return __( '未找到对应的WordPress文章', 'notion-to-wordpress' );
		}

		$options       = get_option( 'notion_to_wordpress_options', array() );
		$delete_action = $options['webhook_delete_action'] ?? 'delete';

		if ( 'draft' === $delete_action ) {
			$updated = wp_update_post(
				array(
					'ID'          => $post_id,
					'post_status' => 'draft',
				)
			);
			if ( $updated > 0 ) {
				Logger::info_log( '已将WordPress文章标记为草稿，文章ID: ' . $post_id, 'Notion Webhook' );
				return sprintf( __( '已将对应WordPress文章标记为草稿 (ID: %d)', 'notion-to-wordpress' ), $post_id );
			}
			Logger::error_log( '将WordPress文章标记为草稿失败，文章ID: ' . $post_id, 'Notion Webhook' );
			return __( '将WordPress文章标记为草稿失败', 'notion-to-wordpress' );
		}

		$force  = ( 'delete' === $delete_action );
		$result = Integrator::delete_post( $post_id, $force );
		$label  = $force ? __( '彻底删除', 'notion-to-wordpress' ) : __( '移至回收站', 'notion-to-wordpress' );

		if ( $result ) {
			Logger::info_log( '已' . $label . 'WordPress文章，文章ID: ' . $post_id, 'Notion Webhook' );
			return sprintf( __( '已%1$s对应的WordPress文章 (ID: %2$d)', 'notion-to-wordpress' ), $label, $post_id );
		}
		Logger::error_log( '删除WordPress文章失败，文章ID: ' . $post_id, 'Notion Webhook' );
		return __( '删除WordPress文章失败', 'notion-to-wordpress' );
	}

	private function handle_page_updated( string $page_id, bool $force_refresh = true ): string {
		if ( '' === $page_id ) {
			return $this->trigger_configured_sync( false );
		}

		try {
			$page = $this->prefetched_pages[ $page_id ] ?? $this->notion_pages->get_page_data( $page_id );
			if ( empty( $page ) ) {
				Logger::error_log( '获取页面数据失败，页面为空: ' . $page_id, 'Notion Webhook' );
				return __( '获取页面数据失败', 'notion-to-wordpress' );
			}

			$result = $this->notion_pages->import_notion_page( $page, $force_refresh );
			if ( true === $result ) {
				return sprintf( __( '已同步页面: %s', 'notion-to-wordpress' ), $page_id );
			}
			if ( 'skipped' === $result ) {
				return sprintf( __( '页面无需同步（增量检测跳过）: %s', 'notion-to-wordpress' ), $page_id );
			}
			return __( '页面同步失败', 'notion-to-wordpress' );
		} catch ( Throwable $e ) {
			Logger::error_log( '单页面同步失败: ' . $e->getMessage(), 'Notion Webhook' );
			$this->trigger_configured_sync( false );
			$options             = get_option( 'notion_to_wordpress_options', array() );
			$webhook_incremental = ! empty( $options['webhook_incremental_sync'] ?? 1 );
			return sprintf( __( '单页面同步失败，已执行%s', 'notion-to-wordpress' ), $webhook_incremental ? '增量同步' : '全量同步' );
		}
	}

	private function handle_database_updated(): string {
		return $this->trigger_configured_sync( true );
	}

	private function get_wordpress_post_by_notion_id( string $notion_id ): int {
		$page_variants = Database_Config::id_variants( $notion_id );
		$db_variants   = Database_Config::id_variants( $this->notion_pages->get_database_id() );
		if ( empty( $page_variants ) || empty( $db_variants ) ) {
			return 0;
		}

		$posts = get_posts(
			array(
				'post_type'      => 'any',
				'post_status'    => array( 'publish', 'private', 'draft', 'pending', 'future' ),
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'meta_query'     => array(
					'relation' => 'AND',
					array(
						'key'     => '_notion_page_id',
						'value'   => $page_variants,
						'compare' => 'IN',
					),
					array(
						'key'     => Database_Config::META_DATABASE_ID,
						'value'   => $db_variants,
						'compare' => 'IN',
					),
				),
			)
		);
		return ! empty( $posts ) ? (int) $posts[0] : 0;
	}

	/**
	 * 以归一化 UUID 匹配已配置的数据库。
	 */
	private function find_configured_database( string $candidate_id, array $databases ): ?array {
		$normalized_candidate = Database_Config::normalize_hex_id( $candidate_id );
		if ( '' === $normalized_candidate ) {
			return null;
		}
		foreach ( $databases as $database ) {
			$db_id = (string) ( $database['id'] ?? '' );
			if ( '' !== $db_id && Database_Config::normalize_hex_id( $db_id ) === $normalized_candidate ) {
				return $database;
			}
		}
		return null;
	}

	/**
	 * 将请求切换至事件来源数据库对应的协调器，未确认来源则拒绝请求。
	 */
	private function select_database_context( array $body, string $page_id ): bool {
		$options   = get_option( 'notion_to_wordpress_options', array() );
		$databases = Database_Config::get_configured_databases( is_array( $options ) ? $options : array() );
		if ( empty( $databases ) ) {
			Logger::warning_log( 'Webhook 拒绝：当前未配置任何 Notion 数据库', 'Notion Webhook' );
			return false;
		}

		$candidates = array();
		$payload_db = $this->extract_database_id( $body );
		if ( '' !== $payload_db ) {
			$candidates[] = $payload_db;
		}

		$matched = '' !== $payload_db ? $this->find_configured_database( $payload_db, $databases ) : null;

		if ( null === $matched && '' !== $page_id ) {
			try {
				$page = $this->notion_pages->get_page_data( $page_id );
				if ( is_array( $page ) && ! empty( $page ) ) {
					$this->prefetched_pages[ $page_id ] = $page;
					$page_db                            = $this->extract_database_id( $page );
					if ( '' !== $page_db ) {
						$candidates[] = $page_db;
						$matched      = $this->find_configured_database( $page_db, $databases );
					}
				}
			} catch ( Throwable $e ) {
				Logger::warning_log( '无法读取 Webhook 页面所属数据库: ' . $e->getMessage(), 'Notion Webhook' );
			}
		}

		if ( null === $matched && '' !== $page_id ) {
			$page_variants = Database_Config::id_variants( $page_id );
			if ( ! empty( $page_variants ) ) {
				$existing_posts = get_posts(
					array(
						'post_type'      => 'any',
						'post_status'    => array( 'publish', 'private', 'draft', 'pending', 'future', 'trash' ),
						'posts_per_page' => 1,
						'fields'         => 'ids',
						'meta_query'     => array(
							array(
								'key'     => '_notion_page_id',
								'value'   => $page_variants,
								'compare' => 'IN',
							),
						),
					)
				);
				if ( ! empty( $existing_posts ) ) {
					$stored_db = (string) get_post_meta( (int) $existing_posts[0], Database_Config::META_DATABASE_ID, true );
					if ( '' !== $stored_db ) {
						$candidates[] = $stored_db;
						$matched      = $this->find_configured_database( $stored_db, $databases );
					}
				}
			}
		}

		if ( null === $matched ) {
			Logger::warning_log(
				sprintf(
					'Webhook 来源数据库未匹配: candidates=[%s], page=%s, configured_count=%d',
					implode( ', ', array_unique( $candidates ) ),
					'' !== $page_id ? $page_id : '(none)',
					count( $databases )
				),
				'Notion Webhook'
			);
			return false;
		}

		$matched_id = (string) $matched['id'];
		if ( $this->notion_pages->get_database_id() !== $matched_id ) {
			$this->notion_pages = new Import_Coordinator(
				$this->notion_pages->get_notion_api(),
				$matched_id,
				$matched['field_mapping'] ?? array()
			);
		}
		return true;
	}

	/**
	 * 从新旧 Notion Webhook 负载结构中提取数据库或数据源 ID。
	 */
	private function extract_database_id( array $payload ): string {
		$parent_types = array( 'database', 'database_id', 'data_source', 'data_source_id' );
		$entity_types = array( 'database', 'data_source' );

		$candidates = array(
			$payload['database_id'] ?? '',
			$payload['data']['database_id'] ?? '',
			$payload['event']['database_id'] ?? '',
			$payload['event']['data']['database_id'] ?? '',
			$payload['entity']['database_id'] ?? '',
			$payload['event']['entity']['database_id'] ?? '',
			$payload['parent']['database_id'] ?? '',
			$payload['data']['parent']['database_id'] ?? '',
			$payload['event']['data']['parent']['database_id'] ?? '',
			$payload['parent']['data_source_id'] ?? '',
			$payload['data']['parent']['data_source_id'] ?? '',
			$payload['event']['data']['parent']['data_source_id'] ?? '',
		);

		foreach ( array(
			$payload['parent'] ?? null,
			$payload['data']['parent'] ?? null,
			$payload['event']['data']['parent'] ?? null,
		) as $parent ) {
			if ( is_array( $parent ) && in_array( $parent['type'] ?? '', $parent_types, true ) && ! empty( $parent['id'] ) ) {
				$candidates[] = $parent['id'];
			}
		}

		if ( in_array( $payload['entity']['type'] ?? '', $entity_types, true ) ) {
			$candidates[] = $payload['entity']['id'] ?? '';
		}
		if ( in_array( $payload['event']['entity']['type'] ?? '', $entity_types, true ) ) {
			$candidates[] = $payload['event']['entity']['id'] ?? '';
		}

		foreach ( $candidates as $candidate ) {
			if ( is_string( $candidate ) && trim( $candidate ) !== '' ) {
				return trim( $candidate );
			}
		}
		return '';
	}

	/**
	 * 解析 Notion 事件时间戳（兼容 ISO-8601 字符串与 Unix 时间戳）。
	 *
	 * @param mixed $raw_ts
	 */
	private function parse_event_timestamp( $raw_ts ): ?int {
		if ( is_numeric( $raw_ts ) ) {
			return (int) $raw_ts;
		}
		if ( is_string( $raw_ts ) && '' !== trim( $raw_ts ) ) {
			$parsed = strtotime( trim( $raw_ts ) );
			return false !== $parsed ? $parsed : null;
		}
		return null;
	}

	/**
	 * 校验 HMAC-SHA256 签名、重放攻击、时间戳与来源 IP 白名单。
	 *
	 * @return true|WP_Error
	 */
	private function verify_notion_request( WP_REST_Request $request, array $body ) {
		$options      = get_option( 'notion_to_wordpress_options', array() );
		$verify_token = (string) ( $options['webhook_verify_token'] ?? '' );
		$signature    = (string) $request->get_header( 'x-notion-signature' );

		if ( '' === $verify_token ) {
			Logger::warning_log( 'Webhook 签名验证已启用，但未找到 verification_token，跳过签名校验', 'Notion Webhook' );
			return true;
		}
		if ( '' === $signature ) {
			Logger::warning_log( 'Webhook 安全校验：缺少 X-Notion-Signature 请求头', 'Notion Webhook' );
			return new WP_Error( 'missing_signature', __( '缺少 X-Notion-Signature 请求头', 'notion-to-wordpress' ) );
		}

		$sig_key = 'ntwp_webhook_replay_' . hash( 'sha256', $signature );
		if ( get_transient( $sig_key ) !== false ) {
			Logger::warning_log( 'Webhook 安全校验：检测到重复签名（重放请求）', 'Notion Webhook' );
			return new WP_Error( 'replay_detected', __( '检测到重放攻击：签名已被使用过', 'notion-to-wordpress' ) );
		}

		$expected = 'sha256=' . hash_hmac( 'sha256', (string) $request->get_body(), $verify_token );
		if ( ! hash_equals( $expected, $signature ) ) {
			Logger::warning_log( 'Webhook 安全校验：X-Notion-Signature 不匹配', 'Notion Webhook' );
			return new WP_Error( 'invalid_signature', __( 'Webhook 签名校验失败', 'notion-to-wordpress' ) );
		}

		$event_ts = $this->parse_event_timestamp( $body['timestamp'] ?? ( $body['event']['timestamp'] ?? null ) );
		if ( null !== $event_ts ) {
			$age = time() - $event_ts;
			if ( $age > 900 || $age < -300 ) {
				Logger::warning_log( sprintf( 'Webhook 安全校验：事件时间戳超出允许范围 (age=%ds)', $age ), 'Notion Webhook' );
				return new WP_Error( 'stale_event', __( 'Webhook 事件时间戳超出允许范围', 'notion-to-wordpress' ) );
			}
		}

		$ip_whitelist = trim( (string) ( $options['webhook_ip_whitelist'] ?? '' ) );
		if ( '' !== $ip_whitelist ) {
			$client_ip = $this->get_client_ip();
			$allowed   = false;
			foreach ( array_map( 'trim', explode( ',', $ip_whitelist ) ) as $range ) {
				if ( '' === $range || $this->ip_in_range( $client_ip, $range ) ) {
					$allowed = true;
					break;
				}
			}
			if ( ! $allowed ) {
				Logger::warning_log( sprintf( 'Webhook 安全校验：来源 IP %s 不在白名单内', '' !== $client_ip ? $client_ip : '(unknown)' ), 'Notion Webhook' );
				return new WP_Error( 'ip_not_allowed', __( '请求来源 IP 不在白名单内', 'notion-to-wordpress' ) );
			}
		}

		set_transient( $sig_key, time(), 10 * MINUTE_IN_SECONDS );
		return true;
	}

	private function get_client_ip(): string {
		$ip = '';
		if ( ! empty( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) {
			$ip = trim( explode( ',', sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) )[0] );
		} elseif ( ! empty( $_SERVER['REMOTE_ADDR'] ) ) {
			$ip = sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) );
		}
		return (string) filter_var( $ip, FILTER_VALIDATE_IP ) ?: '';
	}

	private function ip_in_range( string $ip, string $range ): bool {
		if ( '' === $ip ) {
			return false;
		}
		if ( strpos( $range, '/' ) === false ) {
			return $ip === $range;
		}
		list( $subnet, $bits ) = array_pad( explode( '/', $range, 2 ), 2, '0' );
		$bits                  = (int) $bits;
		if ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) && filter_var( $subnet, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
			$ip_long     = ip2long( $ip );
			$subnet_long = ip2long( $subnet );
			if ( false === $ip_long || false === $subnet_long || $bits < 0 || $bits > 32 ) {
				return false;
			}
			$mask = ( ~( ( 1 << ( 32 - $bits ) ) - 1 ) ) & 0xFFFFFFFF;
			return ( $ip_long & $mask ) === ( $subnet_long & $mask );
		}
		return $ip === $range;
	}
}
