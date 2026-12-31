<?php
declare(strict_types=1);

namespace NTWP\Services;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Reads the plugin's database settings and keeps the sync position of each database. */
class Database_Config {

	public const META_DATABASE_ID = '_notion_database_id';
	private const STATE_OPTION    = 'ntwp_sync_state';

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

	/** Read an ID from what people paste: an ID with or without hyphens, or a Notion link. Empty if there is none. */
	public static function parse_id( string $value ): string {
		$path = (string) preg_replace( '/[?#].*$/', '', trim( $value ) );
		return preg_match( '/(?:^|[\/-])([a-f0-9]{32}|[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12})\/?$/i', $path, $match ) ? self::normalize_hex_id( $match[1] ) : '';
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
			$id    = self::parse_id( $parts[0] );
			$view  = $labels[ $parts[1] ?? '' ] ?? ( $parts[1] ?? '' );
			if ( 2 !== count( $parts ) || '' === $id || ! in_array( $view, array( 'table', 'gallery', 'list', 'board' ), true ) ) {
				throw new \InvalidArgumentException( esc_html__( '内嵌数据库视图格式应为：数据库ID|表格、画廊、列表或看板（每行一项）', 'notion-to-wordpress' ) );
			}
			$views[ $id ] = $view;
		}
		return $views;
	}

	/** Optional source view IDs, separate from local layout overrides. */
	public static function parse_embedded_view_ids( string $raw ): array {
		$views = array();
		foreach ( self::split_lines( $raw ) as $line ) {
			$parts = array_map( array( self::class, 'parse_id' ), explode( '|', $line ) );
			if ( 2 !== count( $parts ) || in_array( '', $parts, true ) ) {
				throw new \InvalidArgumentException( esc_html__( '指定视图格式应为：数据库ID|视图ID（每行一项）', 'notion-to-wordpress' ) );
			}
			$views[ $parts[0] ] = $parts[1];
		}
		return $views;
	}

	/**
	 * Databases to sync: the main one first, then the additional ones without duplicates.
	 *
	 * @param array<string, mixed> $options
	 * @return array<int, array{id: string, name: string, field_mapping: array<string, string>}>
	 */
	public static function get_configured_databases( array $options ): array {
		$mapping    = is_array( $options['field_mapping'] ?? null ) ? $options['field_mapping'] : array();
		$candidates = array( array( 'id' => is_string( $options['notion_database_id'] ?? null ) ? $options['notion_database_id'] : '' ) );
		foreach ( is_array( $options['notion_databases'] ?? null ) ? $options['notion_databases'] : array() as $database ) {
			$candidates[] = is_array( $database ) ? $database : array( 'id' => (string) $database );
		}

		$databases = array();
		foreach ( $candidates as $database ) {
			$id  = trim( (string) ( $database['id'] ?? '' ) );
			$key = self::normalize_hex_id( $id );
			if ( '' !== $id && ! isset( $databases[ $key ] ) ) {
				$databases[ $key ] = array(
					'id'            => $id,
					'name'          => (string) ( $database['name'] ?? '' ),
					'field_mapping' => ! empty( $database['field_mapping'] ) && is_array( $database['field_mapping'] ) ? $database['field_mapping'] : $mapping,
				);
			}
		}
		return array_values( $databases );
	}

	/**
	 * @param array<string, mixed> $options
	 * @return array{id: string, name: string, field_mapping: array<string, string>}|null
	 */
	public static function find_configured_database( string $database_id, array $options ): ?array {
		$wanted = self::normalize_hex_id( $database_id );
		foreach ( self::get_configured_databases( $options ) as $database ) {
			if ( self::normalize_hex_id( $database['id'] ) === $wanted ) {
				return $database;
			}
		}
		return null;
	}

	/**
	 * Parse one database per line, as "ID" or "name|ID".
	 *
	 * @return array<int, array{id: string, name: string}>
	 * @throws \InvalidArgumentException When a line has no valid ID.
	 */
	public static function parse_database_list( string $raw ): array {
		$databases = array();
		foreach ( preg_split( '/\r\n|\r|\n/', $raw ) ?: array() as $index => $line ) {
			$separator = strrpos( $line, '|' );
			$name      = false === $separator ? '' : trim( substr( $line, 0, $separator ) );
			$value     = trim( false === $separator ? $line : substr( $line, $separator + 1 ) );
			if ( '' === $value ) {
				continue;
			}
			$id = self::parse_id( $value );
			if ( '' === $id ) {
				throw new \InvalidArgumentException(
					sprintf(
						/* translators: %1$d: line number, %2$s: the offending value. */
						esc_html__( '附加数据库第%1$d行的 ID「%2$s」格式不正确，应为 32 位十六进制 ID 或 Notion 数据库链接。', 'notion-to-wordpress' ),
						absint( $index + 1 ),
						esc_html( $value )
					)
				);
			}
			$databases[] = array( 'id' => $id, 'name' => $name );
		}
		return $databases;
	}

	/**
	 * How far a database has been synced. Kept apart from the settings, which people edit while a sync runs.
	 *
	 * - cursor:   UTC time of the last complete sync
	 * - settings: hash of the settings it used
	 * - round:    number of complete syncs
	 * - skip:     last edit of the pages that crashed PHP, by page ID; they wait for the next edit
	 *
	 * @return array{cursor: string, settings: string, round: int, skip: array<string, string>}
	 */
	public static function get_sync_state( string $database_id ): array {
		$state = get_option( self::STATE_OPTION, array() );
		$state = is_array( $state ) ? ( $state[ self::normalize_hex_id( $database_id ) ] ?? array() ) : array();
		return array_merge( array( 'cursor' => '', 'settings' => '', 'round' => 0, 'skip' => array() ), $state );
	}

	/** @param array<string, mixed> $changes */
	public static function update_sync_state( string $database_id, array $changes ): void {
		$state = get_option( self::STATE_OPTION, array() );
		$state = is_array( $state ) ? $state : array();
		$state[ self::normalize_hex_id( $database_id ) ] = array_merge( self::get_sync_state( $database_id ), $changes );
		update_option( self::STATE_OPTION, $state, false );
	}

	/** @param array<string, mixed> $changes Change single settings without touching the others. */
	public static function update_options( array $changes ): void {
		wp_cache_delete( 'notion_to_wordpress_options', 'options' );
		wp_cache_delete( 'alloptions', 'options' );
		$options = get_option( 'notion_to_wordpress_options', array() );
		update_option( 'notion_to_wordpress_options', array_merge( is_array( $options ) ? $options : array(), $changes ) );
	}
}
