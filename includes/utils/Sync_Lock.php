<?php
declare(strict_types=1);

namespace Foldship\Utils;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Site-wide lock: scheduled, manual and webhook syncs never run at the same time.
 *
 * It lives in one options row and is taken with a single atomic statement. A
 * holder that dies without releasing it loses it after TTL seconds.
 */
class Sync_Lock {

	public const OPTION = 'foldship_sync_lock';
	private const TTL   = 600;

	private string $value = '';

	public function acquire(): bool {
		global $wpdb;
		$value = self::new_value();
		$wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", self::OPTION, $value ) );
		if ( 1 !== (int) $wpdb->rows_affected ) {
			$current = (string) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::OPTION ) );
			if ( (int) $current > time() || ! $this->replace( $current, $value ) ) {
				return false;
			}
		}
		$this->value = $value;
		register_shutdown_function( array( $this, 'release' ) );
		return true;
	}

	/** Extend the lock. Returns false when another process has taken it over. */
	public function refresh(): bool {
		if ( '' === $this->value ) {
			return false;
		}
		if ( (int) $this->value > time() + self::TTL - 30 ) {
			return true;
		}
		$value = self::new_value();
		if ( ! $this->replace( $this->value, $value ) ) {
			$this->value = '';
			return false;
		}
		$this->value = $value;
		return true;
	}

	public function release(): void {
		global $wpdb;
		if ( '' !== $this->value ) {
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s", self::OPTION, $this->value ) );
			$this->value = '';
		}
	}

	private function replace( string $old_value, string $new_value ): bool {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", $new_value, self::OPTION, $old_value ) );
		return 1 === (int) $wpdb->rows_affected;
	}

	private static function new_value(): string {
		return ( time() + self::TTL ) . '|' . wp_generate_password( 12, false );
	}
}
