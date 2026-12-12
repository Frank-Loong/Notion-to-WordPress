<?php
declare(strict_types=1);

namespace NTWP\Utils;

use Exception;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Concurrent_Network_Manager {
	private ?\CurlMultiHandle $multi_handle = null;
	/** @var array<int, \CurlHandle> */
	private array $curl_handles = array();
	/** @var array<int, array<string, mixed>> */
	private array $requests = array();
	/** @var array<int, mixed> */
	private array $responses = array();
	private int $max_concurrent_requests;
	private int $default_timeout = 30;

	public function __construct( int $max_concurrent = 5 ) {
		$this->max_concurrent_requests = max( 1, min( 10, $max_concurrent ) );
		set_time_limit( 120 );
	}

	/** @param array<string, mixed> $args */
	public function add_request( string $url, array $args = array() ): int {
		$request_id = count( $this->requests );
		$version    = defined( 'NOTION_TO_WORDPRESS_VERSION' ) ? constant( 'NOTION_TO_WORDPRESS_VERSION' ) : '2.0.0';
		$this->requests[ $request_id ] = array(
			'url'  => $url,
			'args' => wp_parse_args(
				$args,
				array(
					'method'     => 'GET',
					'timeout'    => $this->default_timeout,
					'headers'    => array(),
					'body'       => '',
					'user-agent' => 'Notion-to-WordPress/' . $version,
				)
			),
		);
		return $request_id;
	}

	/** @return array<int, mixed> */
	public function execute(): array {
		return $this->execute_with_retry();
	}

	/** @return array<int, mixed> */
	public function execute_with_retry( int $max_retries = 2, int $base_delay = 1000 ): array {
		return Network_Retry::with_retry( array( $this, 'execute_internal' ), $max_retries, $base_delay );
	}

	/** @return array<int, mixed> */
	public function execute_internal(): array {
		if ( empty( $this->requests ) ) {
			return array();
		}

		try {
			$this->multi_handle = curl_multi_init();
			curl_multi_setopt( $this->multi_handle, CURLMOPT_MAXCONNECTS, $this->max_concurrent_requests );

			foreach ( $this->requests as $id => $req ) {
				$ch = $this->create_handle( $req );
				$this->curl_handles[ $id ] = $ch;
				curl_multi_add_handle( $this->multi_handle, $ch );
			}

			$running = null;
			$start   = microtime( true );
			do {
				$status = curl_multi_exec( $this->multi_handle, $running );
				if ( $status !== CURLM_OK ) {
					throw new Exception( 'cURL multi exec错误: ' . esc_html( curl_multi_strerror( $status ) ) );
				}
				if ( ( microtime( true ) - $start ) > 90 ) {
					\NTWP\Core\Logger::error_log( '并发请求执行超时，强制终止', 'Concurrent Network' );
					break;
				}
				if ( $running > 0 ) {
					curl_multi_select( $this->multi_handle, 0.2 );
				}
			} while ( $running > 0 );

			$this->collect_responses();
			$responses = $this->responses;
			$this->cleanup();
			return $responses;
		} catch ( Exception $e ) {
			\NTWP\Core\Logger::error_log( '并发请求执行异常: ' . $e->getMessage(), 'Concurrent Network' );
			$this->cleanup();
			throw $e;
		}
	}

	/** @param array<string, mixed> $request */
	private function create_handle( array $request ): \CurlHandle {
		$ch = curl_init();
		if ( $ch === false ) {
			throw new Exception( '无法初始化 cURL 句柄' );
		}
		$args = $request['args'];
		curl_setopt_array(
			$ch,
			array(
				CURLOPT_URL            => $request['url'],
				CURLOPT_RETURNTRANSFER => true,
				CURLOPT_FOLLOWLOCATION => true,
				CURLOPT_MAXREDIRS      => 3,
				CURLOPT_TIMEOUT        => $args['timeout'],
				CURLOPT_CONNECTTIMEOUT => 10,
				CURLOPT_USERAGENT      => $args['user-agent'],
				CURLOPT_SSL_VERIFYPEER => true,
				CURLOPT_SSL_VERIFYHOST => 2,
				CURLOPT_HTTP_VERSION   => CURL_HTTP_VERSION_2_0,
				CURLOPT_TCP_KEEPALIVE  => 1,
				CURLOPT_TCP_NODELAY    => true,
				CURLOPT_ENCODING       => '',
			)
		);

		if ( defined( 'ABSPATH' ) && defined( 'WPINC' ) ) {
			$ca_bundle = ABSPATH . WPINC . '/certificates/ca-bundle.crt';
			if ( file_exists( $ca_bundle ) ) {
				curl_setopt( $ch, CURLOPT_CAINFO, $ca_bundle );
			}
		}

		$method = strtoupper( (string) $args['method'] );
		if ( $method === 'POST' ) {
			curl_setopt( $ch, CURLOPT_POST, true );
			if ( ! empty( $args['body'] ) ) {
				curl_setopt( $ch, CURLOPT_POSTFIELDS, $args['body'] );
			}
		} elseif ( $method === 'PUT' || $method === 'DELETE' ) {
			curl_setopt( $ch, CURLOPT_CUSTOMREQUEST, $method );
			if ( $method === 'PUT' && ! empty( $args['body'] ) ) {
				curl_setopt( $ch, CURLOPT_POSTFIELDS, $args['body'] );
			}
		} else {
			curl_setopt( $ch, CURLOPT_HTTPGET, true );
		}

		if ( ! empty( $args['headers'] ) ) {
			$headers = array();
			foreach ( $args['headers'] as $k => $v ) {
				$headers[] = $k . ': ' . $v;
			}
			curl_setopt( $ch, CURLOPT_HTTPHEADER, $headers );
		}
		return $ch;
	}

	private function collect_responses(): void {
		foreach ( $this->curl_handles as $id => $ch ) {
			$body       = curl_multi_getcontent( $ch );
			$http_code  = (int) curl_getinfo( $ch, CURLINFO_HTTP_CODE );
			$error_code = curl_errno( $ch );
			$error_msg  = curl_error( $ch );

			if ( $error_code !== 0 ) {
				$this->responses[ $id ] = new \WP_Error( 'curl_error', sprintf( 'cURL错误 %d: %s', $error_code, $error_msg ) );
			} elseif ( $http_code < 200 || $http_code >= 300 ) {
				$this->responses[ $id ] = new \WP_Error(
					'http_error',
					sprintf( 'HTTP错误 %d%s', $http_code, 0 === $http_code ? '（请求未获得有效响应）' : '' )
				);
			} else {
				$headers = array();
				$ctype   = curl_getinfo( $ch, CURLINFO_CONTENT_TYPE );
				if ( $ctype ) {
					$headers['content-type'] = $ctype;
				}
				$this->responses[ $id ] = array(
					'body'     => $body,
					'response' => array( 'code' => $http_code, 'message' => '' ),
					'headers'  => $headers,
				);
			}
		}
	}

	public function cleanup_connection_pool(): void {
		$this->cleanup();
	}

	/** @param array<string, mixed> $filter */
	public function estimate_database_size( string $database_id, array $filter = array() ): int {
		unset( $database_id );
		return empty( $filter ) ? 500 : 100;
	}

	public function calculate_optimal_concurrency( int $estimated_size, int $page_size = 100 ): int {
		$pages = (int) ceil( $estimated_size / max( 1, $page_size ) );
		if ( $pages <= 2 ) {
			return 1;
		}
		if ( $pages <= 10 ) {
			return min( 3, $pages );
		}
		return (int) min( $this->max_concurrent_requests, ceil( $pages / 5 ) );
	}

	private function cleanup(): void {
		if ( $this->multi_handle !== null ) {
			foreach ( $this->curl_handles as $ch ) {
				curl_multi_remove_handle( $this->multi_handle, $ch );
				curl_close( $ch );
			}
			curl_multi_close( $this->multi_handle );
			$this->multi_handle = null;
		}
		$this->curl_handles = array();
		$this->requests     = array();
		$this->responses    = array();
	}

	public function __destruct() {
		$this->cleanup();
	}
}
