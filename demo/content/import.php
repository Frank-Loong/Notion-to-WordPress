<?php
/**
 * Fills the demo in WordPress Playground with posts that Foldship has made from Notion pages.
 *
 * "tests/e2e/run.sh --demo images" writes the other files of this folder.
 */
declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

require_once ABSPATH . 'wp-admin/includes/image.php';

( static function (): void {
	$demo    = json_decode( (string) file_get_contents( __DIR__ . '/' . ( 'zh_CN' === get_locale() ? 'zh_CN' : 'en' ) . '.json' ), true );
	$uploads = wp_upload_dir();
	update_option( 'blogname', $demo['name'] );
	update_option( 'date_format', $demo['date_format'] );
	$GLOBALS['wp_rewrite']->set_permalink_structure( '/%postname%/' );
	wp_update_term( (int) get_option( 'default_category' ), 'category', array( 'name' => $demo['category'] ) );
	wp_update_user(
		array(
			'ID'           => 1,
			'display_name' => $demo['author'],
		)
	);
	wp_delete_post( 1, true );
	wp_delete_post( 2, true );
	kses_remove_filters(); // The posts are our own, and nobody is logged in here who may keep checkboxes.

	$replace = array(
		'{{home}}'    => home_url(),
		'{{uploads}}' => $uploads['url'],
	);
	$images  = array();
	$added   = array();
	foreach ( $demo['images'] as $id => $file ) {
		$path  = $uploads['path'] . '/' . $file;
		$image = array_search( $file, $added, true );
		if ( ! $image ) {
			copy( __DIR__ . '/' . $file, $path );
			$image = wp_insert_attachment(
				array(
					'post_title'     => pathinfo( $file, PATHINFO_FILENAME ),
					'post_mime_type' => 'image/jpeg',
				),
				$path
			);
			wp_update_attachment_metadata( $image, wp_generate_attachment_metadata( $image, $path ) );
			$added[ $image ] = $file;
		}
		$images[ $id ]               = $image;
		$replace[ "wp-image-$id\"" ] = "wp-image-$image\"";
	}

	foreach ( $demo['posts'] as $post ) {
		$id = wp_insert_post(
			wp_slash(
				array(
					'post_title'   => $post['title'],
					'post_name'    => $post['slug'],
					'post_content' => strtr( $post['content'], $replace ),
					'post_status'  => 'publish',
					'post_author'  => 1,
					'post_date'    => wp_date( 'Y-m-d H:i:s', time() - $post['days'] * DAY_IN_SECONDS ),
					'tags_input'   => $post['tags'],
					'meta_input'   => array( '_notion_page_id' => $post['page'] ),
				)
			)
		);
		if ( isset( $images[ $post['image'] ] ) ) {
			set_post_thumbnail( $id, $images[ $post['image'] ] );
		}
	}
	flush_rewrite_rules();
} )();
