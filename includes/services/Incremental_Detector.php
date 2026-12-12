<?php
declare(strict_types=1);

namespace NTWP\Services;

use NTWP\Core\Logger;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Incremental_Detector {

	const HASH_ALGORITHM       = 'sha256';
	const HASH_SEPARATOR       = '|';
	const META_CONTENT_HASH    = '_notion_content_hash';
	const META_PROPERTIES_HASH = '_notion_properties_hash';
	const META_BLOCKS_HASH     = '_notion_blocks_hash';
	const META_TITLE_HASH      = '_notion_title_hash';
	const META_LAST_CHECKED    = '_notion_last_checked';
	const META_PROPERTIES      = '_notion_properties';

	public static function detect_content_changes( array $notion_page, int $post_id, bool $update_hashes = false ): array {
		$changes      = array();
		$stored_hash  = get_post_meta( $post_id, self::META_CONTENT_HASH, true );
		$current_hash = self::calculate_content_hash( $notion_page );

		if ( $stored_hash !== $current_hash ) {
			$changes = self::detect_detailed_changes( $notion_page, $post_id, $update_hashes );
			if ( $update_hashes ) {
				update_post_meta( $post_id, self::META_CONTENT_HASH, $current_hash );
				update_post_meta( $post_id, self::META_LAST_CHECKED, current_time( 'mysql' ) );
				Logger::debug_log( sprintf( '检测到内容变化并更新哈希 (文章ID: %d): %s', $post_id, implode( ', ', array_keys( $changes ) ) ), 'Incremental Detector' );
			} else {
				Logger::debug_log( sprintf( '检测到内容变化（未更新哈希） (文章ID: %d): %s', $post_id, implode( ', ', array_keys( $changes ) ) ), 'Incremental Detector' );
			}
		} elseif ( $update_hashes ) {
			update_post_meta( $post_id, self::META_LAST_CHECKED, current_time( 'mysql' ) );
		}

		return $changes;
	}

	private static function calculate_content_hash( array $page ): string {
		$parts = array(
			$page['properties']['Name']['title'][0]['plain_text'] ?? '',
			json_encode( $page['properties'] ?? array() ),
			$page['last_edited_time'] ?? '',
			json_encode( $page['children'] ?? array() ),
		);
		return hash( self::HASH_ALGORITHM, implode( self::HASH_SEPARATOR, $parts ) );
	}

	private static function detect_detailed_changes( array $page, int $post_id, bool $update_hashes = false ): array {
		$changes = array();

		$current_title = $page['properties']['Name']['title'][0]['plain_text'] ?? '';
		$stored_title  = get_the_title( $post_id );
		if ( $current_title !== $stored_title ) {
			$title_hash = hash( self::HASH_ALGORITHM, $current_title );
			if ( $update_hashes ) {
				update_post_meta( $post_id, self::META_TITLE_HASH, $title_hash );
			}
			$changes['title'] = array(
				'old_title' => $stored_title,
				'new_title' => $current_title,
				'hash'      => $title_hash,
			);
		}

		$current_props      = $page['properties'] ?? array();
		$current_props_json = (string) json_encode( $current_props );
		$current_props_hash = hash( self::HASH_ALGORITHM, $current_props_json );
		if ( get_post_meta( $post_id, self::META_PROPERTIES_HASH, true ) !== $current_props_hash ) {
			$stored_props = (string) get_post_meta( $post_id, self::META_PROPERTIES, true );
			if ( $update_hashes ) {
				update_post_meta( $post_id, self::META_PROPERTIES, $current_props_json );
				update_post_meta( $post_id, self::META_PROPERTIES_HASH, $current_props_hash );
			}
			$changes['properties'] = array(
				'hash'               => $current_props_hash,
				'changed_properties' => self::analyze_properties_changes( $stored_props, $current_props_json ),
				'total_properties'   => count( $current_props ),
			);
		}

		$current_blocks      = $page['children'] ?? array();
		$current_blocks_json = (string) json_encode( $current_blocks );
		$current_blocks_hash = hash( self::HASH_ALGORITHM, $current_blocks_json );
		if ( get_post_meta( $post_id, self::META_BLOCKS_HASH, true ) !== $current_blocks_hash ) {
			if ( $update_hashes ) {
				update_post_meta( $post_id, self::META_BLOCKS_HASH, $current_blocks_hash );
			}
			$changes['content'] = array(
				'hash'           => $current_blocks_hash,
				'blocks_count'   => count( $current_blocks ),
				'content_length' => strlen( $current_blocks_json ),
			);
		}

		$current_time = $page['last_edited_time'] ?? '';
		$stored_time  = get_post_meta( $post_id, '_notion_last_edited_time', true );
		if ( $current_time !== $stored_time ) {
			if ( $update_hashes ) {
				update_post_meta( $post_id, '_notion_last_edited_time', $current_time );
			}
			$changes['last_edited_time'] = array(
				'old_time' => $stored_time,
				'new_time' => $current_time,
			);
		}

		return $changes;
	}

	private static function analyze_properties_changes( string $old_properties_json, string $new_properties_json ): array {
		$old_props = json_decode( $old_properties_json, true ) ?: array();
		$new_props = json_decode( $new_properties_json, true ) ?: array();
		$changed   = array();

		foreach ( $new_props as $key => $value ) {
			if ( ! isset( $old_props[ $key ] ) || $old_props[ $key ] !== $value ) {
				$changed[] = $key;
			}
		}
		foreach ( $old_props as $key => $value ) {
			if ( ! isset( $new_props[ $key ] ) ) {
				$changed[] = $key . ' (deleted)';
			}
		}
		return array_unique( $changed );
	}

	public static function detect_change_type( array $page, int $post_id ): string {
		if ( empty( get_post_meta( $post_id, self::META_CONTENT_HASH, true ) ) && empty( get_post_meta( $post_id, self::META_PROPERTIES_HASH, true ) ) ) {
			return 'none';
		}
		$changes = self::detect_content_changes( $page, $post_id, false );
		if ( empty( $changes ) ) {
			return 'none';
		}
		$has_content    = isset( $changes['content'] ) || isset( $changes['title'] );
		$has_properties = isset( $changes['properties'] ) || isset( $changes['last_edited_time'] );

		if ( $has_content && $has_properties ) {
			return 'both';
		}
		return $has_content ? 'content' : 'properties_only';
	}

	public static function should_skip_sync( array $page, int $post_id ): bool {
		$last_sync_time = get_post_meta( $post_id, '_notion_last_sync_time', true );
		$content_hash   = get_post_meta( $post_id, self::META_CONTENT_HASH, true );
		if ( empty( $last_sync_time ) || empty( $content_hash ) ) {
			Logger::debug_log( "页面从未同步过，不跳过同步 (文章ID: {$post_id})", 'Incremental Detector' );
			return false;
		}

		$changes     = self::detect_content_changes( $page, $post_id, false );
		$should_skip = empty( $changes );
		Logger::debug_log(
			$should_skip
				? "已同步页面无变化，跳过同步 (文章ID: {$post_id})"
				: "已同步页面有变化，需要同步 (文章ID: {$post_id}): " . implode( ', ', array_keys( $changes ) ),
			'Incremental Detector'
		);
		return $should_skip;
	}

	public static function update_sync_hashes( array $page, int $post_id ): void {
		$properties_json = (string) json_encode( $page['properties'] ?? array() );
		$blocks_json     = (string) json_encode( $page['children'] ?? array() );
		$title           = $page['properties']['Name']['title'][0]['plain_text'] ?? '';

		update_post_meta( $post_id, self::META_CONTENT_HASH, self::calculate_content_hash( $page ) );
		update_post_meta( $post_id, self::META_TITLE_HASH, hash( self::HASH_ALGORITHM, $title ) );
		update_post_meta( $post_id, self::META_PROPERTIES_HASH, hash( self::HASH_ALGORITHM, $properties_json ) );
		update_post_meta( $post_id, self::META_PROPERTIES, $properties_json );
		update_post_meta( $post_id, self::META_BLOCKS_HASH, hash( self::HASH_ALGORITHM, $blocks_json ) );
		update_post_meta( $post_id, '_notion_last_sync_time', current_time( 'mysql' ) );
		update_post_meta( $post_id, '_notion_last_edited_time', $page['last_edited_time'] ?? '' );
		update_post_meta( $post_id, self::META_LAST_CHECKED, current_time( 'mysql' ) );

		Logger::debug_log( "已更新页面哈希值 (文章ID: {$post_id})", 'Incremental Detector' );
	}

	public static function batch_detect_changes( array $pages, array $post_mapping ): array {
		$changes_map = array();
		foreach ( $pages as $page ) {
			$notion_id = $page['id'];
			$post_id   = $post_mapping[ $notion_id ] ?? 0;
			if ( $post_id > 0 ) {
				$changes = self::detect_content_changes( $page, $post_id );
				if ( ! empty( $changes ) ) {
					$changes_map[ $notion_id ] = $changes;
				}
			}
		}
		return $changes_map;
	}

	public static function get_detection_stats(): array {
		global $wpdb;
		$total_tracked = $wpdb->get_var(
			$wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = %s", self::META_CONTENT_HASH )
		);
		$recently_checked = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value > %s",
				self::META_LAST_CHECKED,
				gmdate( 'Y-m-d H:i:s', strtotime( '-1 hour' ) )
			)
		);

		return array(
			'total_tracked_posts'    => intval( $total_tracked ),
			'recently_checked_posts' => intval( $recently_checked ),
			'hash_algorithm'         => self::HASH_ALGORITHM,
			'meta_keys'              => array(
				'content_hash'    => self::META_CONTENT_HASH,
				'properties_hash' => self::META_PROPERTIES_HASH,
				'blocks_hash'     => self::META_BLOCKS_HASH,
				'title_hash'      => self::META_TITLE_HASH,
				'last_checked'    => self::META_LAST_CHECKED,
			),
		);
	}
}
