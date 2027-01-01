<?php
declare(strict_types=1);

use Foldship\Framework\Placed_Databases;
use Foldship\Services\Sync_Manager;
use Foldship\Utils\Sync_Lock;

E2E::scenario( 'a database from the settings can be shown on any page', static function (): void {
	$inline = 'c0000000-0000-4000-8000-0000000000c1';
	$source = 'e0000000-0000-4000-8000-0000000000c1';
	$key    = str_replace( '-', '', $inline );
	$schema = array( 'Title' => array( 'id' => 'title', 'type' => 'title' ) );
	$row    = static fn( string $id, string $title ): array => E2E::page( $id, $title, array(), array( 'parent' => array( 'type' => 'data_source_id', 'data_source_id' => $source, 'database_id' => $inline ) ) );
	$view   = static fn( string $type ): array => array( 'id' => E2E::id(), 'type' => $type, 'parent' => array( 'type' => 'database_id', 'database_id' => $inline ), 'data_source_id' => $source, 'configuration' => array( 'type' => $type ) );
	$first  = $view( 'table' );
	$second = $view( 'gallery' );
	$item   = E2E::id();
	E2E::mock( 'put', array( 'databases' => array( E2E::database( $inline, $schema ) ), 'pages' => array( $row( $item, 'Oolong' ) ), 'views' => array( $first, $second ) ) );
	$whole = "https://www.notion.so/team/Tea-$key?pvs=4";
	$cards = "https://www.notion.so/$key?v=" . str_replace( '-', '', $second['id'] );
	$page  = static fn( string $link ): string => (string) get_permalink( wp_insert_post( array( 'post_title' => 'Prices', 'post_type' => 'page', 'post_status' => 'publish', 'post_content' => '<!-- wp:shortcode -->[foldship_database link="' . $link . '"]<!-- /wp:shortcode -->' ) ) );
	$get   = static fn( string $url ): string => wp_remote_retrieve_body( wp_remote_get( $url ) );
	$table = $page( $whole );
	$other = $page( $cards );
	wp_clear_scheduled_hook( Placed_Databases::REFRESH_HOOK );

	$html = $get( $table );
	E2E::check( 'not without the settings', false === strpos( $html, 'foldship_database' ) && false === strpos( $html, 'not in the list' ), $html );
	wp_set_current_user( 1 );
	E2E::check( 'editors see why', false !== strpos( do_shortcode( '[foldship_database link="' . $whole . '"]' ), 'not in the list' ) );

	E2E::set_option( 'placed_databases', array( $key, "$key?v=" . str_replace( '-', '', $second['id'] ) ) );
	E2E::check( 'editors see that it is being read', false !== strpos( do_shortcode( '[foldship_database link="' . $whole . '"]' ), 'being read' ) );
	wp_set_current_user( 0 );
	E2E::same( 'visitors see nothing', '', do_shortcode( '[foldship_database link="' . $whole . '"]' ) );
	E2E::check( 'it is read soon', (bool) wp_next_scheduled( Placed_Databases::REFRESH_HOOK ) );

	$lock = new Sync_Lock();
	$lock->acquire();
	wp_clear_scheduled_hook( Placed_Databases::REFRESH_HOOK );
	do_action( Placed_Databases::REFRESH_HOOK );
	$lock->release();
	E2E::check( 'but not during a sync', (bool) wp_next_scheduled( Placed_Databases::REFRESH_HOOK ) && '' === do_shortcode( '[foldship_database link="' . $whole . '"]' ) );
	do_action( Placed_Databases::REFRESH_HOOK );
	$html = $get( $table );
	E2E::check( 'the first view is shown', false !== strpos( $html, '<table class="notion-table' ) && false !== strpos( $html, 'Oolong' ), $html );
	$head = (string) strstr( $html, '</head>', true );
	E2E::check( 'with its styles in the head', false !== strpos( $head, 'foldship-database' ) || false !== strpos( $head, '.notion-database' ), $head );
	E2E::check( 'and its script', false !== strpos( $html, 'foldshipContent' ) );
	$html = $get( $other );
	E2E::check( 'or the view of the link', false !== strpos( $html, 'notion-gallery-item' ) && false === strpos( $html, '<table class="notion-table' ), $html );
	E2E::mock( 'stats' );
	$get( $table );
	E2E::same( 'visitors never wait for Notion', 0, E2E::mock( 'stats' )['total'] );

	E2E::mock( 'put', array( 'pages' => array( $row( $item, 'Sencha' ) ) ) );
	E2E::sync_with( 'add_action( "foldship_cache_purged", static fn( $ids ) => update_option( "foldship_e2e_purged", $ids ) );' );
	E2E::check( 'every sync updates it', false !== strpos( $get( $table ), 'Sencha' ) );
	$purged = array_map( 'intval', (array) get_option( 'foldship_e2e_purged' ) );
	sort( $purged );
	E2E::same( 'and the pages of cache plugins', array( url_to_postid( $table ), url_to_postid( $other ) ), $purged );
	wp_clear_scheduled_hook( Placed_Databases::REFRESH_HOOK );
	E2E::mock( 'stats' );
	Sync_Manager::start( 'manual', true, true );
	Sync_Manager::step( 20 );
	E2E::same( 'nobody waits for it after a manual one', array( true, 'completed' ), array( (bool) wp_next_scheduled( Placed_Databases::REFRESH_HOOK ), Sync_Manager::status()['status'] ) );

	E2E::mock( 'fault', array( 'match' => '/databases/', 'status' => 404, 'times' => 20 ) );
	do_action( Placed_Databases::REFRESH_HOOK );
	E2E::check( 'visitors keep the last state when Notion refuses', false !== strpos( $get( $table ), 'Sencha' ) );

	$stored = static fn(): int => (int) $GLOBALS['wpdb']->get_var( "SELECT COUNT(*) FROM {$GLOBALS['wpdb']->options} WHERE option_name LIKE 'foldship\_placed\_%'" );
	E2E::same( 'both are stored', 2, $stored() );
	E2E::set_option( 'placed_databases', array() );
	E2E::check( 'a removed one disappears at once', false === strpos( $get( $table ), 'Sencha' ) );
	do_action( Placed_Databases::REFRESH_HOOK );
	E2E::same( 'and is deleted', 0, $stored() );
} );
