<?php
declare(strict_types=1);

namespace NTWP\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Logger {
	const DEBUG_LEVEL_NONE    = 0;
	const DEBUG_LEVEL_ERROR   = 1;
	const DEBUG_LEVEL_WARNING = 2;
	const DEBUG_LEVEL_INFO    = 3;
	const DEBUG_LEVEL_DEBUG   = 4;

	const MAX_LOG_CONTENT_LENGTH   = 10000;
	const MAX_HTML_CONTENT_LENGTH  = 1000;
	const MAX_HTML_TRUNCATE_LENGTH = 500;
	const MAX_ARRAY_CONTENT_LENGTH = 2000;
	const LOG_READ_CHUNK_SIZE      = 1048576;

	private static int $debug_level = self::DEBUG_LEVEL_ERROR;

	public static function init(): void {
		$options           = get_option( 'notion_to_wordpress_options', array() );
		self::$debug_level = isset( $options['debug_level'] ) ? (int) $options['debug_level'] : self::DEBUG_LEVEL_ERROR;
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG === true && self::$debug_level < self::DEBUG_LEVEL_ERROR ) {
			self::$debug_level = self::DEBUG_LEVEL_ERROR;
		}
	}

	public static function debug_log( $data, string $prefix = 'Notion Debug', int $level = self::DEBUG_LEVEL_DEBUG ): void {
		if ( self::$debug_level < $level ) {
			return;
		}

		static $last_messages = array();
		$message_key          = md5( is_string( $data ) ? $data : serialize( $data ) );
		$current_time         = time();
		if ( isset( $last_messages[ $message_key ] ) && ( $current_time - $last_messages[ $message_key ] ) < 60 ) {
			return;
		}
		$last_messages[ $message_key ] = $current_time;

		$log_content = is_array( $data ) || is_object( $data ) ? print_r( $data, true ) : (string) $data;
		if ( strlen( $log_content ) > self::MAX_LOG_CONTENT_LENGTH ) {
			$log_content = substr( $log_content, 0, self::MAX_LOG_CONTENT_LENGTH ) . '... [日志内容已截断]';
		}

		$filtered = self::filter_sensitive_content( $log_content, $level );
		$line     = wp_date( 'Y-m-d H:i:s' ) . ' ' . $prefix . ': ' . $filtered;

		if ( $level === self::DEBUG_LEVEL_ERROR && defined( 'WP_DEBUG' ) && WP_DEBUG === true ) {
			error_log( $line );
		}
		self::log_to_file( $line );
	}

	public static function error_log( $data, string $prefix = 'Notion Error' ): void {
		self::debug_log( $data, $prefix, self::DEBUG_LEVEL_ERROR );
	}

	public static function info_log( $data, string $prefix = 'Notion Info' ): void {
		self::debug_log( $data, $prefix, self::DEBUG_LEVEL_INFO );
	}

	public static function warning_log( $data, string $prefix = 'Notion Warning' ): void {
		self::debug_log( $data, $prefix, self::DEBUG_LEVEL_WARNING );
	}

	private static function filter_sensitive_content( string $content, int $level ): string {
		if ( $level <= self::DEBUG_LEVEL_ERROR ) {
			return $content;
		}
		if ( preg_match( '/<[^>]+>/', $content ) && strlen( $content ) > self::MAX_HTML_CONTENT_LENGTH ) {
			$content = preg_replace( '/<[^>]+>/', '[HTML标签已过滤]', $content ) ?? $content;
			if ( strlen( $content ) > self::MAX_HTML_TRUNCATE_LENGTH ) {
				$content = substr( $content, 0, self::MAX_HTML_TRUNCATE_LENGTH ) . '... [HTML内容已过滤]';
			}
		}
		if ( strpos( $content, 'Array' ) === 0 && strlen( $content ) > self::MAX_ARRAY_CONTENT_LENGTH ) {
			$content = '[数组内容已过滤，长度: ' . strlen( $content ) . ' 字符]';
		}
		return $content;
	}

	private static function log_dir(): string {
		$upload_dir = wp_upload_dir();
		return $upload_dir['basedir'] . '/notion-to-wordpress-logs';
	}

	private static function log_to_file( string $message ): void {
		if ( self::$debug_level === self::DEBUG_LEVEL_NONE ) {
			return;
		}

		static $log_dir  = null;
		static $log_file = null;

		if ( $log_dir === null ) {
			$log_dir = self::log_dir();
			if ( ! file_exists( $log_dir ) ) {
				wp_mkdir_p( $log_dir );
				file_put_contents( $log_dir . '/.htaccess', "Options -Indexes\nRequire all denied" );
				file_put_contents( $log_dir . '/index.php', '<?php // Silence is golden.' );
			}
		}

		$today = wp_date( 'Y-m-d' );
		if ( $log_file === null || strpos( $log_file, $today ) === false ) {
			// The suffix keeps the address secret on servers that ignore .htaccess.
			$log_file = $log_dir . '/debug-' . $today . '-' . substr( wp_hash( 'ntwp-log' ), 0, 16 ) . '.log';
			$options  = get_option( 'notion_to_wordpress_options', array() );
			$max_size = (int) ( $options['max_log_size'] ?? 5242880 );
			if ( file_exists( $log_file ) && (int) filesize( $log_file ) > $max_size ) {
				self::rotate_log_file( $log_file, (int) ( $options['max_log_files'] ?? 10 ) );
			}
		}

		$fp = fopen( $log_file, 'a' );
		if ( $fp ) {
			flock( $fp, LOCK_EX );
			fwrite( $fp, $message . PHP_EOL );
			flock( $fp, LOCK_UN );
			fclose( $fp );
		}
	}

	private static function rotate_log_file( string $log_file, int $max_files ): void {
		if ( ! file_exists( $log_file ) ) {
			return;
		}
		$info      = pathinfo( $log_file );
		$base_name = $info['dirname'] . '/' . $info['filename'];
		for ( $i = $max_files - 1; $i > 0; $i-- ) {
			$old = $base_name . '.' . $i . '.log';
			if ( file_exists( $old ) ) {
				@rename( $old, $base_name . '.' . ( $i + 1 ) . '.log' );
			}
		}
		@rename( $log_file, $base_name . '.1.log' );
	}

	public static function get_log_files(): array {
		$log_dir = self::log_dir();
		if ( ! is_dir( $log_dir ) ) {
			return array();
		}
		$files = scandir( $log_dir, SCANDIR_SORT_DESCENDING );
		if ( ! is_array( $files ) ) {
			return array();
		}
		return array_values( array_filter( $files, static fn( string $file ): bool => '.log' === substr( $file, -4 ) ) );
	}

	public static function get_log_content( string $filename ): string {
		if ( strpos( $filename, '..' ) !== false || strpos( $filename, '/' ) !== false || strpos( $filename, '\\' ) !== false ) {
			return __( '无效的文件名。', 'notion-to-wordpress' );
		}
		$log_file = self::log_dir() . '/' . $filename;
		if ( file_exists( $log_file ) ) {
			$size   = (int) filesize( $log_file );
			$offset = max( 0, $size - self::LOG_READ_CHUNK_SIZE );
			return (string) file_get_contents( $log_file, false, null, $offset );
		}
		return __( '日志文件不存在。', 'notion-to-wordpress' );
	}

	public static function clear_logs(): bool {
		$log_dir = self::log_dir();
		if ( ! is_dir( $log_dir ) ) {
			return true;
		}
		foreach ( self::get_log_files() as $file ) {
			$file_path = $log_dir . '/' . $file;
			if ( is_writable( $file_path ) ) {
				unlink( $file_path );
			}
		}
		return empty( self::get_log_files() );
	}

	public static function delete_log_directory(): void {
		self::clear_logs();
		$log_dir = self::log_dir();
		foreach ( array( '.htaccess', 'index.php' ) as $file ) {
			if ( file_exists( $log_dir . '/' . $file ) ) {
				unlink( $log_dir . '/' . $file );
			}
		}
		if ( is_dir( $log_dir ) ) {
			rmdir( $log_dir );
		}
	}

	public static function run_log_cleanup(): void {
		$options        = get_option( 'notion_to_wordpress_options', array() );
		$retention_days = (int) ( $options['log_retention_days'] ?? 0 );
		if ( $retention_days <= 0 ) {
			self::info_log( __( '日志清理任务跳过：未设置保留期限。', 'notion-to-wordpress' ), 'LogCleanup' );
			return;
		}
		$log_dir = self::log_dir();
		if ( ! is_dir( $log_dir ) ) {
			self::info_log( __( '日志清理任务跳过：日志目录不存在。', 'notion-to-wordpress' ), 'LogCleanup' );
			return;
		}
		$files = glob( $log_dir . '/*.log' );
		if ( empty( $files ) ) {
			self::info_log( __( '日志清理任务跳过：没有找到日志文件。', 'notion-to-wordpress' ), 'LogCleanup' );
			return;
		}

		$cutoff        = time() - ( $retention_days * DAY_IN_SECONDS );
		$deleted_count = 0;
		foreach ( $files as $file ) {
			if ( (int) filemtime( $file ) < $cutoff && @unlink( $file ) ) {
				++$deleted_count;
			}
		}
		self::info_log( sprintf( __( '日志清理任务完成：删除了 %d 个过期日志文件。', 'notion-to-wordpress' ), $deleted_count ), 'LogCleanup' );
	}

	public static function get_debug_level(): int {
		return self::$debug_level;
	}

	public static function set_debug_level( int $level ): void {
		self::$debug_level = $level;
	}
}
