<?php
declare(strict_types=1);

namespace NTWP\Utils;

use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Runs HTTP requests with a bounded number in flight.
 *
 * Every HTTP status is returned as a response; only transport failures become a
 * WP_Error. Retrying is the caller's decision because only it knows the API.
 */
class Concurrent_Network_Manager {

	/** Kept for the whole request: it holds the open connections, which saves a TLS handshake per request. */
	private static ?\CurlMultiHandle $multi = null;

	private int $concurrency;
	/** @var array<int|string, array{url: string, args: array<string, mixed>}> */
	private array $requests = array();

	public function __construct( int $concurrency = 5 ) {
		$this->concurrency = max( 1, min( 10, $concurrency ) );
	}

	/**
	 * @param int|string           $key
	 * @param array<string, mixed> $args WP_Http style: method, headers, body, timeout, redirection, limit_response_size, and filename to stream the body to disk.
	 */
	public function add_request( $key, string $url, array $args = array() ): void {
		$this->requests[ $key ] = array(
			'url'  => $url,
			'args' => $args,
		);
	}

	/** @return array<int|string, array<string, mixed>|WP_Error> Responses with the keys of the requests. */
	public function execute(): array {
		$queue          = $this->requests;
		$this->requests = array();
		if ( ! function_exists( 'curl_multi_init' ) ) {
			return array_map( static fn( array $request ) => wp_remote_request( $request['url'], $request['args'] ), $queue );
		}

		$responses = array();
		$multi     = self::$multi ??= curl_multi_init();
		$active    = array();
		$headers   = array();
		$files     = array();

		foreach ( $queue as $key => $request ) {
			// Honour WP_HTTP_BLOCK_EXTERNAL like every other WordPress request.
			if ( class_exists( '\WP_Http' ) && ( new \WP_Http() )->block_request( $request['url'] ) ) {
				$responses[ $key ] = new WP_Error( 'http_request_not_executed', 'User has blocked requests through HTTP.' );
				unset( $queue[ $key ] );
			}
		}

		do {
			for ( $free = $this->concurrency - count( $active ); $queue && $free > 0; --$free ) {
				$key             = array_key_first( $queue );
				$request         = $queue[ $key ];
				$headers[ $key ] = array();
				$handle          = self::create_handle( $request['url'], $request['args'], $headers[ $key ] );
				unset( $queue[ $key ] );
				if ( isset( $request['args']['filename'] ) ) {
					$file = fopen( $request['args']['filename'], 'wb' );
					if ( false === $file ) {
						$responses[ $key ] = new WP_Error( 'http_request_failed', 'Could not open the file to download to.' );
						continue;
					}
					$files[ $key ] = $file;
					curl_setopt( $handle, CURLOPT_FILE, $file );
				}
				curl_multi_add_handle( $multi, $handle );
				$active[ spl_object_id( $handle ) ] = array( $key, $handle );
			}

			curl_multi_exec( $multi, $running );
			$finished = false;
			for ( $done = curl_multi_info_read( $multi ); $done; $done = curl_multi_info_read( $multi ) ) {
				$finished          = true;
				$handle            = $done['handle'];
				list( $key )       = $active[ spl_object_id( $handle ) ];
				$responses[ $key ] = CURLE_OK === $done['result']
					? array(
						'body'     => isset( $files[ $key ] ) ? '' : (string) curl_multi_getcontent( $handle ),
						'response' => array(
							'code'    => (int) curl_getinfo( $handle, CURLINFO_HTTP_CODE ),
							'message' => '',
						),
						'headers'  => $headers[ $key ],
					)
					: new WP_Error( 'http_request_failed', sprintf( 'cURL error %d: %s', $done['result'], curl_error( $handle ) ) );
				curl_multi_remove_handle( $multi, $handle );
				curl_close( $handle );
				if ( isset( $files[ $key ] ) ) {
					fclose( $files[ $key ] );
				}
				unset( $active[ spl_object_id( $handle ) ] );
			}
			// A finished request makes room for the next one, so wait only when there was none.
			if ( ! $finished && $running ) {
				curl_multi_select( $multi, 0.5 );
			}
		} while ( $queue || $active );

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
	 * @param array<string, mixed>  $args
	 * @param array<string, string> $response_headers
	 */
	private static function create_handle( string $url, array $args, array &$response_headers ): \CurlHandle {
		$handle = curl_init( $url );
		if ( false === $handle ) {
			throw new \RuntimeException( 'cURL is unavailable.' );
		}
		$method  = strtoupper( (string) ( $args['method'] ?? 'GET' ) );
		$headers = array();
		foreach ( $args['headers'] ?? array() as $name => $value ) {
			$headers[] = $name . ': ' . $value;
		}
		$options = array(
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_FOLLOWLOCATION => ( $args['redirection'] ?? 3 ) > 0,
			CURLOPT_MAXREDIRS      => (int) ( $args['redirection'] ?? 3 ),
			CURLOPT_TIMEOUT        => (int) ( $args['timeout'] ?? 30 ),
			CURLOPT_CONNECTTIMEOUT => 10,
			CURLOPT_USERAGENT      => (string) ( $args['user-agent'] ?? 'Notion-to-WordPress' ),
			CURLOPT_SSL_VERIFYPEER => true,
			CURLOPT_SSL_VERIFYHOST => 2,
			CURLOPT_ENCODING       => '',
			CURLOPT_CUSTOMREQUEST  => $method,
			CURLOPT_HTTPHEADER     => $headers,
			CURLOPT_PROTOCOLS      => CURLPROTO_HTTP | CURLPROTO_HTTPS,
			CURLOPT_HEADERFUNCTION => static function ( $curl, string $line ) use ( &$response_headers ): int {
				unset( $curl );
				$parts = explode( ':', $line, 2 );
				if ( 2 === count( $parts ) ) {
					$response_headers[ strtolower( trim( $parts[0] ) ) ] = trim( $parts[1] );
				}
				return strlen( $line );
			},
		);
		if ( isset( $args['body'] ) && 'GET' !== $method ) {
			$options[ CURLOPT_POSTFIELDS ] = (string) $args['body'];
		}
		if ( ! empty( $args['limit_response_size'] ) ) {
			$limit                               = (int) $args['limit_response_size'];
			$options[ CURLOPT_MAXFILESIZE ]      = $limit;
			$options[ CURLOPT_NOPROGRESS ]       = false;
			$options[ CURLOPT_PROGRESSFUNCTION ] = static fn( $curl, $total, $received ): int => $received > $limit ? 1 : 0;
		}
		$ca_bundle = defined( 'WPINC' ) ? ABSPATH . WPINC . '/certificates/ca-bundle.crt' : '';
		if ( '' !== $ca_bundle && is_readable( $ca_bundle ) ) {
			$options[ CURLOPT_CAINFO ] = $ca_bundle;
		}

		// The same proxy settings (WP_PROXY_HOST ...) and hook that WordPress applies to its own requests.
		if ( class_exists( '\WP_HTTP_Proxy' ) ) {
			$proxy = new \WP_HTTP_Proxy();
			if ( $proxy->is_enabled() && $proxy->send_through_proxy( $url ) ) {
				$options[ CURLOPT_PROXY ]     = $proxy->host();
				$options[ CURLOPT_PROXYPORT ] = (int) $proxy->port();
				if ( $proxy->use_authentication() ) {
					$options[ CURLOPT_PROXYAUTH ]    = CURLAUTH_ANY;
					$options[ CURLOPT_PROXYUSERPWD ] = $proxy->authentication();
				}
			}
		}
		curl_setopt_array( $handle, $options );
		if ( function_exists( 'do_action_ref_array' ) ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- WordPress core hook, fired exactly as WP_Http_Curl does.
			do_action_ref_array( 'http_api_curl', array( &$handle, $args, $url ) );
		}
		return $handle;
	}
}
