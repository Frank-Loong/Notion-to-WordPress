<?php
declare(strict_types=1);

namespace NTWP\Services;

class Database_Config {

	public const META_DATABASE_ID      = '_notion_database_id';
	private const SYNC_STATE_KEY       = 'database_sync_state';
	private const LEGACY_MIGRATION_KEY = 'database_source_migration_complete';

	public static function normalize_hex_id( string $value ): string {
		return strtolower( str_replace( '-', '', trim( $value ) ) );
	}

	/** Format a 32-char hex Notion ID as a hyphenated UUID when possible. */
	public static function format_uuid( string $value ): string {
		$hex = self::normalize_hex_id( $value );
		if ( preg_match( '/^[a-f0-9]{32}$/', $hex ) ) {
			return substr( $hex, 0, 8 ) . '-' . substr( $hex, 8, 4 ) . '-' . substr( $hex, 12, 4 ) . '-' . substr( $hex, 16, 4 ) . '-' . substr( $hex, 20, 12 );
		}
		return trim( $value );
	}

	/** Return unique non-empty ID variants (raw, unhyphenated, hyphenated). */
	public static function id_variants( string $value ): array {
		$trimmed = trim( $value );
		if ( '' === $trimmed ) {
			return array();
		}
		$variants = array(
			$trimmed,
			self::normalize_hex_id( $trimmed ),
			self::format_uuid( $trimmed ),
		);
		return array_values( array_unique( array_filter( $variants, static fn( string $v ): bool => '' !== $v ) ) );
	}

	private static function split_lines( string $raw ): array {
		$lines = preg_split( '/\r\n|\r|\n/', $raw );
		return is_array( $lines ) ? array_filter( array_map( 'trim', $lines ), static fn( string $line ): bool => '' !== $line ) : array();
	}

	/** Parse explicit layouts without relying on database titles. */
	public static function parse_embedded_views( string $raw ): array {
		$views  = array();
		$labels = array( '表格' => 'table', '画廊' => 'gallery', '列表' => 'list', '看板' => 'board' );
		foreach ( self::split_lines( $raw ) as $line ) {
			$parts = array_map( 'trim', explode( '|', $line ) );
			$id    = self::normalize_hex_id( $parts[0] );
			$view  = $labels[ $parts[1] ?? '' ] ?? ( $parts[1] ?? '' );
			if ( 2 !== count( $parts ) || ! preg_match( '/^[a-f0-9]{32}$/', $id ) || ! in_array( $view, array( 'table', 'gallery', 'list', 'board' ), true ) ) {
				throw new \InvalidArgumentException( '内嵌数据库视图格式应为：数据库ID|表格、画廊、列表或看板（每行一项）' );
			}
			$views[ $id ] = $view;
		}
		return $views;
	}

	/** Optional source view IDs, separate from local layout overrides. */
	public static function parse_embedded_view_ids( string $raw ): array {
		$views = array();
		foreach ( self::split_lines( $raw ) as $line ) {
			$parts = array_map( array( self::class, 'normalize_hex_id' ), explode( '|', $line ) );
			if ( 2 !== count( $parts ) || ! preg_match( '/^[a-f0-9]{32}$/', $parts[0] ) || ! preg_match( '/^[a-f0-9]{32}$/', $parts[1] ) ) {
				throw new \InvalidArgumentException( '指定视图格式应为：数据库ID|视图ID（每行一项）' );
			}
			$views[ $parts[0] ] = $parts[1];
		}
		return $views;
	}

	/** 返回需要同步的数据库列表（主库置首，附加库去重追加）。 */
	public static function get_configured_databases( array $options ): array {
		$databases  = array();
		$seen       = array();
		$primary_id = is_string( $options['notion_database_id'] ?? null ) ? trim( $options['notion_database_id'] ) : '';

		if ( '' !== $primary_id ) {
			$databases[]         = array(
				'id'            => $primary_id,
				'name'          => '',
				'field_mapping' => $options['field_mapping'] ?? array(),
			);
			$seen[ $primary_id ] = true;
		}

		$extra = $options['notion_databases'] ?? array();
		if ( is_array( $extra ) ) {
			foreach ( $extra as $db ) {
				$id = trim( is_array( $db ) ? (string) ( $db['id'] ?? '' ) : (string) $db );
				if ( '' === $id || isset( $seen[ $id ] ) ) {
					continue;
				}
				$databases[] = array(
					'id'            => $id,
					'name'          => is_array( $db ) ? ( $db['name'] ?? '' ) : '',
					'field_mapping' => is_array( $db ) ? ( $db['field_mapping'] ?? array() ) : array(),
				);
				$seen[ $id ] = true;
			}
		}

		return $databases;
	}

	/**
	 * 将“每行一个数据库”文本解析为 notion_databases 结构。
	 *
	 * @throws \InvalidArgumentException 当某行 ID 不是 32 位十六进制时。
	 */
	public static function parse_database_list( string $raw ): array {
		$databases   = array();
		$lines       = preg_split( '/\r\n|\r|\n/', $raw );
		if ( ! is_array( $lines ) ) {
			return $databases;
		}

		$line_number = 0;
		foreach ( $lines as $line ) {
			++$line_number;
			$line = trim( $line );
			if ( '' === $line ) {
				continue;
			}
			if ( false !== strpos( $line, '|' ) ) {
				list( $name, $id ) = array_map( 'trim', explode( '|', $line, 2 ) );
			} else {
				$name = '';
				$id   = $line;
			}
			if ( '' === $id ) {
				continue;
			}

			$normalized_id = self::normalize_hex_id( $id );
			if ( ! preg_match( '/^[a-f0-9]{32}$/', $normalized_id ) ) {
				/* translators: %1$d: line number, %2$s: the offending value. */
				$message = sprintf(
					__( '附加数据库第%1$d行的 ID「%2$s」格式不正确，应为 32 位十六进制字符串。', 'notion-to-wordpress' ),
					$line_number,
					$id
				);
				// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Surfaced by caller.
				throw new \InvalidArgumentException( $message );
			}

			$databases[] = array(
				'id'   => $normalized_id,
				'name' => $name,
			);
		}

		return $databases;
	}

	public static function get_last_sync_time( array $options, string $database_id ): string {
		$cursor = $options[ self::SYNC_STATE_KEY ][ $database_id ]['last_sync_time'] ?? '';
		return is_string( $cursor ) ? $cursor : '';
	}

	public static function migrate_sync_state( array $options ): array {
		$state      = is_array( $options[ self::SYNC_STATE_KEY ] ?? null ) ? $options[ self::SYNC_STATE_KEY ] : array();
		$primary_id = is_string( $options['notion_database_id'] ?? null ) ? trim( $options['notion_database_id'] ) : '';

		if ( '' !== $primary_id && ! isset( $state[ $primary_id ] ) ) {
			$legacy_cursor        = $options['last_sync_time'] ?? '';
			$state[ $primary_id ] = array( 'last_sync_time' => is_string( $legacy_cursor ) ? $legacy_cursor : '' );
		}

		foreach ( self::get_configured_databases( $options ) as $database ) {
			if ( ! isset( $state[ $database['id'] ] ) ) {
				$state[ $database['id'] ] = array( 'last_sync_time' => '' );
			}
		}

		$options[ self::SYNC_STATE_KEY ] = $state;
		return $options;
	}

	public static function mark_database_sync_completed( string $database_id, string $cursor ): void {
		$options = get_option( 'notion_to_wordpress_options', array() );
		$options = is_array( $options ) ? self::migrate_sync_state( $options ) : array();
		$options[ self::SYNC_STATE_KEY ][ $database_id ] = array( 'last_sync_time' => $cursor );
		update_option( 'notion_to_wordpress_options', $options );
	}

	public static function migrate_legacy_post_sources( array $options ): void {
		if ( ! empty( $options[ self::LEGACY_MIGRATION_KEY ] ) ) {
			return;
		}

		$primary_id = is_string( $options['notion_database_id'] ?? null ) ? trim( $options['notion_database_id'] ) : '';
		if ( '' === $primary_id ) {
			return;
		}

		global $wpdb;
		/** @var \wpdb $wpdb */
		$wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$wpdb->postmeta} (post_id, meta_key, meta_value)
				SELECT page_meta.post_id, %s, %s
				FROM {$wpdb->postmeta} page_meta
				INNER JOIN {$wpdb->posts} posts ON posts.ID = page_meta.post_id
				LEFT JOIN {$wpdb->postmeta} source_meta
					ON source_meta.post_id = page_meta.post_id AND source_meta.meta_key = %s
				WHERE page_meta.meta_key = %s
					AND source_meta.meta_id IS NULL",
				self::META_DATABASE_ID,
				$primary_id,
				self::META_DATABASE_ID,
				'_notion_page_id'
			)
		);

		$options[ self::LEGACY_MIGRATION_KEY ] = true;
		update_option( 'notion_to_wordpress_options', $options );
	}
}
