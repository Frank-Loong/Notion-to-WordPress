<?php
declare(strict_types=1);

namespace Foldship\Framework;

final class Autoloader {

	private static string $plugin_path = '';

	private const ROOTS = array(
		'Admin'     => 'admin',
		'Core'      => 'includes/core',
		'Framework' => 'includes/framework',
		'Handlers'  => 'includes/handlers',
		'Services'  => 'includes/services',
		'Utils'     => 'includes/utils',
	);

	public static function register( string $plugin_path ): void {
		self::$plugin_path = rtrim( $plugin_path, '/\\' ) . DIRECTORY_SEPARATOR;
		spl_autoload_register( array( self::class, 'load' ) );
	}

	public static function load( string $class_name ): void {
		$prefix = 'Foldship\\';
		if ( 0 !== strpos( $class_name, $prefix ) ) {
			return;
		}

		$parts = explode( '\\', substr( $class_name, strlen( $prefix ) ) );
		if ( ! isset( self::ROOTS[ $parts[0] ] ) ) {
			return;
		}

		$class_parts = array_slice( $parts, 1 );
		if ( empty( $class_parts ) ) {
			return;
		}
		foreach ( $class_parts as $part ) {
			if ( ! preg_match( '/^[A-Za-z0-9_]+$/', $part ) ) {
				return;
			}
		}

		$file = self::$plugin_path . self::ROOTS[ $parts[0] ] . DIRECTORY_SEPARATOR . implode( DIRECTORY_SEPARATOR, $class_parts ) . '.php';
		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
}
