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
 * @version    2.0.0-beta.2
 * @package    Notion_To_WordPress
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Webhook {

	private Import_Coordinator $notion_pages;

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
		$token_param    = $request['token'] ?? '';
		$options        = get_option( 'notion_to_wordpress_options', array() );
		$expected_token = $options['webhook_token'] ?? '';

		if ( empty( $expected_token ) || $token_param !== $expected_token ) {
			return new WP_REST_Response(
				array(
					'status'  => 'error',
					'message' => __( 'Token mismatch', 'notion-to-wordpress' ),
				),
				403
			);
		}

		$body = $request->get_json_params();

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
			Logger::info_log( 'Webhook 接收到 verification_token: ' . $verification_token, 'Notion Webhook' );
			return new WP_REST_Response( array( 'verification_token' => $verification_token ), 200 );
		}

		if ( isset( $body['challenge'] ) ) {
			return new WP_REST_Response( array( 'challenge' => $body['challenge'] ), 200 );
		}

		if ( empty( $body ) ) {
			return new WP_REST_Response(
				array(
					'status'  => 'error',
					'message' => __( '无效的请求体', 'notion-to-wordpress' ),
				),
				400
			);
		}

		$event_type = $body['type'] ?? ( $body['event']['type'] ?? '' );
		if ( empty( $event_type ) ) {
			return new WP_REST_Response(
				array(
					'status'  => 'error',
					'message' => __( '缺少事件类型', 'notion-to-wordpress' ),
				),
				400
			);
		}

		if ( preg_match( '/^(page|block|database)\./', $event_type ) ) {
			Logger::info_log( '触发同步，事件类型: ' . $event_type, 'Notion Webhook' );

			try {
				$payload = array(
					'status'  => 'success',
					'message' => __( 'Webhook已接收，正在处理', 'notion-to-wordpress' ),
				);
				$response = new WP_REST_Response( $payload, 200 );

				if ( ! headers_sent() ) {
					status_header( 200 );
					header( 'Content-Type: application/json' );
					echo wp_json_encode( $payload );
					if ( ob_get_level() ) {
						ob_end_flush();
					}
					flush();
				}

				$result = $this->handle_specific_event( $event_type, $body );
				Logger::info_log( 'Webhook处理完成: ' . $result, 'Notion Webhook' );
				return $response;
			} catch ( Exception $e ) {
				Logger::error_log( 'Webhook 同步失败: ' . $e->getMessage() );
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

	private function extract_page_id( array $body ): string {
		if ( ( $body['entity']['type'] ?? '' ) === 'page' && isset( $body['entity']['id'] ) ) {
			return (string) $body['entity']['id'];
		}
		foreach ( array(
			$body['event']['data']['id'] ?? '',
			$body['event']['entity']['id'] ?? '',
			$body['page']['id'] ?? '',
			$body['block']['id'] ?? '',
		) as $candidate ) {
			if ( ! empty( $candidate ) ) {
				return (string) $candidate;
			}
		}
		return '';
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
		if ( ! empty( $db_id ) ) {
			delete_transient( 'ntwp_api_dbpages_' . md5( $db_id ) );
		}

		Logger::info_log( '处理事件: ' . $event_type . ', 页面ID: ' . $page_id, 'Notion Webhook' );

		switch ( $event_type ) {
			case 'page.deleted':
				return $this->handle_page_deleted( $page_id );

			case 'page.created':
			case 'page.property_updated':
			case 'page.restored':
			case 'page.undeleted':
			case 'page.content_updated':
			case 'page.locked':
			case 'page.unlocked':
				return $this->handle_page_updated( $page_id );

			case 'database.updated':
			case 'database.schema_updated':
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
		if ( empty( $page_id ) ) {
			Logger::error_log( '页面ID为空，无法处理删除事件' );
			return __( '页面ID为空，无法处理删除事件', 'notion-to-wordpress' );
		}

		$post_id = $this->get_wordpress_post_by_notion_id( $page_id );
		if ( ! $post_id ) {
			Logger::info_log( '未找到对应的WordPress文章，页面ID: ' . $page_id, 'Notion Webhook' );
			return __( '未找到对应的WordPress文章', 'notion-to-wordpress' );
		}

		$options       = get_option( 'notion_to_wordpress_options', array() );
		$delete_action = $options['webhook_delete_action'] ?? 'delete';

		if ( $delete_action === 'draft' ) {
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
			Logger::error_log( '将WordPress文章标记为草稿失败，文章ID: ' . $post_id );
			return __( '将WordPress文章标记为草稿失败', 'notion-to-wordpress' );
		}

		$force  = ( $delete_action === 'delete' );
		$result = Integrator::delete_post( $post_id, $force );
		$label  = $force ? __( '彻底删除', 'notion-to-wordpress' ) : __( '移至回收站', 'notion-to-wordpress' );

		if ( $result ) {
			Logger::info_log( '已' . $label . 'WordPress文章，文章ID: ' . $post_id, 'Notion Webhook' );
			return sprintf( __( '已%1$s对应的WordPress文章 (ID: %2$d)', 'notion-to-wordpress' ), $label, $post_id );
		}
		Logger::error_log( '删除WordPress文章失败，文章ID: ' . $post_id );
		return __( '删除WordPress文章失败', 'notion-to-wordpress' );
	}

	private function handle_page_updated( string $page_id ): string {
		if ( empty( $page_id ) ) {
			return $this->trigger_configured_sync( false );
		}

		try {
			$page = $this->notion_pages->get_page_data( $page_id );
			if ( empty( $page ) ) {
				Logger::error_log( '获取页面数据失败，页面为空: ' . $page_id );
				return __( '获取页面数据失败', 'notion-to-wordpress' );
			}

			$result = $this->notion_pages->import_notion_page( $page );
			if ( $result === true ) {
				return sprintf( __( '已同步页面: %s', 'notion-to-wordpress' ), $page_id );
			}
			if ( $result === 'skipped' ) {
				return sprintf( __( '页面无需同步（增量检测跳过）: %s', 'notion-to-wordpress' ), $page_id );
			}
			return __( '页面同步失败', 'notion-to-wordpress' );
		} catch ( Throwable $e ) {
			Logger::error_log( '单页面同步失败: ' . $e->getMessage() );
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
						'value'   => $notion_id,
						'compare' => '=',
					),
					array(
						'key'     => Database_Config::META_DATABASE_ID,
						'value'   => $this->notion_pages->get_database_id(),
						'compare' => '=',
					),
				),
			)
		);
		return ! empty( $posts ) ? (int) $posts[0] : 0;
	}

	/**
	 * 将请求切换至事件来源数据库对应的协调器，未确认来源则拒绝请求。
	 */
	private function select_database_context( array $body, string $page_id ): bool {
		$database_id = $this->extract_database_id( $body );
		if ( $database_id === '' && $page_id !== '' ) {
			try {
				$database_id = $this->extract_database_id( $this->notion_pages->get_page_data( $page_id ) );
			} catch ( Exception $e ) {
				Logger::warning_log( '无法读取 Webhook 页面所属数据库: ' . $e->getMessage(), 'Notion Webhook' );
			}
		}

		if ( $database_id === '' ) {
			return false;
		}

		$options   = get_option( 'notion_to_wordpress_options', array() );
		$databases = Database_Config::get_configured_databases( is_array( $options ) ? $options : array() );
		foreach ( $databases as $database ) {
			if ( $database['id'] !== $database_id ) {
				continue;
			}
			if ( $this->notion_pages->get_database_id() !== $database_id ) {
				$this->notion_pages = new Import_Coordinator(
					$this->notion_pages->get_notion_api(),
					$database_id,
					$database['field_mapping'] ?? array()
				);
			}
			return true;
		}

		Logger::warning_log( 'Webhook 来源数据库未配置: ' . $database_id, 'Notion Webhook' );
		return false;
	}

	/**
	 * 从新旧 Notion Webhook 负载结构中提取数据库 ID。
	 */
	private function extract_database_id( array $payload ): string {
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
		);
		if ( ( $payload['entity']['type'] ?? '' ) === 'database' ) {
			$candidates[] = $payload['entity']['id'] ?? '';
		}
		if ( ( $payload['event']['entity']['type'] ?? '' ) === 'database' ) {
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
	 * 校验 HMAC-SHA256 签名、重放攻击、时间戳与来源 IP 白名单。
	 *
	 * @return true|WP_Error
	 */
	private function verify_notion_request( WP_REST_Request $request, array $body ) {
		$options      = get_option( 'notion_to_wordpress_options', array() );
		$verify_token = $options['webhook_verify_token'] ?? '';
		$signature    = $request->get_header( 'x-notion-signature' );

		if ( empty( $verify_token ) ) {
			Logger::warning_log( 'Webhook 签名验证已启用，但未找到 verification_token，跳过签名校验', 'Notion Webhook' );
			return true;
		}
		if ( empty( $signature ) ) {
			return new WP_Error( 'missing_signature', __( '缺少 X-Notion-Signature 请求头', 'notion-to-wordpress' ) );
		}

		$sig_key = 'ntwp_webhook_replay_' . hash( 'sha256', $signature );
		if ( get_transient( $sig_key ) !== false ) {
			return new WP_Error( 'replay_detected', __( '检测到重放攻击：签名已被使用过', 'notion-to-wordpress' ) );
		}

		$expected = 'sha256=' . hash_hmac( 'sha256', (string) $request->get_body(), $verify_token );
		if ( ! hash_equals( $expected, (string) $signature ) ) {
			return new WP_Error( 'invalid_signature', __( 'Webhook 签名校验失败', 'notion-to-wordpress' ) );
		}

		$event_ts = $body['timestamp'] ?? ( $body['event']['timestamp'] ?? 0 );
		if ( ! empty( $event_ts ) && is_numeric( $event_ts ) ) {
			$age = time() - (int) $event_ts;
			if ( $age > 900 || $age < -300 ) {
				return new WP_Error( 'stale_event', __( 'Webhook 事件时间戳超出允许范围', 'notion-to-wordpress' ) );
			}
		}

		$ip_whitelist = trim( $options['webhook_ip_whitelist'] ?? '' );
		if ( $ip_whitelist !== '' ) {
			$client_ip = $this->get_client_ip();
			$allowed   = false;
			foreach ( array_map( 'trim', explode( ',', $ip_whitelist ) ) as $range ) {
				if ( $range === '' || $this->ip_in_range( $client_ip, $range ) ) {
					$allowed = true;
					break;
				}
			}
			if ( ! $allowed ) {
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
		if ( $ip === '' ) {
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
			if ( $ip_long === false || $subnet_long === false || $bits < 0 || $bits > 32 ) {
				return false;
			}
			$mask = ( ~( ( 1 << ( 32 - $bits ) ) - 1 ) ) & 0xFFFFFFFF;
			return ( $ip_long & $mask ) === ( $subnet_long & $mask );
		}
		return $ip === $range;
	}
}
