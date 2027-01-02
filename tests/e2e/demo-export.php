<?php
declare(strict_types=1);

/** Writes the finished demo site to demo/content, from where the demo in WordPress Playground reads it. */
function e2e_export_demo( string $language, string $folder ): void {
	$files   = array();
	$replace = array();
	$posts   = get_posts( array( 'post_type' => array( 'post', 'page' ), 'post_status' => 'publish', 'numberposts' => -1, 'orderby' => 'date', 'order' => 'ASC', 'meta_key' => '_notion_page_id' ) );
	foreach ( $posts as $post ) {
		// A whole address, so that post 12 does not match post 123.
		$replace[ '/' . preg_quote( (string) get_permalink( $post ), '/' ) . '(?=["#])/' ] = "{{post:{$post->ID}}}";
	}
	$replace['/ href="https:\/\/www\.notion\.so\/[^"]*"/'] = ''; // These pages do not exist.
	foreach ( get_posts( array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'numberposts' => -1 ) ) as $attachment ) {
		// The same file can be in the library under several names.
		$file  = (string) get_attached_file( $attachment->ID );
		$name  = substr( (string) md5_file( $file ), 0, 8 );
		$type  = pathinfo( $file, PATHINFO_EXTENSION );
		$url   = (string) wp_get_attachment_url( $attachment->ID );
		$files[ $attachment->ID ] = "$name.$type";
		copy( $file, "$folder/$name.$type" );
		$replace[ '/' . preg_quote( substr( $url, 0, -1 - strlen( $type ) ), '/' ) . '((?:-\d+x\d+)?\.' . $type . ')/' ] = '{{uploads}}/' . $name . '$1';
	}
	$replace[ '/' . preg_quote( home_url(), '/' ) . '/' ] = '{{home}}';

	// As in English, because encoded addresses are hard to read.
	$slugs = array( '子页面' => 'subpage', '下水之前' => 'before-you-launch', '池塘守则' => 'rules-of-the-pond', '沉了怎么办' => 'when-it-sinks' );
	$items = array();
	foreach ( $posts as $post ) {
		$content = (string) preg_replace( array_keys( $replace ), array_values( $replace ), (string) $post->post_content );
		if ( preg_match( '/127\.0\.0\.1|wp-content\/uploads|\{\{home\}\}\/?\?p/', $content ) ) {
			throw new RuntimeException( "{$post->post_title} contains an address that only exists here." );
		}
		$items[] = array(
			'id'       => $post->ID,
			'type'     => $post->post_type,
			'parent'   => $post->post_parent,
			'title'    => $post->post_title,
			'slug'     => $slugs[ $post->post_title ] ?? urldecode( $post->post_name ),
			'excerpt'  => $post->post_excerpt,
			'password' => $post->post_password,
			'sticky'   => is_sticky( $post->ID ),
			'order'    => $post->menu_order,
			'days'     => (int) round( ( time() - (int) get_post_timestamp( $post ) ) / DAY_IN_SECONDS ),
			'category' => wp_get_post_categories( $post->ID, array( 'fields' => 'names' ) )[0] ?? '',
			'tags'     => wp_get_post_tags( $post->ID, array( 'fields' => 'names' ) ),
			'page'     => get_post_meta( $post->ID, '_notion_page_id', true ),
			'image'    => get_post_thumbnail_id( $post ),
			'content'  => $content,
		);
	}
	// Parents come first.
	usort( $items, static fn( array $a, array $b ): int => array( $a['parent'] > 0, -$a['days'], $a['order'] ) <=> array( $b['parent'] > 0, -$b['days'], $b['order'] ) );
	$demo = array(
		'name'        => get_option( 'blogname' ),
		'author'      => get_userdata( 1 )->display_name,
		'date_format' => get_option( 'date_format' ),
		'files'       => $files,
		'posts'       => $items,
	);
	file_put_contents( $folder . '/' . ( 'en' === $language ? 'en' : 'zh_CN' ) . '.json', json_encode( $demo, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR ) . "\n" );
}
