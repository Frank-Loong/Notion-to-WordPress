<?php
declare(strict_types=1);

namespace NTWP\Handlers;

use Exception;
use NTWP\Core\Logger;
use NTWP\Core\Performance_Monitor;
use NTWP\Core\Security;
use NTWP\Core\Text_Processor;
use NTWP\Services\Attachment_Processor;
use NTWP\Services\Database_Config;
use WP_Error;

/**
 * WordPress 集成器类
 *
 * @since      2.0.0-beta.1
 * @version    2.0.0-beta.2
 * @package    Notion_To_WordPress
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Integrator {

	/**
	 * 创建或更新 WordPress 文章
	 *
	 * @return int|WP_Error
	 */
	public static function create_or_update_post( array $metadata, string $content, int $author_id, string $page_id, int $existing_post_id = 0, string $database_id = '' ) {
		$title        = ! empty( $metadata['title'] ) ? $metadata['title'] : sprintf( 'Untitled Post %s', substr( $page_id, -8 ) );
		$safe_content = Security::custom_kses( $content );

		$post_data = array(
			'post_title'   => wp_strip_all_tags( $title ),
			'post_content' => $safe_content,
			'post_status'  => $metadata['status'] ?? 'draft',
			'post_author'  => $author_id,
			'post_type'    => $metadata['post_type'] ?? 'post',
			'post_excerpt' => isset( $metadata['excerpt'] ) ? wp_strip_all_tags( $metadata['excerpt'] ) : '',
			'meta_input'   => array( '_notion_page_id' => $page_id ),
		);
		if ( $database_id !== '' ) {
			$post_data['meta_input'][ Database_Config::META_DATABASE_ID ] = $database_id;
		}
		if ( ! empty( $metadata['password'] ) ) {
			$post_data['post_password'] = $metadata['password'];
			if ( $post_data['post_status'] === 'draft' ) {
				$post_data['post_status'] = 'publish';
			}
		}
		if ( isset( $metadata['date'] ) ) {
			$post_data['post_date'] = $metadata['date'];
		}

		if ( $existing_post_id ) {
			$post_data['ID'] = $existing_post_id;
			$post_id         = wp_update_post( $post_data, true );
		} else {
			$post_id = wp_insert_post( $post_data, true );
		}

		if ( is_wp_error( $post_id ) ) {
			Logger::error_log( '文章保存失败: ' . $post_id->get_error_message(), 'WordPress Integration' );
			return $post_id;
		}

		self::restore_sanitized_notion_content( (int) $post_id, $safe_content );
		if ( ! empty( $metadata['custom_fields'] ) ) {
			self::apply_custom_fields( (int) $post_id, $metadata['custom_fields'] );
		}

		return $post_id;
	}

	/**
	 * 恢复经过插件 KSES 净化后的正文，避免 cron/AJAX 下默认 KSES 剥离媒体标签。
	 */
	private static function restore_sanitized_notion_content( int $post_id, string $content ): void {
		global $wpdb;

		$current_content = (string) $wpdb->get_var(
			$wpdb->prepare( "SELECT post_content FROM {$wpdb->posts} WHERE ID = %d", $post_id )
		);
		if ( $current_content === $content ) {
			return;
		}

		$result = $wpdb->update(
			$wpdb->posts,
			array( 'post_content' => $content ),
			array( 'ID' => $post_id ),
			array( '%s' ),
			array( '%d' )
		);
		if ( false === $result ) {
			Logger::error_log( 'Failed to restore sanitized Notion media content after post save.', 'WordPress Integration' );
			return;
		}

		clean_post_cache( $post_id );
	}

	public static function apply_custom_fields( int $post_id, array $custom_fields ): void {
		foreach ( $custom_fields as $field_name => $field_value ) {
			update_post_meta( $post_id, $field_name, $field_value );
		}
	}

	public static function apply_taxonomies( int $post_id, array $metadata ): void {
		if ( ! empty( $metadata['categories'] ) ) {
			wp_set_post_categories( $post_id, $metadata['categories'] );
		}
		if ( ! empty( $metadata['tags'] ) ) {
			wp_set_post_tags( $post_id, $metadata['tags'] );
		}
	}

	public static function apply_featured_image( int $post_id, array $metadata ): void {
		if ( ! empty( $metadata['featured_image'] ) ) {
			self::set_featured_image( $post_id, $metadata['featured_image'] );
		}
	}

	private static function set_featured_image( int $post_id, string $image_url ): bool {
		if ( empty( $image_url ) ) {
			return false;
		}

		if ( ! self::is_notion_temp_url( $image_url ) && apply_filters( 'notion_to_wordpress_use_external_featured_image', false ) ) {
			update_post_meta( $post_id, '_notion_featured_image_url', esc_url_raw( $image_url ) );
			return true;
		}

		$attachment_id = self::download_and_insert_image( $image_url, get_the_title( $post_id ) );
		if ( is_numeric( $attachment_id ) && (int) $attachment_id > 0 ) {
			set_post_thumbnail( $post_id, (int) $attachment_id );
			delete_post_meta( $post_id, '_notion_featured_image_url' );
			delete_post_meta( $post_id, '_notion_featured_image_placeholder' );
			return true;
		}

		if ( is_wp_error( $attachment_id ) ) {
			update_post_meta( $post_id, '_notion_featured_image_url', esc_url_raw( $image_url ) );
			Logger::error_log( 'Featured image download failed: ' . $attachment_id->get_error_message() );
		}
		return false;
	}

	public static function get_post_by_notion_id( string $notion_id, string $database_id = '' ): int {
		global $wpdb;

		if ( $database_id === '' ) {
			$query = $wpdb->prepare(
				"SELECT post_id FROM {$wpdb->postmeta}
				WHERE meta_key = '_notion_page_id' AND meta_value = %s
				LIMIT 1",
				$notion_id
			);
		} else {
			$query = $wpdb->prepare(
				"SELECT page_meta.post_id
				FROM {$wpdb->postmeta} page_meta
				INNER JOIN {$wpdb->postmeta} source_meta
					ON source_meta.post_id = page_meta.post_id
					AND source_meta.meta_key = %s
					AND source_meta.meta_value = %s
				WHERE page_meta.meta_key = %s AND page_meta.meta_value = %s
				LIMIT 1",
				Database_Config::META_DATABASE_ID,
				$database_id,
				'_notion_page_id',
				$notion_id
			);
		}

		$post_id = $wpdb->get_var( $query );
		return $post_id ? (int) $post_id : 0;
	}

	public static function delete_post( int $post_id, bool $force_delete = false ): bool {
		return $post_id > 0 && (bool) wp_delete_post( $post_id, $force_delete );
	}

	private static function is_notion_temp_url( string $url ): bool {
		return strpos( $url, 'secure.notion-static.com' ) !== false
			|| strpos( $url, 'prod-files-secure' ) !== false
			|| strpos( $url, 'X-Amz-Algorithm' ) !== false;
	}

	/**
	 * @return int|WP_Error
	 */
	private static function download_and_insert_image( string $image_url, string $title = '' ) {
		if ( empty( $image_url ) ) {
			return new WP_Error( 'empty_url', '图片URL为空' );
		}
		if ( ! filter_var( $image_url, FILTER_VALIDATE_URL ) ) {
			return new WP_Error( 'invalid_url', '无效的图片URL' );
		}

		$local_url     = Attachment_Processor::resolve_url( $image_url, $title, '', 'image' );
		$attachment_id = attachment_url_to_postid( $local_url );
		return $attachment_id > 0 ? $attachment_id : new WP_Error( 'image_download_failed', '图片未能保存到媒体库' );
	}

	public static function validate_post_data( array $metadata ): bool|WP_Error {
		if ( isset( $metadata['post_type'] ) && ! post_type_exists( $metadata['post_type'] ) ) {
			return new WP_Error( 'invalid_post_type', '无效的文章类型: ' . $metadata['post_type'] );
		}
		if ( isset( $metadata['status'] ) && ! array_key_exists( $metadata['status'], get_post_statuses() ) ) {
			return new WP_Error( 'invalid_status', '无效的文章状态: ' . $metadata['status'] );
		}
		return true;
	}

	public static function get_default_author_id(): int {
		$users = get_users(
			array(
				'role'   => 'administrator',
				'number' => 1,
			)
		);
		return ! empty( $users ) ? (int) $users[0]->ID : 1;
	}

	public static function init_featured_image_support(): void {
		add_filter( 'post_thumbnail_html', array( self::class, 'filter_post_thumbnail_html' ), 10, 5 );
		add_filter( 'get_post_metadata', array( self::class, 'filter_thumbnail_id' ), 10, 4 );
	}

	public static function filter_post_thumbnail_html( string $html, int $post_id, int $post_thumbnail_id, $size, $attr ): string {
		if ( ! empty( $html ) && $post_thumbnail_id > 0 ) {
			return $html;
		}

		$external_url = get_post_meta( $post_id, '_notion_featured_image_url', true );
		if ( empty( $external_url ) ) {
			return $html;
		}

		$size_slug  = is_array( $size ) ? implode( 'x', $size ) : $size;
		$class      = 'attachment-' . $size_slug . ' size-' . $size_slug;
		$attributes = '';
		if ( is_array( $attr ) ) {
			foreach ( $attr as $key => $value ) {
				if ( $key !== 'alt' && $key !== 'class' ) {
					$attributes .= ' ' . esc_attr( $key ) . '="' . esc_attr( $value ) . '"';
				}
			}
		}

		return sprintf(
			'<img src="%s" alt="%s" class="%s" loading="lazy"%s>',
			esc_url( $external_url ),
			esc_attr( get_the_title( $post_id ) ),
			esc_attr( $class ),
			$attributes
		);
	}

	public static function filter_thumbnail_id( $value, int $object_id, string $meta_key, bool $single ) {
		if ( $meta_key !== '_thumbnail_id' || ! empty( $value ) ) {
			return $value;
		}
		$external_url = get_post_meta( $object_id, '_notion_featured_image_url', true );
		if ( ! empty( $external_url ) ) {
			return $single ? -1 : array( -1 );
		}
		return $value;
	}

	public static function process_delayed_link_conversion(): array {
		$stats = array(
			'processed' => 0,
			'updated'   => 0,
			'errors'    => 0,
		);

		global $wpdb;
		$posts = $wpdb->get_results(
			"SELECT p.ID, p.post_content, pm.meta_value as notion_page_id
			FROM {$wpdb->posts} p
			INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id
			WHERE pm.meta_key = '_notion_page_id'
			AND p.post_content LIKE '%href%notion.so%'
			AND p.post_status = 'publish'"
		);
		if ( empty( $posts ) ) {
			return $stats;
		}

		foreach ( $posts as $post ) {
			++$stats['processed'];
			$updated_content = self::convert_notion_links_in_content( $post->post_content );
			if ( $updated_content === $post->post_content ) {
				continue;
			}

			$result = $wpdb->update(
				$wpdb->posts,
				array( 'post_content' => $updated_content ),
				array( 'ID' => $post->ID ),
				array( '%s' ),
				array( '%d' )
			);
			if ( $result === false ) {
				++$stats['errors'];
				Logger::error_log( sprintf( '更新文章 %d 链接转换失败', $post->ID ), 'Delayed Link Conversion' );
			} else {
				++$stats['updated'];
				clean_post_cache( $post->ID );
			}
		}

		return $stats;
	}

	private static function convert_notion_links_in_content( string $content ): string {
		$placeholders = array();
		$patterns     = array(
			'/(<span[^>]*class="[^"]*notion-equation[^"]*"[^>]*>.*?<\/span>)/s',
			'/(<div[^>]*class="[^"]*notion-equation[^"]*"[^>]*>.*?<\/div>)/s',
			'/(<div[^>]*class="[^"]*mermaid[^"]*"[^>]*>.*?<\/div>)/s',
		);

		foreach ( $patterns as $pattern ) {
			$content = preg_replace_callback(
				$pattern,
				static function ( array $matches ) use ( &$placeholders ): string {
					$key                  = '<!--PROTECTED_CONTENT_' . count( $placeholders ) . '-->';
					$placeholders[ $key ] = $matches[0];
					return $key;
				},
				$content
			);
		}

		$content = preg_replace_callback(
			'/href\s*=\s*["\']https?:\/\/(?:www\.)?notion\.so\/(?:[^"\']*-)?([a-f0-9]{32}|[a-f0-9-]{36})(?:[?#][^"\']*)?["\']/i',
			static function ( array $matches ): string {
				if ( preg_match( '/href\s*=\s*["\']([^"\']+)["\']/i', $matches[0], $url_matches ) ) {
					$original  = $url_matches[1];
					$converted = Text_Processor::convert_notion_page_to_wordpress( $original );
					if ( $converted !== $original ) {
						return str_replace( $original, $converted, $matches[0] );
					}
				}
				return $matches[0];
			},
			$content
		);

		return strtr( $content, $placeholders );
	}

	public static function batch_update_post_meta( array $updates ): bool {
		if ( empty( $updates ) ) {
			return true;
		}

		Performance_Monitor::start_timer( 'batch_update_meta' );
		try {
			$success_count = 0;
			$total_count   = 0;

			foreach ( $updates as $post_id => $meta_data ) {
				foreach ( $meta_data as $meta_key => $meta_value ) {
					++$total_count;
					if ( update_post_meta( intval( $post_id ), sanitize_text_field( $meta_key ), $meta_value ) !== false ) {
						++$success_count;
					}
				}
			}

			Performance_Monitor::end_timer( 'batch_update_meta' );
			Performance_Monitor::record_db_operation( 'batch_update_meta', $total_count, 0 );
			return $success_count === $total_count || $success_count > 0;
		} catch ( Exception $e ) {
			Logger::error_log( '批量更新post_meta异常: ' . $e->getMessage(), 'Batch Update' );
			return false;
		}
	}

	public static function batch_insert_posts( array $posts_data ): array {
		$results = array(
			'success' => array(),
			'failed'  => array(),
			'total'   => count( $posts_data ),
		);
		if ( empty( $posts_data ) ) {
			return $results;
		}

		$options          = get_option( 'notion_to_wordpress_options', array() );
		$performance_mode = ! empty( $options['enable_performance_mode'] ?? 1 );
		$batch_size       = max( 1, (int) ( $options['batch_size'] ?? 20 ) );
		$chunks           = $performance_mode ? array_chunk( $posts_data, $batch_size ) : array( $posts_data );

		foreach ( $chunks as $chunk ) {
			foreach ( $chunk as $post_data ) {
				$post_id = wp_insert_post( $post_data, true );
				if ( is_wp_error( $post_id ) ) {
					$results['failed'][] = $post_data;
					if ( $performance_mode ) {
						Logger::error_log( '批量插入文章失败: ' . $post_id->get_error_message(), 'Batch Insert' );
					}
				} else {
					$results['success'][] = $post_id;
				}
			}
			if ( $performance_mode && count( $chunks ) > 1 ) {
				usleep( 100000 );
			}
		}

		return $results;
	}
}
