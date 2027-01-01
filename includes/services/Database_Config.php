<?php
declare(strict_types=1);

namespace Foldship\Services;

use Foldship\Core\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The databases to sync, how far each one has been synced, and the forms their IDs take. An entry can also be a single page. */
class Database_Config {

	public const META_DATABASE_ID = '_notion_database_id';
	private const STATE_OPTION    = 'foldship_sync_state';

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

	/**
	 * Databases to sync, without duplicates.
	 *
	 * `post_type` and `post_status` apply to pages whose database has no such property.
	 *
	 * Only the pages that meet all `filters` are published. A name in `field_mapping` takes the place of the one that
	 * applies to all databases.
	 *
	 * @return array<int, array{id: string, name: string, post_type: string, post_status: string, filters: array<int, array{property: string, value: string, not: bool}>, field_mapping: array<string, string>}>
	 */
	public static function all(): array {
		$settings  = Settings::all();
		$databases = array();
		foreach ( (array) $settings['databases'] as $database ) {
			$id  = trim( (string) ( $database['id'] ?? '' ) );
			$key = self::normalize_hex_id( $id );
			if ( '' !== $id && ! isset( $databases[ $key ] ) ) {
				$databases[ $key ] = array(
					'id'            => $id,
					'name'          => (string) ( $database['name'] ?? '' ),
					'post_type'     => (string) ( $database['post_type'] ?? 'post' ),
					'post_status'   => (string) ( $database['post_status'] ?? 'draft' ),
					'filters'       => self::filters( $database ),
					'field_mapping' => (array) ( $database['field_mapping'] ?? array() ),
				);
			}
		}
		return array_values( $databases );
	}

	/**
	 * Conditions of an entry in the settings. Version 2.8 and earlier stored a single one.
	 *
	 * @param array<string, mixed> $database
	 * @return array<int, array{property: string, value: string, not: bool}>
	 */
	public static function filters( array $database ): array {
		$stored  = $database['filters'] ?? array(
			array(
				'property' => $database['filter_property'] ?? '',
				'value'    => $database['filter_value'] ?? '',
			),
		);
		$filters = array();
		foreach ( is_array( $stored ) ? $stored : array() as $filter ) {
			if ( is_array( $filter ) && '' !== (string) ( $filter['property'] ?? '' ) ) {
				$filters[] = array(
					'property' => (string) $filter['property'],
					'value'    => (string) ( $filter['value'] ?? '' ),
					'not'      => ! empty( $filter['not'] ),
				);
			}
		}
		return $filters;
	}

	/** @return array{id: string, name: string, post_type: string, post_status: string, filters: array<int, array{property: string, value: string, not: bool}>, field_mapping: array<string, string>}|null */
	public static function find( string $database_id ): ?array {
		$wanted = self::normalize_hex_id( $database_id );
		foreach ( self::all() as $database ) {
			if ( '' !== $wanted && self::normalize_hex_id( $database['id'] ) === $wanted ) {
				return $database;
			}
		}
		return null;
	}

	/**
	 * How far a database has been synced. Kept apart from the settings, which people edit while a sync runs.
	 *
	 * - cursor:   UTC time of the last complete sync
	 * - settings: hash of the settings it used
	 * - round:    number of complete syncs
	 * - is_page:  whether the ID is that of a page instead of a database
	 * - skip:     last edit of the pages that crashed PHP, by page ID; they wait for the next edit
	 *
	 * @return array{cursor: string, settings: string, round: int, is_page: bool, skip: array<string, string>}
	 */
	public static function get_sync_state( string $database_id ): array {
		$state = get_option( self::STATE_OPTION, array() );
		$state = is_array( $state ) ? ( $state[ self::normalize_hex_id( $database_id ) ] ?? array() ) : array();
		return array_merge(
			array(
				'cursor'   => '',
				'settings' => '',
				'round'    => 0,
				'is_page'  => false,
				'skip'     => array(),
			),
			$state
		);
	}

	/** @param array<string, mixed> $changes */
	public static function update_sync_state( string $database_id, array $changes ): void {
		$state = get_option( self::STATE_OPTION, array() );
		$state = is_array( $state ) ? $state : array();
		$state[ self::normalize_hex_id( $database_id ) ] = array_merge( self::get_sync_state( $database_id ), $changes );
		update_option( self::STATE_OPTION, $state, false );
	}
}
