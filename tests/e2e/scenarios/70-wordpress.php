<?php
declare(strict_types=1);

use NTWP\Framework\Installer;
use NTWP\Services\Sync_Manager;

E2E::scenario( 'the block editor format survives saving in WordPress', static function (): void {
	E2E::set_option( 'output_format', 'gutenberg' );
	$ids = array();
	foreach ( array( 'core', 'current', 'rich-media' ) as $name ) {
		$file         = dirname( __DIR__, 2 ) . '/fixtures/notion/' . $name . ( 'rich-media' === $name ? '' : '-content' ) . '-blocks.json';
		$ids[ $name ] = E2E::add( E2E::page( E2E::id(), $name ), json_decode( (string) file_get_contents( $file ), true, 512, JSON_THROW_ON_ERROR ) );
	}
	E2E::sync();

	$html  = E2E::content( $ids['core'] );
	$names = array_column( parse_blocks( $html ), 'blockName' );
	foreach ( array( 'core/paragraph', 'core/heading', 'core/list', 'core/separator', 'core/html' ) as $block ) {
		E2E::check( "WordPress recognizes $block", in_array( $block, $names, true ), $names );
	}
	E2E::check( 'code stays escaped', false !== strpos( $html, 'if (a &lt; b &amp;&amp; b &gt; 0)' ) );
	E2E::check( 'nested content is kept', false !== strpos( $html, 'Nested paragraph' ) && false !== strpos( $html, 'Hidden detail' ) );
	E2E::same( 'every block that opens also closes', substr_count( $html, '<!-- wp:' ), substr_count( $html, '<!-- /wp:' ) );

	$html   = E2E::content( $ids['current'] );
	$levels = array_column( array_column( parse_blocks( $html ), 'attrs' ), 'level' );
	E2E::check( 'fourth-level heading', in_array( 4, $levels, true ), $levels );
	foreach ( array( 'Template child body', 'Tab child body', 'Meeting summary body', 'Legacy transcript' ) as $text ) {
		E2E::check( $text, false !== strpos( $html, $text ) );
	}
	E2E::check( 'unknown blocks cannot inject markup', false === strpos( $html, 'onclick="alert(1)"' ) );
	E2E::check( 'external links open safely', (bool) preg_match( '/<a (?=[^>]*target="_blank")[^>]*rel="noopener noreferrer"/', $html ) );

	$html = E2E::content( $ids['rich-media'] );
	foreach ( array( 'notion-equation', 'mermaid', '<pre', '<video' ) as $markup ) {
		E2E::check( "$markup is kept", false !== strpos( $html, $markup ) );
	}
	E2E::same( 'only trusted sites are embedded', 1, preg_match_all( '#<iframe[^>]+src="https://www\.youtube(?:-nocookie)?\.com/embed/#', $html ) );
	E2E::same( 'no other frame', 1, substr_count( $html, '<iframe' ) );
} );

E2E::scenario( 'three levels of pages keep their structure', static function (): void {
	$type   = array( 'Type' => E2E::select( 'Page' ) );
	$child  = E2E::block( 'child_page', array( 'title' => 'Child' ) );
	$grand  = E2E::block( 'child_page', array( 'title' => 'Grandchild' ) );
	$parent = E2E::id();
	$below  = static fn( string $id ): array => array( 'parent' => array( 'type' => 'page_id', 'page_id' => $id ) );
	$bare   = static fn( string $id, string $title, string $above, int $age ): array => array_merge( E2E::page( $id, $title ), $below( $above ), array( 'properties' => array( 'title' => array( 'id' => 'title', 'type' => 'title', 'title' => array( array( 'plain_text' => $title ) ) ) ), 'last_edited_time' => gmdate( 'c', time() - $age ) ) );
	E2E::add( E2E::page( $parent, 'Parent', $type ), array( $child ) );
	E2E::add( $bare( $child['id'], 'Child', $parent, 7200 ), array( $grand ) );
	E2E::add( $bare( $grand['id'], 'Grandchild', $child['id'], 7200 ), array( E2E::p( 'deep v1' ) ) );
	E2E::sync();
	$posts = array_map( array( E2E::class, 'post' ), array( $parent, $child['id'], $grand['id'] ) );
	E2E::same( 'three pages', array( 'page', 'page', 'page' ), array_map( static fn( $post ) => $post->post_type ?? null, $posts ) );
	E2E::same( 'nested as in Notion', array( $posts[0]->ID, $posts[1]->ID ), array( $posts[1]->post_parent, $posts[2]->post_parent ) );

	E2E::add( $bare( $grand['id'], 'Grandchild', $child['id'], 0 ), array( E2E::p( 'deep v2' ) ) );
	E2E::sync();
	E2E::check( 'an edit three levels down arrives', false !== strpos( E2E::content( $grand['id'] ), 'deep v2' ) );

	E2E::add( array_merge( $bare( $grand['id'], 'Grandchild', $child['id'], 0 ), array( 'in_trash' => true, 'archived' => true ) ) );
	E2E::sync();
	E2E::same( 'a deleted child goes to the trash', 'trash', E2E::post( $grand['id'] )->post_status );
	E2E::add( array_merge( $bare( $grand['id'], 'Grandchild', $child['id'], 0 ), array( 'in_trash' => false, 'archived' => false ) ), array( E2E::p( 'deep v3' ) ) );
	E2E::sync();
	E2E::same( 'and returns as the same post', array( $posts[2]->ID, 'publish' ), array( E2E::post( $grand['id'] )->ID, E2E::post( $grand['id'] )->post_status ) );

	wp_update_post( array( 'ID' => $posts[0]->ID, 'post_type' => 'post' ) );
	E2E::add( E2E::page( $parent, 'Parent', $type, array( 'last_edited_time' => gmdate( 'c' ) ) ), array( $child ) );
	E2E::sync();
	E2E::same( 'a type chosen in WordPress is kept', 'post', E2E::post( $parent )->post_type );
	E2E::same( 'pages are never nested below a post', 0, E2E::post( $child['id'] )->post_parent );
	E2E::check( 'but still lead back to it', false !== strpos( E2E::content( $child['id'] ), (string) get_permalink( $posts[0]->ID ) ) );
} );

E2E::scenario( 'an emptied database is only cleared of deleted pages', static function (): void {
	$deleted = array();
	for ( $i = 0; $i < 12; $i++ ) {
		$deleted[] = E2E::add( E2E::page( E2E::id(), "Page $i" ), array( E2E::p( 'x' ) ) );
	}
	$moved = E2E::add( E2E::page( E2E::id(), 'Moved' ), array( E2E::p( 'x' ) ) );
	E2E::sync();
	foreach ( $deleted as $id ) {
		E2E::add( E2E::page( $id, 'Gone', array(), array( 'in_trash' => true ) ) );
	}
	E2E::add( E2E::page( $moved, 'Moved', array(), array( 'parent' => array( 'type' => 'database_id', 'database_id' => 'd0000000-0000-4000-8000-00000000000f' ) ) ) );
	E2E::sync();
	E2E::same( 'twelve posts removed', 12, Sync_Manager::status()['stats']['deleted'] );
	E2E::same( 'recoverable', array( 'trash' ), array_values( array_unique( array_map( static fn( string $id ): string => E2E::post( $id )->post_status ?? 'missing', $deleted ) ) ) );
	E2E::same( 'a page moved elsewhere is no deletion', 'publish', E2E::post( $moved )->post_status );
} );

E2E::scenario( 'websites that refuse to be embedded become cards', static function (): void {
	$embed = static fn( array $headers ): array => E2E::block( 'embed', array( 'url' => E2E::mock_origin() . '/site/article' . ( $headers ? '?' . http_build_query( $headers ) : '' ) ) );
	$cases = array(
		'no restriction'                   => array( array(), true ),
		'X-Frame-Options'                  => array( array( 'x-frame-options' => 'DENY' ), false ),
		'frame-ancestors with other sites' => array( array( 'content-security-policy' => "default-src 'self'; frame-ancestors https://other.example" ), false ),
		'frame-ancestors with any site'    => array( array( 'x-frame-options' => 'DENY', 'content-security-policy' => 'frame-ancestors *' ), true ),
	);
	foreach ( $cases as $name => list( $headers, $framed ) ) {
		$id = E2E::add( E2E::page( E2E::id(), $name ), array( $embed( $headers ) ) );
		E2E::sync();
		$html = E2E::content( $id );
		E2E::check( $name . ( $framed ? ': embedded' : ': card' ), $framed === ( false !== strpos( $html, '<iframe' ) ) && $framed === ( false === strpos( $html, 'notion-embed-card' ) ), $html );
	}
} );

E2E::scenario( 'the schedule follows the settings', static function (): void {
	delete_option( 'notion_to_wordpress_options' );
	Installer::deactivate();
	Installer::activate();
	$event = wp_get_scheduled_event( Sync_Manager::CRON_HOOK );
	E2E::same( 'new installation: every ten minutes', 600, $event ? $event->interval : null );
	E2E::set_option( 'sync_schedule', 'hourly' );
	Installer::activate();
	E2E::same( 'activation keeps the chosen schedule', 'hourly', wp_get_schedule( Sync_Manager::CRON_HOOK ) );
	E2E::set_option( 'sync_schedule', 'manual' );
	Installer::ensure_schedules();
	E2E::same( 'manual: no event', false, wp_next_scheduled( Sync_Manager::CRON_HOOK ) );
	E2E::set_option( 'sync_schedule', 'daily' );
	Installer::ensure_schedules();
	wp_clear_scheduled_hook( Sync_Manager::CRON_HOOK );
	do_action( 'init' );
	E2E::same( 'a lost event returns with the next visit', 'daily', wp_get_schedule( Sync_Manager::CRON_HOOK ) );
	Installer::deactivate();
	E2E::same( 'deactivated: no event', false, wp_next_scheduled( Sync_Manager::CRON_HOOK ) );
} );

E2E::scenario( 'data of older versions is taken over', static function (): void {
	$id   = E2E::add( E2E::page( E2E::id(), 'Old post' ), array( E2E::p( 'new text' ) ) );
	$post = wp_insert_post( array( 'post_title' => 'Old post', 'post_content' => 'old text', 'post_status' => 'publish', 'meta_input' => array( '_notion_page_id' => str_replace( '-', '', $id ), '_notion_content_hash' => 'x' ) ) );
	delete_option( 'ntwp_schema' );
	E2E::set_option( 'webhook_delete_action', 'draft' );
	E2E::set_option( 'performance_level', 'aggressive' );
	E2E::set_option( 'database_sync_state', array( 'x' => array( 'last_sync_time' => '2099-01-01 00:00:00' ) ) );
	Installer::maybe_upgrade();
	$options = get_option( 'notion_to_wordpress_options' );
	E2E::same( 'the deletion setting is kept', 'draft', $options['deletion_action'] ?? null );
	E2E::check( 'settings without effect are gone', ! isset( $options['performance_level'], $options['database_sync_state'] ) && ! isset( $options['webhook_delete_action'] ) );
	E2E::sync();
	E2E::same( 'the existing post is updated', array( 1, $post ), array( E2E::post_count(), Sync_Manager::status()['stats']['updated'] ? $post : 0 ) );
	E2E::check( 'with the current content', false !== strpos( (string) get_post( $post )->post_content, 'new text' ), get_post( $post )->post_content );
} );

E2E::scenario( 'removing the plugin leaves the content, unless told otherwise', static function (): void {
	global $wpdb;
	$settings = get_option( 'notion_to_wordpress_options' );
	E2E::mock( 'put', array( 'files' => array( 'own.png' => array( 'type' => 'image/png', 'base64' => e2e_png( 90 ) ) ) ) );
	$id = E2E::add( E2E::page( E2E::id(), 'Mine' ), array( E2E::block( 'image', array( 'type' => 'file', 'file' => array( 'url' => E2E::mock_origin() . '/files/own.png?X-Amz-Algorithm=AWS4' ) ) ) ) );
	E2E::sync();
	$post  = E2E::post( $id )->ID;
	$other = wp_insert_post( array( 'post_title' => 'notion-by-hand', 'post_status' => 'publish' ) );
	$photo = wp_insert_post( array( 'post_title' => 'notion-photo', 'post_type' => 'attachment', 'post_status' => 'inherit' ) );
	$left  = static fn(): array => $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'notion\_to\_wordpress%' OR option_name LIKE 'ntwp\_%'" );

	Installer::uninstall();
	wp_cache_flush();
	E2E::same( 'no settings left', array(), $left() );
	E2E::same( 'no scheduled event left', false, wp_next_scheduled( Sync_Manager::CRON_HOOK ) );
	E2E::same( 'the post is still there', 'publish', get_post_status( $post ) );

	update_option( 'notion_to_wordpress_options', $settings );
	E2E::sync();
	E2E::same( 'a new installation recognizes it', array( 1, $post ), array( E2E::post_count(), E2E::post( $id )->ID ) );

	E2E::set_option( 'delete_on_uninstall', 1 );
	Installer::uninstall();
	wp_cache_flush();
	E2E::same( 'on request, posts and files are deleted', 0, (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE ID <> " . (int) $other . ' AND ID <> ' . (int) $photo . " AND post_type IN ('post', 'attachment')" ) );
	E2E::same( 'other content is not', array( 'publish', 'attachment' ), array( get_post_status( $other ), get_post_type( $photo ) ) );
	E2E::same( 'no settings left', array(), $left() );
} );
