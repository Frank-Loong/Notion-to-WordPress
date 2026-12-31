<?php
declare(strict_types=1);

E2E::scenario( 'removing a value in Notion removes it in WordPress', static function (): void {
	$id = E2E::id();
	E2E::add(
		E2E::page( $id, 'Tagged', array( 'Tags' => E2E::multi( 'one', 'two' ), 'Categories' => E2E::multi( 'News' ), 'Summary' => array( 'type' => 'rich_text', 'rich_text' => E2E::rich( 'intro' ) ), 'Password' => array( 'type' => 'rich_text', 'rich_text' => E2E::rich( 'secret' ) ) ) ),
		array( E2E::p( 'x' ) )
	);
	E2E::sync();
	$post = E2E::post( $id );
	E2E::same( 'tags set', array( 'one', 'two' ), wp_get_post_tags( $post->ID, array( 'fields' => 'names' ) ) );
	E2E::same( 'password set', 'secret', $post->post_password );
	E2E::add(
		E2E::page( $id, 'Tagged', array( 'Tags' => E2E::multi( 'two' ), 'Categories' => E2E::multi(), 'Summary' => array( 'type' => 'rich_text', 'rich_text' => array() ), 'Password' => array( 'type' => 'rich_text', 'rich_text' => array() ) ), array( 'last_edited_time' => gmdate( 'c', time() - 60 ) ) ),
		array( E2E::p( 'x' ) )
	);
	E2E::set_option( 'database_sync_state', array() );
	E2E::sync();
	$post = E2E::post( $id );
	E2E::same( 'removed tag is gone', array( 'two' ), wp_get_post_tags( $post->ID, array( 'fields' => 'names' ) ) );
	E2E::check( 'removed category is gone', ! in_array( 'News', wp_get_post_categories( $post->ID, array( 'fields' => 'names' ) ), true ) );
	E2E::same( 'password lifted', '', $post->post_password );
	E2E::same( 'excerpt cleared', '', $post->post_excerpt );
	E2E::add( E2E::page( $id, 'Tagged', array( 'Tags' => E2E::multi(), 'Categories' => E2E::multi() ), array( 'last_edited_time' => gmdate( 'c' ) ) ), array( E2E::p( 'x' ) ) );
	E2E::set_option( 'database_sync_state', array() );
	E2E::sync();
	E2E::same( 'last tag is gone', array(), wp_get_post_tags( $post->ID, array( 'fields' => 'names' ) ) );
} );

E2E::scenario( 'custom fields sync on schedule, not only by hand', static function (): void {
	E2E::set_option( 'custom_field_mappings', array( array( 'notion_property' => 'Price', 'wp_field' => 'price', 'field_type' => 'number' ) ) );
	$id = E2E::id();
	E2E::add( E2E::page( $id, 'Item', array( 'Price' => array( 'type' => 'number', 'number' => 42 ) ) ), array( E2E::p( 'x' ) ) );
	E2E::sync();
	E2E::same( 'price', '42', get_post_meta( E2E::post( $id )->ID, 'price', true ) );
} );

E2E::scenario( 'dates respect timezone and later changes', static function (): void {
	update_option( 'timezone_string', 'Asia/Shanghai' );
	$id   = E2E::id();
	$date = static fn( string $start ): array => array( 'Date' => array( 'type' => 'date', 'date' => array( 'start' => $start ) ) );
	E2E::add( E2E::page( $id, 'Dated', $date( '2026-03-01T10:00:00.000+00:00' ) ), array( E2E::p( 'x' ) ) );
	E2E::sync();
	E2E::same( 'UTC time shown in site time', '2026-03-01 18:00:00', E2E::post( $id )->post_date );
	E2E::same( 'gmt', '2026-03-01 10:00:00', E2E::post( $id )->post_date_gmt );
	E2E::add( E2E::page( $id, 'Dated', $date( '2026-04-02' ), array( 'last_edited_time' => gmdate( 'c' ) ) ), array( E2E::p( 'x' ) ) );
	E2E::set_option( 'database_sync_state', array() );
	E2E::sync();
	E2E::same( 'changed date', '2026-04-02 00:00:00', E2E::post( $id )->post_date );
	E2E::same( 'changed gmt', '2026-04-01 16:00:00', E2E::post( $id )->post_date_gmt );
} );

E2E::scenario( 'an author chosen in WordPress is kept', static function (): void {
	$user = username_exists( 'writer' ) ?: wp_create_user( 'writer', 'x', 'w@example.test' );
	$id   = E2E::id();
	E2E::add( E2E::page( $id, 'Authored' ), array( E2E::p( 'x' ) ) );
	E2E::sync();
	wp_update_post( array( 'ID' => E2E::post( $id )->ID, 'post_author' => $user ) );
	E2E::add( E2E::page( $id, 'Authored', array(), array( 'last_edited_time' => gmdate( 'c' ) ) ), array( E2E::p( 'y' ) ) );
	E2E::set_option( 'database_sync_state', array() );
	E2E::sync();
	E2E::same( 'author', (string) $user, (string) E2E::post( $id )->post_author );
} );

E2E::scenario( 'a deletion webhook moves the post to the trash', static function (): void {
	E2E::set_option( 'webhook_enabled', 1 );
	E2E::set_option( 'webhook_token', 'tok3n' );
	E2E::set_option( 'webhook_signature_verification', 0 );
	$id = E2E::id();
	E2E::add( E2E::page( $id, 'Bye' ), array( E2E::p( 'x' ) ) );
	E2E::sync();
	$send = static function ( string $type ) use ( $id ): void {
		$request = new WP_REST_Request( 'POST', '/notion-to-wordpress/v1/webhook/tok3n' );
		$request->set_header( 'content-type', 'application/json' );
		$request->set_body( (string) json_encode( array( 'id' => wp_generate_uuid4(), 'type' => $type, 'entity' => array( 'type' => 'page', 'id' => $id ), 'data' => array( 'parent' => array( 'type' => 'database', 'id' => E2E::DB ) ) ) ) );
		( new \NTWP\Handlers\Webhook() )->handle_webhook( new_request( $request ) );
		do_action( 'ntwp_process_webhook_events' );
	};
	$send( 'page.deleted' );
	E2E::same( 'page still live in Notion → post stays', 'publish', E2E::post( $id )->post_status ?? 'missing' );
	E2E::add( E2E::page( $id, 'Bye', array(), array( 'in_trash' => true, 'archived' => true ) ) );
	$send( 'page.deleted' );
	E2E::same( 'recoverable from trash', 'trash', E2E::post( $id )->post_status ?? 'permanently deleted' );
} );

/** Populate the URL parameter the REST server would have extracted. */
function new_request( WP_REST_Request $request ): WP_REST_Request {
	$request->set_url_params( array( 'token' => 'tok3n' ) );
	return $request;
}
