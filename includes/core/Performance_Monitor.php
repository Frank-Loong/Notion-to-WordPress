<?php
declare(strict_types=1);

namespace NTWP\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Performance_Monitor {
	/** @var array<string, float> */
	private static array $timers = array();

	public static function start_timer( string $name ): void {
		self::$timers[ $name ] = microtime( true );
	}

	public static function end_timer( string $name ): float {
		if ( ! isset( self::$timers[ $name ] ) ) {
			return 0.0;
		}
		$elapsed = microtime( true ) - self::$timers[ $name ];
		unset( self::$timers[ $name ] );
		return $elapsed;
	}

	/** @param mixed $value */
	public static function record_custom_metric( string $name, $value ): void {
		unset( $name, $value );
	}

	public static function record_db_operation( string $op, int $affected = 0, float $time = 0.0 ): void {
		unset( $op, $affected, $time );
	}

	public static function record_api_call( string $endpoint, float $duration = 0.0, bool $success = true ): void {
		unset( $endpoint, $duration, $success );
	}

	/** @return array<string, mixed> */
	public static function get_metrics(): array {
		return array();
	}

	public static function reset_stats(): void {
		self::$timers = array();
	}

	/** @return array<string, mixed> */
	public static function get_performance_config(): array {
		$options = get_option( 'notion_to_wordpress_options', array() );
		return array(
			'api_page_size'           => $options['api_page_size'] ?? 100,
			'concurrent_requests'     => $options['concurrent_requests'] ?? 5,
			'batch_size'              => $options['batch_size'] ?? 20,
			'log_buffer_size'         => $options['log_buffer_size'] ?? 50,
			'enable_performance_mode' => $options['enable_performance_mode'] ?? 1,
		);
	}
}
