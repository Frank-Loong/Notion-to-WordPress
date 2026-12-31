<?php
declare(strict_types=1);

namespace Foldship\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Writes one file a day to a folder below the uploads. */
class Logger {
	const DEBUG_LEVEL_NONE    = 0;
	const DEBUG_LEVEL_ERROR   = 1;
	const DEBUG_LEVEL_WARNING = 2;
	const DEBUG_LEVEL_INFO    = 3;
	const DEBUG_LEVEL_DEBUG   = 4;

	/** Characters of one message; bytes of a file before a new one is started, and shown in the settings. */
	private const MAX_MESSAGE = 10000;
	private const MAX_FILE    = 5 * MB_IN_BYTES;
	private const MAX_SHOWN   = MB_IN_BYTES;
	/** Files of one day that are kept. */
	private const MAX_FILES = 10;

	private static int $level = self::DEBUG_LEVEL_ERROR;
	/** @var array<string, int> When each message was written, to leave out repetitions. */
	private static array $written = array();

	public static function init(): void {
		self::$level = (int) Settings::get( 'debug_level' );
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			self::$level = max( self::$level, self::DEBUG_LEVEL_ERROR );
		}
	}

	public static function error_log( string $message, string $source = 'Notion Error' ): void {
		if ( self::write( $message, $source, self::DEBUG_LEVEL_ERROR ) && defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			error_log( $source . ': ' . $message ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions -- Asked for with WP_DEBUG.
		}
	}

	public static function warning_log( string $message, string $source = 'Notion Warning' ): void {
		self::write( $message, $source, self::DEBUG_LEVEL_WARNING );
	}

	public static function info_log( string $message, string $source = 'Notion Info' ): void {
		self::write( $message, $source, self::DEBUG_LEVEL_INFO );
	}

	public static function debug_log( string $message, string $source = 'Notion Debug' ): void {
		self::write( $message, $source, self::DEBUG_LEVEL_DEBUG );
	}

	private static function write( string $message, string $source, int $level ): bool {
		$key = md5( $message );
		if ( self::$level < $level || time() - ( self::$written[ $key ] ?? 0 ) < MINUTE_IN_SECONDS ) {
			return false;
		}
		self::$written[ $key ] = time();

		$folder = self::folder();
		if ( ! is_dir( $folder ) ) {
			wp_mkdir_p( $folder );
			file_put_contents( $folder . '/.htaccess', "Options -Indexes\nRequire all denied" );
			file_put_contents( $folder . '/index.php', '<?php // Silence is golden.' );
		}
		// The hash keeps the address secret on servers that ignore .htaccess.
		$name   = 'debug-' . wp_date( 'Y-m-d' ) . '-' . substr( wp_hash( 'foldship-log' ), 0, 16 ) . '-';
		$files  = array_values( array_filter( self::get_log_files(), static fn( string $file ): bool => str_starts_with( $file, $name ) ) );
		$number = $files ? (int) substr( $files[0], strlen( $name ) ) : 1;
		clearstatcache();
		if ( $files && (int) filesize( $folder . '/' . $files[0] ) > self::MAX_FILE ) {
			++$number;
			foreach ( array_slice( $files, self::MAX_FILES - 1 ) as $file ) {
				wp_delete_file( $folder . '/' . $file );
			}
		}
		$file = sprintf( '%s/%s%03d.log', $folder, $name, $number );
		return false !== file_put_contents( $file, wp_date( 'Y-m-d H:i:s' ) . " $source: " . mb_substr( $message, 0, self::MAX_MESSAGE ) . PHP_EOL, FILE_APPEND | LOCK_EX );
	}

	/** Continue with the files of a folder that had another name. */
	public static function move_folder( string $old ): void {
		if ( is_dir( $old ) && ! is_dir( self::folder() ) ) {
			self::filesystem()->move( $old, self::folder() );
		}
	}

	private static function filesystem(): \WP_Filesystem_Direct {
		require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
		require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';
		return new \WP_Filesystem_Direct( null );
	}

	private static function folder(): string {
		return wp_upload_dir()['basedir'] . '/foldship-logs';
	}

	/** @return array<int, string> Names, newest first. */
	public static function get_log_files(): array {
		$files = is_dir( self::folder() ) ? scandir( self::folder(), SCANDIR_SORT_DESCENDING ) : array();
		return array_values( array_filter( $files ? $files : array(), static fn( string $file ): bool => str_ends_with( $file, '.log' ) ) );
	}

	/** The end of a log file, or null when there is no such file. */
	public static function get_log_content( string $name ): ?string {
		if ( ! in_array( $name, self::get_log_files(), true ) ) {
			return null;
		}
		$file  = self::folder() . '/' . $name;
		$start = (int) filesize( $file ) - self::MAX_SHOWN;
		$text  = (string) file_get_contents( $file, false, null, max( 0, $start ) );
		// Begin with a complete line.
		return $start > 0 ? substr( $text, (int) strpos( $text, "\n" ) + 1 ) : $text;
	}

	public static function clear_logs(): bool {
		foreach ( self::get_log_files() as $file ) {
			wp_delete_file( self::folder() . '/' . $file );
		}
		return ! self::get_log_files();
	}

	public static function delete_log_directory(): void {
		self::filesystem()->delete( self::folder(), true );
	}

	/** Remove files that are older than the settings allow. Runs once a day. */
	public static function run_log_cleanup(): void {
		$days = (int) Settings::get( 'log_retention_days' );
		foreach ( $days > 0 ? self::get_log_files() : array() as $file ) {
			if ( (int) filemtime( self::folder() . '/' . $file ) < time() - $days * DAY_IN_SECONDS ) {
				wp_delete_file( self::folder() . '/' . $file );
			}
		}
	}
}
