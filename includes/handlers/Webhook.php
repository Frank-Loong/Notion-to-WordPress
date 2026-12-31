<?php
declare(strict_types=1);

namespace NTWP\Handlers;

use NTWP\Core\Logger;
use NTWP\Services\API;
use NTWP\Services\Database_Config;
use NTWP\Services\Sync_Manager;
use Throwable;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Receives Notion webhooks.
 *
 * An event is only stored while Notion waits for the answer. The work happens
 * afterwards and always reads the current state from the API, so late, repeated
 * or reordered events cannot do harm.
 */
class Webhook {

	public const PROCESS_HOOK = 'ntwp_process_webhook_events';

	private const EVENT_PREFIX = 'ntwp_evt_';
	private const BATCH        = 200;
	/** Notion repeats failed deliveries for about a day. */
	private const MAX_EVENT_AGE = 2 * DAY_IN_SECONDS;
	private const MAX_CLOCK_SKEW = 5 * MINUTE_IN_SECONDS;

	public function register_routes(): void {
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
				// Authentication happens in handle_webhook(): secret address, signature and source IP.
				'permission_callback' => '__return_true',
			)
		);
	}

	public function handle_webhook( WP_REST_Request $request ): WP_REST_Response {
		$options = get_option( 'notion_to_wordpress_options', array() );
		$token   = (string) ( $options['webhook_token'] ?? '' );
		if ( '' === $token || ! hash_equals( $token, (string) ( $request['token'] ?? '' ) ) ) {
			return self::reject( 'Token mismatch', 403 );
		}
		if ( ! self::is_ip_allowed( (string) ( $options['webhook_ip_whitelist'] ?? '' ) ) ) {
			return self::reject( __( '请求来源 IP 不在白名单内', 'notion-to-wordpress' ), 403 );
		}

		$body = $request->get_json_params();
		if ( ! is_array( $body ) || ! $body ) {
			return self::reject( __( '无效的请求体', 'notion-to-wordpress' ), 400 );
		}
		if ( isset( $body['verification_token'] ) && ! isset( $body['type'] ) ) {
			// Notion sends this once when the subscription is created. It is also the signing key,
			// so a stored one is only replaced after an administrator has asked for that.
			$key    = sanitize_text_field( (string) $body['verification_token'] );
			$stored = (string) ( $options['webhook_verify_token'] ?? '' );
			if ( '' === $key || ( '' !== $stored && ! hash_equals( $stored, $key ) ) ) {
				return self::reject( __( '已保存另一个验证令牌。如需更换，请先在插件设置中点击“重新接收”。', 'notion-to-wordpress' ), 403 );
			}
			Database_Config::update_options( array( 'webhook_verify_token' => $key ) );
			Logger::info_log( 'Webhook 握手成功，已保存 verification_token', 'Notion Webhook' );
			return new WP_REST_Response( array( 'verification_token' => $body['verification_token'] ), 200 );
		}
		if ( isset( $body['challenge'] ) ) {
			return new WP_REST_Response( array( 'challenge' => $body['challenge'] ), 200 );
		}
		if ( ! empty( $options['webhook_signature_verification'] ) ) {
			$verified = $this->verify_signature( $request, (string) ( $options['webhook_verify_token'] ?? '' ) );
			if ( is_wp_error( $verified ) ) {
				return self::reject( $verified->get_error_message(), 403 );
			}
		}

		$type = (string) ( $body['type'] ?? $body['event']['type'] ?? '' );
		if ( '' === $type ) {
			return self::reject( __( '缺少事件类型', 'notion-to-wordpress' ), 400 );
		}
		if ( ! preg_match( '/^(page|block|database|data_source)\./', $type ) ) {
			return new WP_REST_Response( array( 'status' => 'ignored', 'event_type' => $type ), 200 );
		}
		$timestamp = $this->parse_event_timestamp( $body['timestamp'] ?? $body['event']['timestamp'] ?? null );
		if ( null !== $timestamp && ( time() - $timestamp > self::MAX_EVENT_AGE || $timestamp - time() > self::MAX_CLOCK_SKEW ) ) {
			return self::reject( __( 'Webhook 事件时间戳超出允许范围', 'notion-to-wordpress' ), 403 );
		}

		$this->queue_event( $type, $body, (string) $request->get_body() );
		return new WP_REST_Response( array( 'status' => 'success', 'message' => __( 'Webhook已接收，正在处理', 'notion-to-wordpress' ) ), 200 );
	}

	private static function reject( string $message, int $status ): WP_REST_Response {
		Logger::warning_log( 'Webhook 拒绝: ' . $message, 'Notion Webhook' );
		return new WP_REST_Response( array( 'status' => 'error', 'message' => $message ), $status );
	}

	// ==================== Queue ====================

	/** @param array<string, mixed> $body */
	private function queue_event( string $type, array $body, string $raw ): void {
		$parent = $body['data']['parent'] ?? $body['event']['data']['parent'] ?? array();
		// One row per event: add_option() is atomic, so a repeated delivery is stored once.
		add_option(
			self::EVENT_PREFIX . md5( (string) ( $body['id'] ?? $body['event']['id'] ?? $raw ) ),
			array(
				'kind'     => $this->classify_event( $type ),
				'page'     => Database_Config::normalize_hex_id( $this->extract_page_id( $body ) ),
				'parent'   => 'page' === ( $parent['type'] ?? '' ) ? Database_Config::normalize_hex_id( (string) ( $parent['id'] ?? '' ) ) : '',
				'database' => $this->extract_database_id( $body ),
				'received' => time(),
			),
			'',
			false
		);
		self::schedule( 0 );
		if ( ! has_action( 'shutdown', array( self::class, 'process_after_response' ) ) ) {
			add_action( 'shutdown', array( self::class, 'process_after_response' ), PHP_INT_MAX );
		}
	}

	private static function schedule( int $delay ): void {
		if ( ! wp_next_scheduled( self::PROCESS_HOOK ) ) {
			wp_schedule_single_event( time() + $delay, self::PROCESS_HOOK );
		}
	}

	/** Start right away where the server can end the response first; otherwise wake WP-Cron. */
	public static function process_after_response(): void {
		foreach ( array( 'fastcgi_finish_request', 'litespeed_finish_request' ) as $finish_request ) {
			if ( function_exists( $finish_request ) ) {
				$finish_request();
				self::process_events();
				return;
			}
		}
		if ( ! defined( 'DISABLE_WP_CRON' ) || ! DISABLE_WP_CRON ) {
			spawn_cron();
		}
	}

	/** Work through all stored events. */
	public static function process_events(): void {
		$options = get_option( 'notion_to_wordpress_options', array() );
		$api     = new API( (string) ( $options['notion_api_key'] ?? '' ) );
		$events  = self::load_events();
		while ( $events ) {
			list( $pages, $databases ) = self::group_events( $events, $api, $options );
			try {
				foreach ( $pages as $database_id => $ids ) {
					if ( ! Sync_Manager::sync_pages( $api, (string) $database_id, $ids ) ) {
						self::schedule( MINUTE_IN_SECONDS );
						return;
					}
				}
				foreach ( $databases as $database_id ) {
					if ( ! Sync_Manager::sync_database( $api, $database_id, (bool) ( $options['webhook_incremental_sync'] ?? true ), (bool) ( $options['webhook_check_deletions'] ?? true ) ) ) {
						self::schedule( MINUTE_IN_SECONDS );
						return;
					}
				}
			} catch ( Throwable $error ) {
				Logger::error_log( 'Webhook 处理失败，稍后重试: ' . $error->getMessage(), 'Notion Webhook' );
				foreach ( $events as $name => $event ) {
					if ( time() - $event['received'] > HOUR_IN_SECONDS ) {
						// The scheduled sync picks the change up.
						delete_option( $name );
					}
				}
				self::schedule( 5 * MINUTE_IN_SECONDS );
				return;
			}
			array_map( 'delete_option', array_keys( $events ) );
			$events = self::load_events();
		}
		wp_clear_scheduled_hook( self::PROCESS_HOOK );
	}

	/** @return array<string, array<string, mixed>> */
	private static function load_events(): array {
		global $wpdb;
		$rows   = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE %s ORDER BY option_id LIMIT %d",
				$wpdb->esc_like( self::EVENT_PREFIX ) . '%',
				self::BATCH
			)
		);
		$events = array();
		foreach ( $rows as $row ) {
			$events[ $row->option_name ] = (array) maybe_unserialize( $row->option_value );
		}
		return $events;
	}

	/**
	 * Many events about the same page or database become one piece of work.
	 *
	 * @param array<string, array<string, mixed>> $events
	 * @param array<string, mixed>                $options
	 * @return array{0: array<string, array<string, int>>, 1: array<string, string>} Pages by database, and whole databases.
	 */
	private static function group_events( array $events, API $api, array $options ): array {
		$pages     = array();
		$databases = array();
		foreach ( $events as $event ) {
			$parent   = 0;
			$database = self::find_configured_database( $event['database'], $options );
			if ( '' === $event['page'] ) {
				if ( null !== $database ) {
					$databases[ $database['id'] ] = $database['id'];
				}
				continue;
			}
			if ( null === $database ) {
				// A child page belongs to the database of its parent.
				$parent   = '' === $event['parent'] ? 0 : Integrator::get_post_by_notion_id( $event['parent'] );
				$post_id  = $parent > 0 ? $parent : Integrator::get_post_by_notion_id( $event['page'] );
				$database = $post_id > 0 ? self::find_configured_database( (string) get_post_meta( $post_id, Database_Config::META_DATABASE_ID, true ), $options ) : null;
			}
			if ( null === $database && '' !== $event['database'] ) {
				// Newer events name the data source, the settings name the database.
				try {
					$database = self::find_configured_database( (string) ( $api->get_page( $event['page'] )['parent']['database_id'] ?? '' ), $options );
				} catch ( Throwable $error ) {
					Logger::warning_log( '无法读取 Webhook 页面所属数据库: ' . $error->getMessage(), 'Notion Webhook' );
				}
			}
			if ( null === $database ) {
				Logger::info_log( 'Webhook 事件不属于已配置的数据库，已忽略: ' . $event['page'], 'Notion Webhook' );
				continue;
			}
			$known = (int) get_post_meta( Integrator::get_post_by_notion_id( $event['page'] ), '_notion_parent_post_id', true );
			$pages[ $database['id'] ][ $event['page'] ] = $parent > 0 ? $parent : $known;
		}
		return array( $pages, $databases );
	}

	/**
	 * @param array<string, mixed> $options
	 * @return array<string, mixed>|null
	 */
	private static function find_configured_database( string $database_id, array $options ): ?array {
		return '' === $database_id ? null : Database_Config::find_configured_database( $database_id, $options );
	}

	// ==================== Payload ====================

	private function classify_event( string $type ): string {
		if ( 'page.deleted' === $type ) {
			return 'page_deleted';
		}
		if ( 0 === strpos( $type, 'page.' ) ) {
			return 'page_updated';
		}
		return preg_match( '/^(database|data_source)\./', $type ) ? 'database_updated' : 'sync';
	}

	/** @param array<string, mixed> $body */
	private function extract_page_id( array $body ): string {
		$entity = $body['entity'] ?? $body['event']['entity'] ?? array();
		if ( 'page' === ( $entity['type'] ?? '' ) ) {
			return (string) ( $entity['id'] ?? '' );
		}
		$parent = $body['data']['parent'] ?? array();
		foreach ( array( $body['data']['page_id'] ?? '', $body['event']['data']['page_id'] ?? '', $body['page']['id'] ?? '', 'block' === ( $entity['type'] ?? '' ) && 'page' === ( $parent['type'] ?? '' ) ? ( $parent['id'] ?? '' ) : '' ) as $id ) {
			if ( is_string( $id ) && '' !== trim( $id ) ) {
				return trim( $id );
			}
		}
		return '';
	}

	/**
	 * Database or data source of the event, from the different payload versions.
	 *
	 * @param array<string, mixed> $payload
	 */
	private function extract_database_id( array $payload ): string {
		$candidates = array();
		foreach ( array( $payload['data']['parent'] ?? array(), $payload['event']['data']['parent'] ?? array(), $payload['parent'] ?? array() ) as $parent ) {
			if ( in_array( $parent['type'] ?? '', array( 'database', 'database_id', 'data_source', 'data_source_id' ), true ) ) {
				$candidates[] = $parent['id'] ?? '';
			}
			$candidates[] = $parent['database_id'] ?? '';
			$candidates[] = $parent['data_source_id'] ?? '';
		}
		foreach ( array( $payload['entity'] ?? array(), $payload['event']['entity'] ?? array() ) as $entity ) {
			if ( in_array( $entity['type'] ?? '', array( 'database', 'data_source' ), true ) ) {
				$candidates[] = $entity['id'] ?? '';
			}
		}
		foreach ( array( $payload, $payload['data'] ?? array(), $payload['event'] ?? array(), $payload['event']['data'] ?? array() ) as $source ) {
			$candidates[] = $source['database_id'] ?? '';
		}
		foreach ( $candidates as $candidate ) {
			if ( is_string( $candidate ) && '' !== trim( $candidate ) ) {
				return trim( $candidate );
			}
		}
		return '';
	}

	/** @param mixed $value ISO 8601 or Unix time. */
	private function parse_event_timestamp( $value ): ?int {
		if ( is_numeric( $value ) ) {
			return (int) $value;
		}
		$timestamp = is_string( $value ) && '' !== trim( $value ) ? strtotime( trim( $value ) ) : false;
		return false === $timestamp ? null : $timestamp;
	}

	// ==================== Authentication ====================

	/** @return true|WP_Error */
	private function verify_signature( WP_REST_Request $request, string $key ) {
		if ( '' === $key ) {
			return new WP_Error( 'missing_key', __( '已启用签名验证，但尚未收到 Notion 的验证令牌，请在 Notion 中重新创建订阅', 'notion-to-wordpress' ) );
		}
		$expected = 'sha256=' . hash_hmac( 'sha256', (string) $request->get_body(), $key );
		if ( ! hash_equals( $expected, (string) $request->get_header( 'x-notion-signature' ) ) ) {
			return new WP_Error( 'invalid_signature', __( 'Webhook 签名校验失败', 'notion-to-wordpress' ) );
		}
		return true;
	}

	private static function is_ip_allowed( string $whitelist ): bool {
		$ranges = array_filter( array_map( 'trim', preg_split( '/[\s,]+/', $whitelist ) ?: array() ), static fn( string $range ): bool => '' !== $range );
		if ( ! $ranges ) {
			return true;
		}
		$ip = self::client_ip();
		foreach ( $ranges as $range ) {
			if ( self::ip_in_range( $ip, $range ) ) {
				return true;
			}
		}
		return false;
	}

	/** Address of the sender. X-Forwarded-For only counts when a proxy on the private network added it. */
	private static function client_ip(): string {
		$ip        = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$is_public = static fn( string $address ): bool => false !== filter_var( $address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE );
		if ( ! $is_public( $ip ) && ! empty( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) {
			// Each proxy appends the address it saw, so the last public one is the most trustworthy.
			foreach ( array_reverse( explode( ',', sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) ) ) as $forwarded ) {
				if ( $is_public( trim( $forwarded ) ) ) {
					return trim( $forwarded );
				}
			}
		}
		return $ip;
	}

	/** Works for IPv4 and IPv6, with or without a prefix length. */
	private static function ip_in_range( string $ip, string $range ): bool {
		list( $subnet, $bits ) = array_pad( explode( '/', $range, 2 ), 2, null );
		if ( ! filter_var( $ip, FILTER_VALIDATE_IP ) || ! filter_var( $subnet, FILTER_VALIDATE_IP ) ) {
			return false;
		}
		$address = (string) inet_pton( $ip );
		$network = (string) inet_pton( (string) $subnet );
		$length  = strlen( $address ) * 8;
		$bits    = null === $bits ? $length : ( ctype_digit( $bits ) ? (int) $bits : -1 );
		if ( strlen( $network ) * 8 !== $length || $bits < 0 || $bits > $length ) {
			return false;
		}
		$mask = str_pad( str_repeat( "\xff", intdiv( $bits, 8 ) ) . ( $bits % 8 ? chr( 0xff << ( 8 - $bits % 8 ) & 0xff ) : '' ), strlen( $address ), "\0" );
		return ( $address & $mask ) === ( $network & $mask );
	}
}
