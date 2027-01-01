<?php
/**
 * Fills the demo in WordPress Playground with posts that Foldship has made from Notion pages.
 *
 * "tests/e2e/run.sh --demo images" writes the other files of this folder.
 */
declare(strict_types=1);

defined( 'ABSPATH' ) || exit;

require_once ABSPATH . 'wp-admin/includes/image.php';
require_once ABSPATH . 'wp-admin/includes/media.php';

( static function (): void {
	$demo    = json_decode( (string) file_get_contents( __DIR__ . '/' . ( 'zh_CN' === get_locale() ? 'zh_CN' : 'en' ) . '.json' ), true );
	$uploads = wp_upload_dir();
	update_option( 'blogname', $demo['name'] );
	update_option( 'date_format', $demo['date_format'] );
	$GLOBALS['wp_rewrite']->set_permalink_structure( '/%postname%/' );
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
	$files   = array();
	$added   = array();
	foreach ( $demo['files'] as $id => $file ) {
		$path = $uploads['path'] . '/' . $file;
		$copy = array_search( $file, $added, true );
		if ( ! $copy ) {
			copy( __DIR__ . '/' . $file, $path );
			$copy = wp_insert_attachment(
				array(
					'post_title'     => pathinfo( $file, PATHINFO_FILENAME ),
					'post_mime_type' => (string) wp_check_filetype( $file )['type'],
				),
				$path
			);
			wp_update_attachment_metadata( $copy, wp_generate_attachment_metadata( $copy, $path ) );
			$added[ $copy ] = $file;
		}
		$files[ $id ]                = $copy;
		$replace[ "wp-image-$id\"" ] = "wp-image-$copy\"";
	}

	// The posts link to each other, so all of them have to exist before they get their content.
	$ids = array();
	foreach ( $demo['posts'] as $post ) {
		$categories = array();
		if ( '' !== $post['category'] && 'post' === $post['type'] ) {
			$term         = get_term_by( 'name', $post['category'], 'category' );
			$categories[] = $term ? $term->term_id : (int) wp_insert_term( $post['category'], 'category' )['term_id'];
		}
		$id = wp_insert_post(
			wp_slash(
				array(
					'post_type'     => $post['type'],
					'post_parent'   => $ids[ $post['parent'] ] ?? 0,
					'post_title'    => $post['title'],
					'post_name'     => $post['slug'],
					'post_excerpt'  => $post['excerpt'],
					'post_password' => $post['password'],
					'post_status'   => 'publish',
					'post_author'   => 1,
					'post_date'     => wp_date( 'Y-m-d H:i:s', time() - $post['days'] * DAY_IN_SECONDS ),
					'post_category' => $categories,
					'tags_input'    => $post['tags'],
					'menu_order'    => $post['order'],
					'meta_input'    => array( '_notion_page_id' => $post['page'] ),
				)
			)
		);

		$ids[ $post['id'] ] = $id;
		if ( $post['sticky'] ) {
			stick_post( $id );
		}
		if ( isset( $files[ $post['image'] ] ) ) {
			set_post_thumbnail( $id, $files[ $post['image'] ] );
		}
		$replace[ "{{post:{$post['id']}}}" ] = (string) get_permalink( $id );
	}
	foreach ( $demo['posts'] as $post ) {
		wp_update_post(
			wp_slash(
				array(
					'ID'           => $ids[ $post['id'] ],
					'post_content' => strtr( $post['content'], $replace ),
				)
			)
		);
	}
	flush_rewrite_rules();
} )();
