<?php
declare(strict_types=1);

namespace Foldship\Handlers;

use Foldship\Core\Logger;
use Foldship\Core\Settings;
use Foldship\Services\API;
use Foldship\Services\Database_Config;
use Foldship\Services\Sync_Manager;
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

	public const PROCESS_HOOK = 'foldship_process_webhook_events';

	/** Unix times of the last accepted event and the last refusal, and the reason for the latter. */
	private const LAST_OPTION  = 'foldship_webhook_last';
	private const EVENT_PREFIX = 'foldship_evt_';
	private const BATCH        = 200;
	/** Notion repeats failed deliveries for about a day. */
	private const MAX_EVENT_AGE  = 2 * DAY_IN_SECONDS;
	private const MAX_CLOCK_SKEW = 5 * MINUTE_IN_SECONDS;

	/** Address for Notion. The random part keeps it secret. */
	public static function url(): string {
		return rest_url( 'foldship/v1/webhook/' . rawurlencode( (string) Settings::get( 'webhook_token' ) ) );
	}

	/** @return array{token: string, event: int, refused: int, reason: string} What the settings page shows. */
	public static function state(): array {
		return array( 'token' => (string) Settings::get( 'webhook_verify_token' ) ) + self::last();
	}

	/** @return array{event: int, refused: int, reason: string} */
	private static function last(): array {
		$last = (array) get_option( self::LAST_OPTION, array() );
		return array(
			'event'   => (int) ( $last['event'] ?? 0 ),
			'refused' => (int) ( $last['refused'] ?? 0 ),
			'reason'  => (string) ( $last['reason'] ?? '' ),
		);
	}

	public static function set_token( string $token ): void {
		Settings::update( array( 'webhook_verify_token' => $token ) );
		delete_option( self::LAST_OPTION );
	}

	/** Why the address cannot be reached, or an empty string. Notion itself only says that it failed. */
	public static function find_obstacle(): string {
		$response = wp_remote_post(
			self::url(),
			array(
				'timeout'   => 10,
				'headers'   => array( 'Content-Type' => 'application/json' ),
				'body'      => '{"challenge":"foldship"}',
				/** This filter is documented in wp-includes/class-wp-http-streams.php */
				'sslverify' => apply_filters( 'https_local_ssl_verify', false ),
			)
		);
		if ( is_wp_error( $response ) ) {
			return $response->get_error_message();
		}
		$answer = json_decode( wp_remote_retrieve_body( $response ), true );
		return 'foldship' === ( $answer['challenge'] ?? '' ) ? '' : 'HTTP ' . wp_remote_retrieve_response_code( $response );
	}

	public function register_routes(): void {
		$settings = Settings::all();
		if ( ! $settings['webhook_enabled'] || '' === $settings['webhook_token'] ) {
			return;
		}
		register_rest_route(
			'foldship/v1',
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
		$settings = Settings::all();
		$token    = (string) $settings['webhook_token'];
		if ( '' === $token || ! hash_equals( $token, (string) ( $request['token'] ?? '' ) ) ) {
			return self::reject( 'Token mismatch', 403 );
		}
		if ( ! self::is_ip_allowed( (string) $settings['webhook_ip_whitelist'] ) ) {
			return self::refuse( __( 'The sender’s IP address is not allowed.', 'foldship' ), 403 );
		}

		$body = $request->get_json_params();
		if ( ! is_array( $body ) || ! $body ) {
			return self::refuse( __( 'The request is not JSON.', 'foldship' ), 400 );
		}
		if ( isset( $body['verification_token'] ) && ! isset( $body['type'] ) ) {
			// Notion sends this when a subscription is created. It is also the signing key, so once events
			// have arrived with it, it is only replaced after an administrator has asked for that.
			$key    = sanitize_text_field( (string) $body['verification_token'] );
			$stored = (string) $settings['webhook_verify_token'];
			if ( '' === $key || ( '' !== $stored && self::last()['event'] > 0 && ! hash_equals( $stored, $key ) ) ) {
				return self::refuse( __( 'Another verification token is in use. To replace it, click “Receive a new one”, then send it again in Notion.', 'foldship' ), 403 );
			}
			if ( $key !== $stored ) {
				self::set_token( $key );
			}
			Logger::info_log( 'The verification token has arrived', 'Notion Webhook' );
			return new WP_REST_Response( array( 'verification_token' => $body['verification_token'] ), 200 );
		}
		if ( isset( $body['challenge'] ) ) {
			return new WP_REST_Response( array( 'challenge' => $body['challenge'] ), 200 );
		}
		// Buttons and automations of a database send the page itself. They cannot sign, so only the secret
		// address protects them; like every event, this one just makes the plugin read the page.
		$is_action = ! isset( $body['type'] ) && 'page' === ( $body['data']['object'] ?? '' ) && is_string( $body['data']['id'] ?? null );
		if ( $settings['webhook_signature_verification'] && ! $is_action ) {
			$verified = $this->verify_signature( $request, (string) $settings['webhook_verify_token'] );
			if ( is_wp_error( $verified ) ) {
				return self::refuse( $verified->get_error_message(), 403 );
			}
		}

		$type = $is_action ? 'page.action' : (string) ( $body['type'] ?? $body['event']['type'] ?? '' );
		if ( '' === $type ) {
			return self::refuse( __( 'The notification does not name its event type.', 'foldship' ), 400 );
		}
		if ( ! preg_match( '/^(page|block|database|data_source)\./', $type ) ) {
			return new WP_REST_Response(
				array(
					'status'     => 'ignored',
					'event_type' => $type,
				),
				200
			);
		}
		$timestamp = $this->parse_event_timestamp( $body['timestamp'] ?? $body['event']['timestamp'] ?? null );
		if ( null !== $timestamp && ( time() - $timestamp > self::MAX_EVENT_AGE || $timestamp - time() > self::MAX_CLOCK_SKEW ) ) {
			return self::refuse( __( 'The time of the notification is too far from the time of the server.', 'foldship' ), 403 );
		}
		if ( time() - self::last()['event'] >= MINUTE_IN_SECONDS ) {
			update_option( self::LAST_OPTION, array( 'event' => time() ), false );
		}

		$this->queue_event( $body, (string) $request->get_body() );
		return new WP_REST_Response(
			array( 'status' => 'success' ),
			200
		);
	}

	/** Like reject(), and the settings page shows the reason. */
	private static function refuse( string $message, int $status ): WP_REST_Response {
		update_option(
			self::LAST_OPTION,
			array(
				'refused' => time(),
				'reason'  => $message,
			) + self::last(),
			false
		);
		return self::reject( $message, $status );
	}

	private static function reject( string $message, int $status ): WP_REST_Response {
		Logger::warning_log( 'Notification refused: ' . $message, 'Notion Webhook' );
		return new WP_REST_Response(
			array(
				'status'  => 'error',
				'message' => $message,
			),
			$status
		);
	}

	// ==================== Queue ====================

	/** @param array<string, mixed> $body */
	private function queue_event( array $body, string $raw ): void {
		$parent = $body['data']['parent'] ?? $body['event']['data']['parent'] ?? array();
		// One row per event: add_option() is atomic, so a repeated delivery is stored once.
		add_option(
			self::EVENT_PREFIX . md5( (string) ( $body['id'] ?? $body['event']['id'] ?? $body['source']['event_id'] ?? $raw ) ),
			array(
				'page'     => Database_Config::normalize_hex_id( $this->extract_page_id( $body ) ),
				'parent'   => Database_Config::normalize_hex_id( (string) ( 'page' === ( $parent['type'] ?? '' ) ? $parent['id'] ?? '' : $parent['page_id'] ?? '' ) ),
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
		$settings = Settings::all();
		$api      = new API( (string) $settings['notion_api_key'] );
		$events   = self::load_events();
		while ( $events ) {
			list( $pages, $databases ) = self::group_events( $events, $api );
			try {
				foreach ( $pages as $database_id => $ids ) {
					if ( ! Sync_Manager::sync_pages( $api, (string) $database_id, $ids ) ) {
						self::schedule( MINUTE_IN_SECONDS );
						return;
					}
				}
				foreach ( $databases as $database_id ) {
					if ( ! Sync_Manager::sync_database( $api, $database_id, (bool) $settings['webhook_incremental_sync'], (bool) $settings['webhook_check_deletions'] ) ) {
						self::schedule( MINUTE_IN_SECONDS );
						return;
					}
				}
			} catch ( Throwable $error ) {
				Logger::error_log( 'Events could not be processed and will be tried again: ' . $error->getMessage(), 'Notion Webhook' );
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
	 * @return array{0: array<string, array<string, int>>, 1: array<string, string>} Pages by database, and whole databases.
	 */
	private static function group_events( array $events, API $api ): array {
		$pages     = array();
		$databases = array();
		foreach ( $events as $event ) {
			$parent   = 0;
			$database = Database_Config::find( $event['database'] ) ?? Database_Config::find( $event['page'] );
			if ( '' === $event['page'] ) {
				if ( null !== $database ) {
					$databases[ $database['id'] ] = $database['id'];
				}
				continue;
			}
			$page_post_id = null;
			if ( null === $database ) {
				// A child page belongs to the database of its parent.
				$parent       = '' === $event['parent'] ? 0 : Integrator::get_post_by_notion_id( $event['parent'] );
				$page_post_id = $parent > 0 ? null : Integrator::get_post_by_notion_id( $event['page'] );
				$post_id      = $parent > 0 ? $parent : (int) $page_post_id;
				$database     = $post_id > 0 ? Database_Config::find( (string) get_post_meta( $post_id, Database_Config::META_DATABASE_ID, true ) ) : null;
			}
			if ( null === $database && '' !== $event['database'] ) {
				// Newer events name the data source, the settings name the database.
				try {
					$database = Database_Config::find( (string) ( $api->get_page( $event['page'] )['parent']['database_id'] ?? '' ) );
				} catch ( Throwable $error ) {
					Logger::warning_log( 'The database of a page could not be read: ' . $error->getMessage(), 'Notion Webhook' );
				}
			}
			if ( null === $database ) {
				Logger::info_log( 'Ignored an event for a page outside of the databases in the settings: ' . $event['page'], 'Notion Webhook' );
				continue;
			}
			if ( $parent > 0 ) {
				$pages[ $database['id'] ][ $event['page'] ] = $parent;
			} else {
				$page_post_id                             ??= Integrator::get_post_by_notion_id( $event['page'] );
				$pages[ $database['id'] ][ $event['page'] ] = $page_post_id > 0 ? (int) get_post_meta( $page_post_id, '_notion_parent_post_id', true ) : 0;
			}
		}
		return array( $pages, $databases );
	}

	// ==================== Payload ====================

	/** @param array<string, mixed> $body */
	private function extract_page_id( array $body ): string {
		$entity = $body['entity'] ?? $body['event']['entity'] ?? array();
		if ( 'page' === ( $entity['type'] ?? '' ) ) {
			return (string) ( $entity['id'] ?? '' );
		}
		$type       = $entity['type'] ?? '';
		$parent     = $body['data']['parent'] ?? array();
		$object     = $body['data']['object'] ?? '';
		$candidates = array(
			$body['data']['page_id'] ?? '',
			$body['event']['data']['page_id'] ?? '',
			$body['page']['id'] ?? '',
			'page' === $object ? ( $body['data']['id'] ?? '' ) : '',
			'block' === $type && 'page' === ( $parent['type'] ?? '' ) ? ( $parent['id'] ?? '' ) : '',
		);
		foreach ( $candidates as $id ) {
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
		foreach ( array( $payload, $payload['event'] ?? array() ) as $event ) {
			// Notion also calls an embedded database a block.
			if ( in_array( $event['entity']['type'] ?? '', array( 'database', 'data_source' ), true ) || preg_match( '/^(database|data_source)\./', (string) ( $event['type'] ?? '' ) ) ) {
				$candidates[] = $event['entity']['id'] ?? '';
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
			return new WP_Error( 'missing_key', __( 'There is no verification token to check the signature with. Send the token again in Notion.', 'foldship' ) );
		}
		$expected = 'sha256=' . hash_hmac( 'sha256', (string) $request->get_body(), $key );
		if ( ! hash_equals( $expected, (string) $request->get_header( 'x-notion-signature' ) ) ) {
			return new WP_Error( 'invalid_signature', __( 'The signature is wrong. If you created a new subscription in Notion, click “Receive a new one”.', 'foldship' ) );
		}
		return true;
	}

	private static function is_ip_allowed( string $whitelist ): bool {
		$ranges = preg_split( '/[\s,]+/', $whitelist, -1, PREG_SPLIT_NO_EMPTY );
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
