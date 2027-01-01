<?php
declare(strict_types=1);

E2E::scenario( 'edits reach WordPress whatever the site timezone', static function (): void {
	foreach ( array( 'Asia/Shanghai', 'America/Los_Angeles' ) as $timezone ) {
		E2E::reset();
		update_option( 'timezone_string', $timezone );
		$id = E2E::id();
		E2E::add( E2E::page( $id, 'Post' ), array( E2E::p( 'version one' ) ) );
		E2E::sync();
		E2E::sync();
		E2E::add( E2E::page( $id, 'Post', array(), array( 'last_edited_time' => gmdate( 'c' ) ) ), array( E2E::p( 'version two' ) ) );
		E2E::sync();
		E2E::check( "$timezone edit synced", false !== strpos( E2E::content( $id ), 'version two' ), E2E::content( $id ) );
	}
	update_option( 'timezone_string', 'Asia/Shanghai' );
} );

E2E::scenario( 'two edits within the same minute are both picked up', static function (): void {
	$id   = E2E::id();
	$time = array( 'last_edited_time' => gmdate( 'c' ) );
	E2E::add( E2E::page( $id, 'Fast', array(), $time ), array( E2E::p( 'draft one' ) ) );
	E2E::sync();
	E2E::add( E2E::page( $id, 'Fast', array(), $time ), array( E2E::p( 'draft two' ) ) );
	E2E::sync();
	E2E::check( 'second edit synced', false !== strpos( E2E::content( $id ), 'draft two' ), E2E::content( $id ) );
} );

E2E::scenario( 'an idle sync is cheap and changes nothing', static function (): void {
	$ids = array();
	for ( $i = 0; $i < 120; $i++ ) {
		$ids[] = E2E::add( E2E::page( E2E::id(), "Page $i", array( 'Date' => array( 'type' => 'date', 'date' => array( 'start' => '2026-01-05' ) ) ) ), array( E2E::p( "body $i" ) ) );
	}
	E2E::sync();
	global $wpdb;
	E2E::same( '120 posts created', 120, (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = '_notion_page_id'" ) );
	// The date of a post comes from Notion, so mark the posts to notice when they are saved again.
	$wpdb->query( "UPDATE {$wpdb->posts} SET post_modified_gmt = '2020-02-02 02:02:02' WHERE post_title <> 'Page 0'" );
	$before = $wpdb->get_var( "SELECT MD5(GROUP_CONCAT(CONCAT(ID, post_modified_gmt, MD5(post_content)) ORDER BY ID)) FROM {$wpdb->posts}" );
	E2E::mock( 'stats' );
	E2E::sync();
	$stats = E2E::mock( 'stats' );
	E2E::same( 'posts untouched', $before, $wpdb->get_var( "SELECT MD5(GROUP_CONCAT(CONCAT(ID, post_modified_gmt, MD5(post_content)) ORDER BY ID)) FROM {$wpdb->posts}" ) );
	E2E::check( 'at most 2 API requests for 120 pages', $stats['total'] <= 2, $stats );
	$post = E2E::post( $ids[0] );
	E2E::check( 'a post has the date of its last edit in Notion', abs( strtotime( $post->post_modified_gmt . ' UTC' ) - time() + 7200 ) < 120, $post->post_modified_gmt );
	E2E::same( 'in both timezones', $post->post_modified, get_date_from_gmt( $post->post_modified_gmt ) );
} );

E2E::scenario( 'a failed listing is not mistaken for "no changes"', static function (): void {
	$id = E2E::id();
	E2E::add( E2E::page( $id, 'Post' ), array( E2E::p( 'v1' ) ) );
	E2E::sync();
	E2E::add( E2E::page( $id, 'Post', array(), array( 'last_edited_time' => gmdate( 'c', time() - 120 ) ) ), array( E2E::p( 'v2' ) ) );
	E2E::mock( 'fault', array( 'match' => '/query', 'status' => 500, 'times' => 60 ) );
	E2E::sync();
	E2E::mock( 'reset' );
	E2E::mock( 'put', array( 'databases' => array( E2E::database( E2E::DB ) ) ) );
	E2E::add( E2E::page( $id, 'Post', array(), array( 'last_edited_time' => gmdate( 'c', time() - 120 ) ) ), array( E2E::p( 'v2' ) ) );
	E2E::sync();
	E2E::check( 'edit made during the outage still arrives', false !== strpos( E2E::content( $id ), 'v2' ), E2E::content( $id ) );
} );

E2E::scenario( 'overlapping syncs never duplicate a post', static function (): void {
	for ( $i = 0; $i < 12; $i++ ) {
		E2E::add( E2E::page( E2E::id(), "Page $i" ), array( E2E::p( 'body' ) ) );
	}
	E2E::sync( static function (): void { E2E::sync(); } );
	global $wpdb;
	E2E::same( '12 pages → 12 posts', 12, (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = '_notion_page_id'" ) );
} );

E2E::scenario( 'settings saved during a sync survive it', static function (): void {
	for ( $i = 0; $i < 25; $i++ ) {
		E2E::add( E2E::page( E2E::id(), "Page $i" ), array( E2E::p( 'body' ) ) );
	}
	E2E::sync( static function (): void {
		usleep( 700000 );
		E2E::set_option( 'iframe_whitelist', 'saved.example' );
	} );
	E2E::same( 'new setting kept', 'saved.example', get_option( 'foldship_options' )['iframe_whitelist'] ?? null );
} );

E2E::scenario( 'databases with several data sources sync completely', static function (): void {
	$sources = array( 'e0000000-0000-4000-8000-000000000001', 'e0000000-0000-4000-8000-000000000002' );
	E2E::mock( 'put', array( 'databases' => array( E2E::database( E2E::DB, array(), array( 'data_sources' => array( array( 'id' => $sources[0], 'name' => 'A' ), array( 'id' => $sources[1], 'name' => 'B' ) ) ) ) ) ) );
	$ids = array();
	foreach ( $sources as $source ) {
		$ids[] = E2E::add( E2E::page( E2E::id(), 'From ' . $source, array(), array( 'parent' => array( 'type' => 'data_source_id', 'data_source_id' => $source, 'database_id' => E2E::DB ) ) ), array( E2E::p( 'src' ) ) );
	}
	E2E::sync();
	E2E::check( 'pages of both sources imported', E2E::post( $ids[0] ) && E2E::post( $ids[1] ) );
} );

E2E::scenario( 'the lock changes hands only when it has expired', static function (): void {
	$option = \Foldship\Utils\Sync_Lock::OPTION;
	$expire = static fn( int $seconds ): int => (int) $GLOBALS['wpdb']->update( $GLOBALS['wpdb']->options, array( 'option_value' => ( time() + $seconds ) . '|someone' ), array( 'option_name' => $option ) );
	$first  = new \Foldship\Utils\Sync_Lock();
	$second = new \Foldship\Utils\Sync_Lock();
	E2E::same( 'one at a time', array( true, false ), array( $first->acquire(), $second->acquire() ) );
	E2E::check( 'the holder keeps it', $first->refresh() );
	$expire( -1 );
	E2E::check( 'a lock left behind by a crash is taken over', $second->acquire() );
	Closure::bind( static fn() => $first->value = ( time() + 30 ) . '|old', null, $first )();
	E2E::check( 'the previous holder notices', ! $first->refresh() );
	$first->release();
	E2E::check( 'and cannot release what is not its own', ! ( new \Foldship\Utils\Sync_Lock() )->acquire() );
	$second->release();
	E2E::check( 'free again', $first->acquire() );
	$first->release();
} );

E2E::scenario( 'a long list is read with the needed properties only', static function (): void {
	$page = static fn( int $n, array $more = array() ): array => E2E::page( sprintf( 'b0000000-0000-4000-8000-%012x', $n ), "Row $n", array( 'Notes' => e2e_text( "Note $n" ), 'Rooms: all' => array( 'type' => 'number', 'number' => $n ) ), $more );
	E2E::mock( 'put', array( 'pages' => array_map( $page, range( 1, 230 ) ) ) );
	E2E::set_option( 'custom_field_mappings', array( array( 'notion_property' => 'rooms: ALL', 'wp_field' => 'rooms', 'field_type' => 'number' ) ) );
	E2E::sync();
	E2E::same( 'everything arrives', array( 230, '230' ), array( E2E::post_count(), (string) get_post_meta( E2E::post( $page( 230 )['id'] )->ID, 'rooms', true ) ) );

	$api   = new \Foldship\Services\API( str_repeat( 'k', 40 ) );
	$first = $api->query_database( E2E::DB, null, '', array( 'title', 'rooms: ALL' ) );
	$names = static fn( array $batch ): array => array_keys( $batch['results'][0]['properties'] );
	E2E::same( 'the following batches have fewer properties', array( array( 'Title', 'Status', 'Notes', 'Rooms: all' ), array( 'Title', 'Rooms: all' ) ), array( $names( $first ), $names( $api->query_database( E2E::DB, $first['next'], '', array( 'x' ) ) ) ) );

	E2E::mock( 'stats' );
	E2E::sync();
	E2E::same( 'nothing looks changed because of that', array( 3, 0 ), array( E2E::mock( 'stats' )['requests']['POST databases/:id/query'] ?? 0, \Foldship\Services\Sync_Manager::status()['stats']['updated'] ) );

	$now = array( 'last_edited_time' => gmdate( 'c', time() - 200 ) );
	E2E::mock( 'put', array( 'pages' => array( array( 'properties' => array( 'Rooms: all' => array( 'type' => 'number', 'number' => 7 ) ) + $page( 150 )['properties'] ) + $page( 150, $now ) ) ) );
	E2E::sync_with( "add_action( 'foldship_page_imported', static fn( \$id, \$page ) => update_option( 'foldship_e2e_page', array_keys( \$page['properties'] ) ), 10, 2 );" );
	E2E::same( 'an edit is found', array( '7', 1 ), array( (string) get_post_meta( E2E::post( $page( 150 )['id'] )->ID, 'rooms', true ), \Foldship\Services\Sync_Manager::status()['stats']['updated'] ) );
	E2E::check( 'other code still gets all properties', in_array( 'Notes', (array) get_option( 'foldship_e2e_page' ), true ) );
} );
