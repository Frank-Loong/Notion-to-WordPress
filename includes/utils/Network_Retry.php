<?php
declare(strict_types=1);

namespace NTWP\Utils;

use Exception;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Network_Retry {
	public const DEFAULT_MAX_RETRIES = 3;
	public const DEFAULT_BASE_DELAY  = 1000;

	private const PERMANENT_HTTP_CODES = array(
		400, 401, 403, 404, 405, 406, 407, 408, 409, 410,
		411, 412, 413, 414, 415, 416, 417, 422, 426, 428, 431, 451,
	);
	private const PERMANENT_CURL_CODES = array( 1, 3, 35, 51 );
	private const TEMPORARY_HTTP_CODES = array( 429, 500, 502, 503, 504 );
	private const TEMPORARY_CURL_CODES = array( 6, 7, 18, 28, 52, 55, 56 );

	/**
	 * @return mixed
	 * @throws Exception
	 */
	public static function with_retry( callable $callback, int $max_retries = self::DEFAULT_MAX_RETRIES, int $base_delay = self::DEFAULT_BASE_DELAY ) {
		$last_exception = null;
		for ( $attempt = 0; $attempt <= $max_retries; $attempt++ ) {
			try {
				return call_user_func( $callback );
			} catch ( Exception $e ) {
				$last_exception = $e;
				if ( self::is_permanent_error( $e ) || $attempt >= $max_retries ) {
					throw $e;
				}
				$delay = self::calculate_delay( $attempt, $e, $base_delay );
				\NTWP\Core\Logger::debug_log(
					sprintf( '重试 %d/%d 失败: %s，%d毫秒后重试', $attempt + 1, $max_retries, $e->getMessage(), $delay ),
					'Network Retry'
				);
				usleep( $delay * 1000 );
			}
		}
		throw $last_exception;
	}

	public static function is_permanent_error( Exception|WP_Error $error ): bool {
		if ( is_wp_error( $error ) ) {
			return in_array( $error->get_error_code(), array( 'invalid_url', 'invalid_credentials', 'forbidden' ), true );
		}
		$message = $error->getMessage();
		if ( preg_match( '/HTTP错误\s+(\d+)/', $message, $m ) ) {
			return in_array( (int) $m[1], self::PERMANENT_HTTP_CODES, true );
		}
		if ( preg_match( '/cURL错误\s+(\d+)/', $message, $m ) ) {
			return in_array( (int) $m[1], self::PERMANENT_CURL_CODES, true );
		}
		$lower    = strtolower( $message );
		$keywords = array(
			'unauthorized', 'forbidden', 'not found', 'bad request', 'invalid', 'malformed',
			'authentication', 'permission', 'api key', 'api_key', 'access denied',
			'quota exceeded', 'account suspended', 'unsupported operation', 'payload too large',
			'认证失败', '授权失败', '权限不足', '无效', '格式错误', '访问被拒绝', '令牌无效', '令牌过期',
		);
		foreach ( $keywords as $kw ) {
			if ( strpos( $lower, $kw ) !== false ) {
				return true;
			}
		}
		return false;
	}

	public static function is_temporary_error( Exception|WP_Error $error ): bool {
		if ( is_wp_error( $error ) ) {
			return in_array(
				$error->get_error_code(),
				array( 'http_request_failed', 'rate_limit', 'too_many_requests', 'server_error', 'internal_server_error', 'bad_gateway', 'service_unavailable', 'gateway_timeout' ),
				true
			);
		}
		$message = $error->getMessage();
		if ( preg_match( '/HTTP错误\s+(\d+)/', $message, $m ) ) {
			return in_array( (int) $m[1], self::TEMPORARY_HTTP_CODES, true );
		}
		if ( preg_match( '/cURL错误\s+(\d+)/', $message, $m ) ) {
			return in_array( (int) $m[1], self::TEMPORARY_CURL_CODES, true );
		}
		$lower = strtolower( $message );
		foreach ( array( 'timeout', 'connection', 'network', 'temporary', 'unavailable', 'overload', 'rate limit', 'too many requests', '超时', '连接', '网络', '限制' ) as $kw ) {
			if ( strpos( $lower, $kw ) !== false ) {
				return true;
			}
		}
		return false;
	}

	private static function calculate_delay( int $attempt, Exception $exception, int $base_delay ): int {
		$message = $exception->getMessage();
		if ( preg_match( '/HTTP错误\s+(\d+)/', $message, $m ) && (int) $m[1] === 429 ) {
			return (int) ( $base_delay * pow( 2.5, $attempt ) * 3 );
		}
		if ( strpos( strtolower( $message ), 'rate limit' ) !== false || strpos( strtolower( $message ), 'too many requests' ) !== false ) {
			return (int) ( $base_delay * pow( 2.5, $attempt ) * 2 );
		}
		return (int) ( $base_delay * pow( 2, $attempt ) );
	}
}
