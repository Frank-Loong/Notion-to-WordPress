<?php
declare(strict_types=1);

use NTWP\Handlers\Webhook;
use NTWP\Services\Sync_Manager;

E2E::scenario( 'a sync that is cut off continues where it stopped', static function (): void {
	for ( $i = 0; $i < 130; $i++ ) {
		E2E::add( E2E::page( E2E::id(), "Page $i" ), array( E2E::p( "body $i" ) ) );
	}
	E2E::check( 'started', true === Sync_Manager::start( 'manual', true, true ) );
	$steps = 0;
	do {
		// Each step may only list one batch or import a single page.
		Sync_Manager::step( 0 );
		++$steps;
	} while ( 'running' === Sync_Manager::status()['status'] && $steps < 3 );
	E2E::same( 'still running after three tiny steps', 'running', Sync_Manager::status()['status'] );
	Sync_Manager::step( 60 );
	$status = Sync_Manager::status();
	E2E::same( 'finished', array( 'completed', 130, 0 ), array( $status['status'], $status['stats']['imported'], $status['stats']['failed'] ) );
	global $wpdb;
	E2E::same( 'no page twice', 130, (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = '_notion_page_id'" ) );
} );

E2E::scenario( 'a page that crashes PHP is skipped after a few attempts', static function (): void {
	$bad  = E2E::add( E2E::page( E2E::id(), 'Crash me' ), array( E2E::p( 'x' ) ) );
	$good = E2E::add( E2E::page( E2E::id(), 'Good' ), array( E2E::p( 'fine' ) ) );
	update_option( 'ntwp_e2e_crash', 'Crash me' );
	Sync_Manager::start( 'cron', true, true );
	for ( $i = 0; $i < 4; $i++ ) {
		try {
			E2E::sync();
		} catch ( RuntimeException $crash ) {
			// Expected: the process died. Its lock expires on its own; here we skip the wait.
			delete_option( 'ntwp_sync_lock' );
			unset( $crash );
		}
	}
	E2E::check( 'other pages are imported', false !== strpos( E2E::content( $good ), 'fine' ) );
	$status = Sync_Manager::status();
	E2E::same( 'job ends and names the page', array( 'completed', 'Crash me' ), array( $status['status'], $status['stats']['errors'][0]['page'] ?? '' ), $status );
	E2E::sync();
	E2E::same( 'later syncs leave it alone', array( 'completed', 0 ), array( Sync_Manager::status()['status'], Sync_Manager::status()['stats']['failed'] ) );
	E2E::check( 'bad page has no broken post', null === E2E::post( $bad ) || 'publish' !== E2E::post( $bad )->post_status || '' !== E2E::content( $bad ) );
} );

E2E::scenario( 'a sync can be cancelled', static function (): void {
	for ( $i = 0; $i < 5; $i++ ) {
		E2E::add( E2E::page( E2E::id(), "Page $i" ), array( E2E::p( 'body' ) ) );
	}
	Sync_Manager::start( 'manual', true, true );
	Sync_Manager::step( 0 );
	Sync_Manager::cancel();
	E2E::same( 'cancelled', 'cancelled', Sync_Manager::status()['status'] );
	E2E::sync();
	E2E::same( 'next scheduled sync works normally', 5, E2E::post_count() );
} );

E2E::scenario( 'the trash belongs to the person who used it', static function (): void {
	$id   = E2E::id();
	$page = E2E::page( $id, 'Mine' );
	E2E::add( $page, array( E2E::p( 'v1' ) ) );
	E2E::sync();
	wp_trash_post( E2E::post( $id )->ID );
	E2E::sync();
	Sync_Manager::start( 'manual', false, true );
	Sync_Manager::step( 60 );
	E2E::same( 'trashed by hand stays trashed, even in a full sync', 'trash', E2E::post( $id )->post_status );
	E2E::add( array_merge( $page, array( 'last_edited_time' => gmdate( 'c' ) ) ), array( E2E::p( 'v2' ) ) );
	E2E::sync();
	E2E::check( 'returns once it is edited in Notion', 'publish' === E2E::post( $id )->post_status && false !== strpos( E2E::content( $id ), 'v2' ), E2E::post( $id )->post_status );

	E2E::add( array_merge( $page, array( 'in_trash' => true ) ) );
	E2E::sync();
	E2E::same( 'deleted in Notion', 'trash', E2E::post( $id )->post_status );
	E2E::add( array_merge( $page, array( 'in_trash' => false ) ), array( E2E::p( 'v2' ) ) );
	E2E::sync();
	E2E::same( 'restored in Notion → restored here', 'publish', E2E::post( $id )->post_status );
	E2E::same( 'still one post', 1, E2E::post_count() );

	update_post_meta( E2E::post( $id )->ID, '_notion_protect_from_deletion', 'yes' );
	E2E::add( array_merge( $page, array( 'in_trash' => true ) ) );
	E2E::sync();
	E2E::same( 'protected post stays', 'publish', E2E::post( $id )->post_status );
} );

E2E::scenario( 'deleted pages can become drafts instead', static function (): void {
	E2E::set_option( 'deletion_action', 'draft' );
	$id   = E2E::id();
	$page = E2E::page( $id, 'Draft me' );
	E2E::add( $page, array( E2E::p( 'x' ) ) );
	E2E::sync();
	E2E::add( array_merge( $page, array( 'in_trash' => true ) ) );
	E2E::sync();
	E2E::same( 'draft', 'draft', E2E::post( $id )->post_status );
	E2E::add( array_merge( $page, array( 'in_trash' => false ) ), array( E2E::p( 'x' ) ) );
	E2E::sync();
	E2E::same( 'published again', 'publish', E2E::post( $id )->post_status );
} );

E2E::scenario( 'child pages are as visible as their parent', static function (): void {
	$parent = E2E::id();
	$child  = E2E::block( 'child_page', array( 'title' => 'Child' ) );
	E2E::add( E2E::page( $parent, 'Parent' ), array( E2E::block( 'toggle', array( 'rich_text' => E2E::rich( 'more' ) ), array( $child ) ) ) );
	E2E::add( array( 'id' => $child['id'], 'parent' => array( 'type' => 'block_id', 'block_id' => E2E::id() ), 'last_edited_time' => gmdate( 'c', time() - 7200 ), 'properties' => array( 'title' => array( 'type' => 'title', 'title' => array( array( 'plain_text' => 'Child' ) ) ) ) ), array( E2E::p( 'secret child' ) ) );
	E2E::sync();
	E2E::same( 'public parent → public child', 'publish', E2E::post( $child['id'] )->post_status );
	$blocks = array( E2E::block( 'toggle', array( 'rich_text' => E2E::rich( 'more' ) ), array( $child ) ) );
	E2E::add( E2E::page( $parent, 'Parent', array( 'Status' => E2E::select( 'Draft' ) ), array( 'last_edited_time' => gmdate( 'c', time() - 300 ) ) ), $blocks );
	E2E::sync();
	E2E::same( 'parent unpublished → child unpublished', 'draft', E2E::post( $child['id'] )->post_status );
	E2E::add( E2E::page( $parent, 'Parent', array( 'Password' => array( 'type' => 'rich_text', 'rich_text' => E2E::rich( 'pw' ) ) ), array( 'last_edited_time' => gmdate( 'c', time() - 200 ) ) ), $blocks );
	E2E::sync();
	E2E::same( 'password protects the child, too', 'pw', E2E::post( $child['id'] )->post_password );
} );

E2E::scenario( 'links between pages become local once both exist', static function (): void {
	$first  = E2E::id();
	$second = E2E::id();
	$block  = E2E::p( 'target paragraph' );
	$link   = static fn( string $href ): array => E2E::block( 'paragraph', array( 'rich_text' => E2E::rich( 'link', array(), $href ) ) );
	E2E::add( E2E::page( $first, 'First' ), array( $link( '/' . str_replace( '-', '', $second ) ), $link( 'https://www.notion.so/ws/Second-' . str_replace( '-', '', $second ) . '?pvs=4#' . str_replace( '-', '', $block['id'] ) ), $link( 'https://example.com/page#0123456789abcdef' ) ) );
	E2E::sync();
	E2E::check( 'unknown page: links to Notion', false !== strpos( E2E::content( $first ), 'https://www.notion.so/' . str_replace( '-', '', $second ) ), E2E::content( $first ) );
	E2E::add( E2E::page( $second, 'Second' ), array( $block ) );
	E2E::sync();
	$html      = E2E::content( $first );
	$permalink = (string) get_permalink( E2E::post( $second )->ID );
	E2E::check( 'then to the local page', false !== strpos( $html, 'href="' . esc_url( $permalink ) . '"' ) && false === strpos( $html, 'notion.so' ), $html );
	E2E::check( 'block links keep their anchor', false !== strpos( $html, esc_url( $permalink ) . '#notion-block-' . $block['id'] ), $html );
	E2E::check( 'other links are left alone', false !== strpos( $html, 'href="https://example.com/page#0123456789abcdef"' ), $html );
} );

E2E::scenario( 'webhooks are authenticated and never lost', static function (): void {
	foreach ( array( 'webhook_enabled' => 1, 'webhook_token' => 'tok3n', 'webhook_signature_verification' => 1 ) as $key => $value ) {
		E2E::set_option( $key, $value );
	}
	$id   = E2E::add( E2E::page( E2E::id(), 'Hook' ), array( E2E::p( 'v1' ) ) );
	$send = static function ( array $body, ?string $signature = null, array $server = array() ): int {
		$raw     = (string) json_encode( $body );
		$request = new WP_REST_Request( 'POST', '/notion-to-wordpress/v1/webhook/tok3n' );
		$request->set_header( 'content-type', 'application/json' );
		$request->set_header( 'x-notion-signature', $signature ?? 'sha256=' . hash_hmac( 'sha256', $raw, 'key' ) );
		$request->set_body( $raw );
		$previous = $_SERVER;
		$_SERVER  = array_merge( $_SERVER, $server );
		$status   = ( new Webhook() )->handle_webhook( new_request( $request ) )->get_status();
		$_SERVER  = $previous;
		return $status;
	};
	$event = array( 'id' => wp_generate_uuid4(), 'timestamp' => gmdate( 'c', time() - 7200 ), 'type' => 'page.content_updated', 'entity' => array( 'type' => 'page', 'id' => $id ), 'data' => array( 'parent' => array( 'type' => 'database', 'id' => E2E::DB ) ) );

	E2E::same( 'no signing key yet → refused', 403, $send( $event ) );
	E2E::same( 'handshake', 200, $send( array( 'verification_token' => 'key' ) ) );
	wp_cache_flush();
	E2E::same( 'the same token again', 200, $send( array( 'verification_token' => 'key' ) ) );
	E2E::same( 'nobody can replace the signing key', 403, $send( array( 'verification_token' => 'forged' ) ) );
	E2E::same( 'wrong signature', 403, $send( $event, 'sha256=00' ) );
	E2E::same( 'two hours old (a repeated delivery) is accepted', 200, $send( $event ) );
	E2E::same( 'the same event again is accepted, too', 200, $send( $event ) );
	global $wpdb;
	E2E::same( 'stored once', 1, (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE 'ntwp\_evt\_%'" ) );

	update_option( 'ntwp_sync_lock', ( time() + 60 ) . '|busy' );
	do_action( 'ntwp_process_webhook_events' );
	E2E::same( 'waits for a running sync', 1, (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE 'ntwp\_evt\_%'" ) );
	delete_option( 'ntwp_sync_lock' );
	do_action( 'ntwp_process_webhook_events' );
	E2E::check( 'then imports the page', false !== strpos( E2E::content( $id ), 'v1' ) );
	E2E::same( 'queue empty', 0, (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE 'ntwp\_evt\_%'" ) );

	E2E::set_option( 'webhook_ip_whitelist', '203.0.113.0/24, 2001:db8::/32' );
	E2E::same( 'other address refused', 403, $send( $event, null, array( 'REMOTE_ADDR' => '198.51.100.7' ) ) );
	E2E::same( 'forged X-Forwarded-For refused', 403, $send( $event, null, array( 'REMOTE_ADDR' => '198.51.100.7', 'HTTP_X_FORWARDED_FOR' => '203.0.113.9' ) ) );
	E2E::same( 'allowed IPv4 range', 200, $send( $event, null, array( 'REMOTE_ADDR' => '203.0.113.9' ) ) );
	E2E::same( 'allowed IPv6 range', 200, $send( $event, null, array( 'REMOTE_ADDR' => '2001:db8::7' ) ) );
	delete_option( 'ntwp_evt_' . md5( $event['id'] ) );
} );

E2E::scenario( 'embedded databases refresh although Notion reports no change', static function (): void {
	$inline = 'c0000000-0000-4000-8000-00000000000a';
	$row    = static fn( string $title ): array => array_merge( E2E::page( 'c0000000-0000-4000-8000-0000000000ff', $title ), array( 'parent' => array( 'type' => 'database_id', 'database_id' => $inline ) ) );
	$block  = array_merge( E2E::block( 'child_database', array( 'title' => 'Inline' ) ), array( 'id' => $inline ) );
	E2E::mock( 'put', array( 'databases' => array( E2E::database( $inline, array( 'Title' => array( 'id' => 'title', 'type' => 'title' ) ) ) ), 'pages' => array( $row( 'Old row' ) ) ) );
	$id = E2E::add( E2E::page( E2E::id(), 'Host' ), array( $block ) );
	E2E::sync();
	E2E::check( 'row shown', false !== strpos( E2E::content( $id ), 'Old row' ) );
	E2E::mock( 'put', array( 'pages' => array( $row( 'New row' ) ) ) );
	Sync_Manager::start( 'manual', true, true );
	Sync_Manager::step( 60 );
	E2E::check( 'manual sync shows the new row at once', false !== strpos( E2E::content( $id ), 'New row' ) );
} );

E2E::scenario( 'a sync respects the rate limit of Notion', static function (): void {
	for ( $i = 0; $i < 12; $i++ ) {
		E2E::add( E2E::page( E2E::id(), "Page $i" ), array( E2E::p( 'body' ) ) );
	}
	E2E::mock( 'put', array( 'rateLimit' => 6 ) );
	E2E::sync();
	E2E::same( 'all pages arrive', array( 12, 0 ), array( E2E::post_count(), Sync_Manager::status()['stats']['failed'] ) );
} );
