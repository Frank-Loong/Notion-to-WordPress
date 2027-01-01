<?php
declare(strict_types=1);

namespace Foldship\Utils;

use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sends several HTTP requests at the same time, with the library that WordPress uses for its own.
 *
 * Every HTTP status is returned as a response; only transport failures become a
 * WP_Error. Retrying is the caller's decision because only it knows the API.
 */
class Concurrent_Network_Manager {

	/** cURL's codes for "certificate not trusted" and "list of certificates not readable". */
	private const CERTIFICATE_ERRORS = array( 60, 77 );

	// github:start
	private static ?\CurlShareHandle $connections = null;
	// github:end

	/** @var int<1, 10> */
	private int $concurrency;
	/** @var array<int|string, array{url: string, args: array<string, mixed>}> */
	private array $requests = array();

	public function __construct( int $concurrency = 5 ) {
		$this->concurrency = max( 1, min( 10, $concurrency ) );
	}

	/**
	 * @param int|string           $key
	 * @param array<string, mixed> $args As for wp_remote_request(): method, headers, body, timeout, user-agent, limit_response_size, and filename to save the body to. Redirects are not followed.
	 */
	public function add_request( $key, string $url, array $args = array() ): void {
		$this->requests[ $key ] = array(
			'url'  => $url,
			'args' => $args,
		);
	}

	/** @return array<int|string, array<string, mixed>|WP_Error> Responses with the keys of the requests. */
	public function execute(): array {
		$requests       = $this->requests;
		$this->requests = array();
		$responses      = array();
		foreach ( array_chunk( $requests, $this->concurrency, true ) as $batch ) {
			$responses += self::send( $batch );
		}
		return $responses;
	}

	/**
	 * Value of a response header. Servers may send one several times: the last one counts.
	 *
	 * @param array<string, mixed>|WP_Error $response
	 */
	public static function header( $response, string $name ): string {
		$values = (array) wp_remote_retrieve_header( $response, $name );
		return (string) end( $values );
	}

	/**
	 * @param array<int|string, array{url: string, args: array<string, mixed>}> $requests
	 * @return array<int|string, array<string, mixed>|WP_Error>
	 */
	private static function send( array $requests ): array {
		$responses = array();
		$batch     = array();
		foreach ( $requests as $key => $request ) {
			// Honour WP_HTTP_BLOCK_EXTERNAL like every other WordPress request.
			if ( ( new \WP_Http() )->block_request( $request['url'] ) ) {
				$responses[ $key ] = new WP_Error( 'http_request_not_executed', 'User has blocked requests through HTTP.' );
				continue;
			}
			$args          = $request['args'];
			$batch[ $key ] = array(
				'url'     => $request['url'],
				'type'    => $args['method'] ?? 'GET',
				'headers' => ( $args['headers'] ?? array() ) + array( 'Connection' => 'keep-alive' ),
				'data'    => $args['body'] ?? array(),
				'options' => self::options( $request['url'], $args ),
			);
		}
		if ( ! $batch ) {
			return $responses;
		}

		// WordPress 6.0 and 6.1 have the library without a namespace.
		$library = class_exists( '\WpOrg\Requests\Requests' ) ? '\WpOrg\Requests\Requests' : '\Requests';
		foreach ( $library::request_multiple( $batch ) as $key => $response ) {
			$args = $requests[ $key ]['args'];
			if ( ! $response instanceof \Exception ) {
				$responses[ $key ] = ( new \WP_HTTP_Requests_Response( $response, $args['filename'] ?? '' ) )->to_array();
			} elseif ( in_array( (int) $response->getCode(), self::CERTIFICATE_ERRORS, true ) ) {
				// Some servers have no list of certificates. WordPress brings its own, but the library only uses it for single requests.
				$responses[ $key ] = wp_remote_request(
					$requests[ $key ]['url'],
					array(
						'redirection' => 0,
						'stream'      => isset( $args['filename'] ),
					) + $args
				);
			} else {
				$responses[ $key ] = new WP_Error( 'http_request_failed', $response->getMessage() );
			}
		}
		$ordered = array();
		foreach ( array_keys( $requests ) as $key ) {
			if ( array_key_exists( $key, $responses ) ) {
				$ordered[ $key ] = $responses[ $key ];
			}
		}
		return $ordered;
	}

	/**
	 * @param array<string, mixed> $args
	 * @return array<string, mixed>
	 */
	private static function options( string $url, array $args ): array {
		$hooks = new \WP_HTTP_Requests_Hooks( $url, $args );
		// The library leaves this event out when it sends several requests. The proxy and the "http_api_curl" hook of WordPress need it.
		$hooks->register(
			'curl.before_multi_add',
			static function ( &$handle ) use ( $hooks ): void {
				// github:start
				// Keep connections for the next requests, which saves a TLS handshake for each. WordPress.org does not accept cURL functions.
				if ( $handle instanceof \CurlHandle ) {
					if ( null === self::$connections ) {
						self::$connections = curl_share_init();
						curl_share_setopt( self::$connections, CURLSHOPT_SHARE, CURL_LOCK_DATA_CONNECT );
						curl_share_setopt( self::$connections, CURLSHOPT_SHARE, CURL_LOCK_DATA_DNS );
						curl_share_setopt( self::$connections, CURLSHOPT_SHARE, CURL_LOCK_DATA_SSL_SESSION );
					}
					curl_setopt( $handle, CURLOPT_SHARE, self::$connections );
				}
				// github:end
				$hooks->dispatch( 'curl.before_send', array( &$handle ) );
			}
		);
		$options = array(
			'hooks'            => $hooks,
			'timeout'          => $args['timeout'] ?? 30,
			'connect_timeout'  => min( 10, $args['timeout'] ?? 10 ),
			'useragent'        => $args['user-agent'] ?? 'Foldship/' . FOLDSHIP_VERSION,
			'filename'         => $args['filename'] ?? false,
			'max_bytes'        => $args['limit_response_size'] ?? false,
			'follow_redirects' => false,
		);
		$proxy   = new \WP_HTTP_Proxy();
		if ( $proxy->is_enabled() && $proxy->send_through_proxy( $url ) ) {
			$options['proxy'] = array( $proxy->host() . ':' . $proxy->port() );
			if ( $proxy->use_authentication() ) {
				array_push( $options['proxy'], $proxy->username(), $proxy->password() );
			}
		}
		return $options;
	}
}
