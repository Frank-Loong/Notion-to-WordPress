<?php
declare(strict_types=1);

/**
 * 卸载脚本
 *
 * @since      1.0.5
 * @version    2.0.0-beta.2
 * @package    Notion_To_WordPress
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$legacy_options = array(
	'notion_to_wordpress_api_key',
	'notion_to_wordpress_database_id',
	'notion_to_wordpress_image_size',
	'notion_to_wordpress_column_tag',
	'notion_to_wordpress_webhook_secret',
	'notion_to_wordpress_webhook_path',
	'notion_to_wordpress_auto_import',
	'notion_to_wordpress_import_schedule',
	'notion_to_wordpress_webhook_enabled',
	'notion_to_wordpress_custom_css',
	'notion_to_wordpress_global_cron_interval',
	'notion_to_wordpress_last_refresh',
	'notion_to_wordpress_last_update',
	'notion_to_wordpress_last_sync',
);

$plugin_options = get_option( 'notion_to_wordpress_options', array() );
$delete_content = isset( $plugin_options['delete_on_uninstall'] ) ? (int) $plugin_options['delete_on_uninstall'] : 0;

foreach ( $legacy_options as $option ) {
	delete_option( $option );
}

wp_clear_scheduled_hook( 'notion_cron_import' );

$cron_query = new WP_Query(
	array(
		'post_type'      => array( 'post', 'page' ),
		'meta_key'       => 'notion_to_wordpress_cron_interval',
		'meta_compare'   => 'EXISTS',
		'posts_per_page' => -1,
		'fields'         => 'ids',
	)
);
foreach ( $cron_query->posts as $post_id ) {
	$page_id = get_post_meta( $post_id, '_notion_page_id', true );
	if ( $page_id ) {
		wp_clear_scheduled_hook( 'notion_to_wordpress_cron_update', array( $page_id ) );
	}
}

if ( $delete_content ) {
	$posts_query = new WP_Query(
		array(
			'post_type'      => array( 'post', 'page' ),
			'meta_key'       => '_notion_page_id',
			'meta_compare'   => 'EXISTS',
			'posts_per_page' => -1,
			'fields'         => 'ids',
		)
	);
	foreach ( $posts_query->posts as $post_id ) {
		wp_delete_post( $post_id, true );
	}

	$images_query = new WP_Query(
		array(
			'post_type'      => 'notion_images',
			'posts_per_page' => -1,
			'fields'         => 'ids',
		)
	);
	foreach ( $images_query->posts as $image_id ) {
		wp_delete_post( $image_id, true );
	}

	notion_to_wordpress_delete_plugin_attachments();
}

delete_option( 'notion_to_wordpress_options' );
notion_to_wordpress_clear_logs();
flush_rewrite_rules();

function notion_to_wordpress_delete_plugin_attachments() {
	global $wpdb;

	$meta_ids = $wpdb->get_col(
		"SELECT DISTINCT post_id
		FROM {$wpdb->postmeta}
		WHERE meta_key IN ('_notion_attachment', '_notion_file_url', '_notion_original_url')"
	);
	$name_ids = $wpdb->get_col(
		"SELECT ID
		FROM {$wpdb->posts}
		WHERE post_type = 'attachment'
		AND post_title LIKE 'notion-%'"
	);

	foreach ( array_unique( array_merge( $meta_ids, $name_ids ) ) as $attachment_id ) {
		$file_path = get_attached_file( $attachment_id );
		$metadata  = wp_get_attachment_metadata( $attachment_id );
		wp_delete_attachment( $attachment_id, true );

		if ( $file_path && file_exists( $file_path ) ) {
			@unlink( $file_path );
			if ( ! empty( $metadata['sizes'] ) ) {
				$base_dir = dirname( $file_path );
				foreach ( $metadata['sizes'] as $size ) {
					$thumb_path = $base_dir . '/' . $size['file'];
					if ( file_exists( $thumb_path ) ) {
						@unlink( $thumb_path );
					}
				}
			}
		}
	}

	$wpdb->query(
		"DELETE FROM {$wpdb->postmeta}
		WHERE meta_key IN ('_notion_attachment', '_notion_file_url', '_notion_original_url')"
	);
}

function notion_to_wordpress_clear_logs() {
	$upload_dir = wp_upload_dir();
	$log_dir    = $upload_dir['basedir'] . '/notion-to-wordpress-logs';
	if ( is_dir( $log_dir ) ) {
		notion_to_wordpress_recursive_delete( $log_dir );
	}
}

function notion_to_wordpress_recursive_delete( $dir ) {
	if ( ! file_exists( $dir ) ) {
		return;
	}
	$it    = new RecursiveDirectoryIterator( $dir, RecursiveDirectoryIterator::SKIP_DOTS );
	$files = new RecursiveIteratorIterator( $it, RecursiveIteratorIterator::CHILD_FIRST );
	foreach ( $files as $file ) {
		$file->isDir() ? @rmdir( $file->getRealPath() ) : @unlink( $file->getRealPath() );
	}
	@rmdir( $dir );
}
