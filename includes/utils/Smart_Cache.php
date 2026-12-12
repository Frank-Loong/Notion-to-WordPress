<?php
declare(strict_types=1);

namespace NTWP\Utils;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Smart_Cache {
	private const CACHE_TTL = array(
		'user_info'          => 3600,
		'database_structure' => 1800,
		'page_content'       => 300,
		'api_response'       => 60,
	);

	private const L1_TTL            = 60;
	private const L1_LIMIT          = 100;
	private const L1_SIZE_THRESHOLD = 10240;

	/** @var array<string, array{data: mixed, timestamp: int}> */
	private static array $l1_cache = array();

	/** @var array<string, int> */
	private static array $stats = array(
		'hits'   => 0,
		'misses' => 0,
		'sets'   => 0,
	);

	/** @param array<string, mixed> $params */
	public static function generate_cache_key( string $type, string $identifier, array $params = array() ): string {
		$key = 'notion_cache_' . $type . '_' . $identifier;
		return empty( $params ) ? $key : $key . '_' . md5( serialize( $params ) );
	}

	public static function is_cache_enabled(): bool {
		$options = get_option( 'notion_to_wordpress_options', array() );
		return (bool) ( $options['enable_smart_cache'] ?? true );
	}

	/**
	 * @param array<string, mixed> $params
	 * @return mixed
	 */
	public static function get_tiered( string $type, string $identifier, array $params = array() ) {
		if ( ! self::is_cache_enabled() ) {
			return false;
		}
		$key = self::generate_cache_key( $type, $identifier, $params );
		if ( isset( self::$l1_cache[ $key ] ) ) {
			if ( time() - self::$l1_cache[ $key ]['timestamp'] < self::L1_TTL ) {
				++self::$stats['hits'];
				return self::$l1_cache[ $key ]['data'];
			}
			unset( self::$l1_cache[ $key ] );
		}

		$raw = get_transient( $key );
		if ( ! is_array( $raw ) ) {
			++self::$stats['misses'];
			return false;
		}
		if ( isset( $raw['timestamp'], $raw['ttl'] ) && ( time() - (int) $raw['timestamp'] ) > (int) $raw['ttl'] ) {
			delete_transient( $key );
			++self::$stats['misses'];
			return false;
		}
		$data = $raw['data'] ?? $raw;
		++self::$stats['hits'];
		self::set_l1( $key, $data );
		return $data;
	}

	/**
	 * @param mixed                $data
	 * @param array<string, mixed> $params
	 */
	public static function set_tiered( string $type, string $identifier, $data, array $params = array(), ?int $custom_ttl = null ): bool {
		if ( ! self::is_cache_enabled() ) {
			return false;
		}
		$key = self::generate_cache_key( $type, $identifier, $params );
		$ttl = $custom_ttl ?? ( self::CACHE_TTL[ $type ] ?? 300 );
		if ( strlen( serialize( $data ) ) < self::L1_SIZE_THRESHOLD ) {
			self::set_l1( $key, $data );
		}
		$saved = set_transient(
			$key,
			array(
				'data'      => $data,
				'timestamp' => time(),
				'ttl'       => $ttl,
			),
			$ttl
		);
		if ( $saved ) {
			++self::$stats['sets'];
		}
		return $saved;
	}

	/** @param mixed $data */
	private static function set_l1( string $key, $data ): void {
		if ( count( self::$l1_cache ) >= self::L1_LIMIT ) {
			unset( self::$l1_cache[ array_key_first( self::$l1_cache ) ] );
		}
		self::$l1_cache[ $key ] = array(
			'data'      => $data,
			'timestamp' => time(),
		);
	}

	public static function clear_all(): int {
		global $wpdb;
		self::$l1_cache = array();
		self::$stats    = array( 'hits' => 0, 'misses' => 0, 'sets' => 0 );
		$deleted        = $wpdb->query(
			"DELETE FROM {$wpdb->options}
             WHERE option_name LIKE '_transient_notion_cache_%'
             OR option_name LIKE '_transient_timeout_notion_cache_%'"
		);
		return (int) $deleted;
	}

	/** @return array<string, int|float> */
	public static function get_cache_stats(): array {
		$total = self::$stats['hits'] + self::$stats['misses'];
		return self::$stats + array(
			'hit_rate' => $total > 0 ? round( ( self::$stats['hits'] / $total ) * 100, 2 ) : 0,
			'size'     => count( self::$l1_cache ),
		);
	}

	/** @return array<string, mixed> */
	public static function get_tiered_stats(): array {
		return array(
			'l1_size' => count( self::$l1_cache ),
			'stats'   => self::get_cache_stats(),
		);
	}
}
