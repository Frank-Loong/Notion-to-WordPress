<?php
declare(strict_types=1);

/** Writes the finished demo site to demo/content, from where the demo in WordPress Playground reads it. */
function e2e_export_demo( string $language, string $folder ): void {
	$images  = array();
	$replace = array( '/ href="https:\/\/www\.notion\.so\/[^"]*"/' => '' ); // These pages do not exist.
	foreach ( get_posts( array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'numberposts' => -1 ) ) as $image ) {
		// The same picture can be in the library under several names.
		$file                 = (string) get_attached_file( $image->ID );
		$name                 = substr( (string) md5_file( $file ), 0, 8 );
		$images[ $image->ID ] = "$name.jpg";
		copy( $file, "$folder/$name.jpg" );
		$replace[ '/' . preg_quote( preg_replace( '/\.jpg$/', '', (string) wp_get_attachment_url( $image->ID ) ), '/' ) . '((?:-\d+x\d+)?\.jpg)/' ] = '{{uploads}}/' . $name . '$1';
	}
	$replace[ '/' . preg_quote( home_url(), '/' ) . '/' ] = '{{home}}';

	$posts = array();
	foreach ( get_posts( array( 'numberposts' => -1, 'orderby' => 'date', 'order' => 'ASC' ) ) as $post ) {
		$content = (string) preg_replace( array_keys( $replace ), array_values( $replace ), (string) $post->post_content );
		if ( preg_match( '/127\.0\.0\.1|wp-content\/uploads/', $content ) ) {
			throw new RuntimeException( "{$post->post_title} contains an address that only exists here." );
		}
		$posts[] = array(
			'title'   => $post->post_title,
			'slug'    => urldecode( $post->post_name ),
			'days'    => (int) round( ( time() - (int) get_post_timestamp( $post ) ) / DAY_IN_SECONDS ),
			'tags'    => wp_get_post_tags( $post->ID, array( 'fields' => 'names' ) ),
			'page'    => get_post_meta( $post->ID, '_notion_page_id', true ),
			'image'   => get_post_thumbnail_id( $post ),
			'content' => $content,
		);
	}
	$demo = array(
		'name'        => get_option( 'blogname' ),
		'author'      => get_userdata( 1 )->display_name,
		'category'    => get_cat_name( (int) get_option( 'default_category' ) ),
		'date_format' => get_option( 'date_format' ),
		'images'      => $images,
		'posts'       => $posts,
	);
	file_put_contents( $folder . '/' . ( 'en' === $language ? 'en' : 'zh_CN' ) . '.json', json_encode( $demo, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR ) . "\n" );
}
