<?php
declare(strict_types=1);

use Foldship\Services\Sync_Manager;

E2E::scenario( 'long page keeps every block', static function (): void {
	$id     = E2E::id();
	$blocks = array();
	for ( $i = 1; $i <= 250; $i++ ) {
		$blocks[] = E2E::p( "line-$i." );
	}
	$items = array();
	for ( $i = 1; $i <= 130; $i++ ) {
		$items[] = E2E::p( "nested-$i." );
	}
	$blocks[] = E2E::block( 'toggle', array( 'rich_text' => E2E::rich( 'more' ) ), $items );
	E2E::add( E2E::page( $id, 'Long' ), $blocks );
	E2E::sync();
	$html = E2E::content( $id );
	E2E::same( '250 top-level paragraphs', 250, preg_match_all( '/line-\d+\./', $html ) );
	E2E::same( '130 nested paragraphs', 130, preg_match_all( '/nested-\d+\./', $html ) );
	E2E::check( 'order kept', strpos( $html, 'line-100.' ) < strpos( $html, 'line-101.' ) && false !== strpos( $html, 'line-250.' ) );
} );

E2E::scenario( 'deeply nested content is kept', static function (): void {
	$id   = E2E::id();
	$node = E2E::block( 'bulleted_list_item', array( 'rich_text' => E2E::rich( 'level-9' ) ) );
	for ( $i = 8; $i >= 1; $i-- ) {
		$node = E2E::block( 'bulleted_list_item', array( 'rich_text' => E2E::rich( "level-$i" ) ), array( $node ) );
	}
	E2E::add( E2E::page( $id, 'Deep' ), array( $node ) );
	E2E::sync();
	E2E::same( 'all 9 levels', 9, preg_match_all( '/level-\d/', E2E::content( $id ) ) );
} );

E2E::scenario( 'lost permission never empties a published page', static function (): void {
	$id = E2E::id();
	E2E::add( E2E::page( $id, 'Shared' ), array( E2E::p( 'precious text' ) ) );
	E2E::sync();
	E2E::check( 'first sync published it', false !== strpos( E2E::content( $id ), 'precious text' ) );
	E2E::add( E2E::page( $id, 'Shared', array(), array( 'last_edited_time' => gmdate( 'c' ) ) ), array( E2E::p( 'new text' ) ) );
	E2E::mock( 'fault', array( 'match' => 'GET /v1/blocks/' . $id, 'status' => 404, 'times' => 50 ) );
	E2E::sync();
	E2E::check( 'content kept after 404', false !== strpos( E2E::content( $id ), 'precious text' ), E2E::content( $id ) );
	E2E::mock( 'reset' );
	E2E::mock( 'put', array( 'databases' => array( E2E::database( E2E::DB ) ) ) );
	E2E::add( E2E::page( $id, 'Shared', array(), array( 'last_edited_time' => gmdate( 'c' ) ) ), array( E2E::p( 'new text' ) ) );
	E2E::sync();
	E2E::check( 'recovers on the next sync', false !== strpos( E2E::content( $id ), 'new text' ), E2E::content( $id ) );
} );

E2E::scenario( 'rate limits and outages are retried', static function (): void {
	$id = E2E::id();
	E2E::add( E2E::page( $id, 'Busy' ), array( E2E::p( 'arrived' ) ) );
	E2E::mock( 'fault', array( 'match' => '/query', 'status' => 429, 'times' => 1, 'retryAfter' => 1 ) );
	E2E::mock( 'fault', array( 'match' => 'GET /v1/blocks/', 'status' => 503, 'times' => 2 ) );
	E2E::sync();
	E2E::check( 'page imported despite 429 and 503', false !== strpos( E2E::content( $id ), 'arrived' ) );
} );

E2E::scenario( 'only confirmed deletions reach the trash', static function (): void {
	$gone   = E2E::id();
	$hidden = E2E::id();
	$stays  = E2E::id();
	foreach ( array( $gone, $hidden, $stays ) as $id ) {
		E2E::add( E2E::page( $id, $id ), array( E2E::p( 'x' ) ) );
	}
	E2E::sync();
	E2E::add( E2E::page( $gone, $gone, array(), array( 'in_trash' => true, 'archived' => true ) ) );
	E2E::add( E2E::page( $hidden, $hidden, array(), array( '__hidden' => true ) ) );
	E2E::sync();
	E2E::same( 'deleted in Notion → trash', 'trash', E2E::post( $gone )->post_status ?? 'missing' );
	E2E::same( 'access revoked → kept', 'publish', E2E::post( $hidden )->post_status ?? 'missing' );
	E2E::same( 'untouched page kept', 'publish', E2E::post( $stays )->post_status ?? 'missing' );
} );

E2E::scenario( 'databases beyond the limit of a query arrive completely', static function (): void {
	for ( $i = 0; $i < 25; $i++ ) {
		E2E::add( E2E::page( E2E::id(), "Row $i", array(), array( 'last_edited_time' => gmdate( 'c', time() - 86400 + $i * 60 ) ) ), array( E2E::p( 'x' ) ) );
	}
	E2E::mock( 'put', array( 'queryLimit' => 10 ) );
	E2E::sync();
	E2E::same( 'all rows', array( 25, 0 ), array( E2E::post_count(), Sync_Manager::status()['stats']['failed'] ) );
	E2E::sync();
	E2E::same( 'and none is taken for deleted', array( 'publish' ), $GLOBALS['wpdb']->get_col( "SELECT DISTINCT post_status FROM {$GLOBALS['wpdb']->posts} WHERE post_type = 'post'" ) );
} );

E2E::scenario( 'content that Notion lists in unusual ways', static function (): void {
	$section  = E2E::id();
	$original = E2E::block( 'synced_block', array( 'synced_from' => null ), array( E2E::p( 'said once' ) ) );
	$copy     = array_merge( E2E::block( 'synced_block', array( 'synced_from' => array( 'type' => 'block_id', 'block_id' => $original['id'] ) ) ), array( 'has_children' => true ) );
	$removed  = array_merge( E2E::block( 'toggle', array( 'rich_text' => E2E::rich( 'Emptied meanwhile' ) ) ), array( 'has_children' => true ) );
	$source   = E2E::add( E2E::page( E2E::id(), 'Original' ), array( $original ) );
	$id       = E2E::add( E2E::page( E2E::id(), 'Unusual' ), array( E2E::block( 'meeting_notes', array( 'title' => E2E::rich( 'Weekly' ), 'children' => array( 'notes_block_id' => $section ) ) ), $copy, $removed, E2E::p( 'the end' ) ) );
	E2E::mock( 'put', array( 'blocks' => array( $section => array( E2E::p( 'decided' ) ) ) ) );
	E2E::sync();
	$html = E2E::content( $id );
	E2E::check( 'sections of meeting notes', false !== strpos( $html, 'decided' ), $html );
	E2E::check( 'copies of a synced block', false !== strpos( $html, 'said once' ), $html );
	E2E::check( 'a block that is gone does not stop the page', false !== strpos( $html, 'the end' ), $html );
	E2E::check( 'the original is there, too', false !== strpos( E2E::content( $source ), 'said once' ) );
} );

E2E::scenario( 'an inline database with several data sources', static function (): void {
	$inline  = 'c0000000-0000-4000-8000-0000000000c0';
	$sources = array( 'e0000000-0000-4000-8000-0000000000c1', 'e0000000-0000-4000-8000-0000000000c2' );
	$rows    = array();
	foreach ( $sources as $number => $source ) {
		$rows[] = E2E::page( E2E::id(), "From source $number", array(), array( 'parent' => array( 'type' => 'data_source_id', 'data_source_id' => $source, 'database_id' => $inline ) ) );
	}
	E2E::mock( 'put', array( 'databases' => array( E2E::database( $inline, array(), array( 'data_sources' => array_map( static fn( string $source ): array => array( 'id' => $source, 'name' => 'Source', 'properties' => array( 'Title' => array( 'id' => 'title', 'type' => 'title' ) ) ), $sources ) ) ) ), 'pages' => $rows ) );
	$id = E2E::add( E2E::page( E2E::id(), 'Host' ), array( array_merge( E2E::block( 'child_database', array( 'title' => 'Both' ) ), array( 'id' => $inline ) ) ) );
	E2E::sync();
	$html = E2E::content( $id );
	E2E::check( 'rows of all of them', false !== strpos( $html, 'From source 0' ) && false !== strpos( $html, 'From source 1' ), $html );
} );

E2E::scenario( 'a linked view of a database', static function (): void {
	$inline = 'c0000000-0000-4000-8000-0000000000d0';
	$source = 'e0000000-0000-4000-8000-0000000000d1';
	$schema = array( 'Title' => array( 'id' => 'title', 'type' => 'title' ) );
	E2E::mock(
		'put',
		array(
			'databases' => array( E2E::database( $inline, array(), array( 'title' => E2E::rich( 'Untitled' ), 'data_sources' => array( array( 'id' => $source, 'name' => 'The original' ) ), 'show_data_source_title' => true, '__linked' => true ) ) ),
			'sources'   => array( array( 'object' => 'data_source', 'id' => $source, 'properties' => $schema ) ),
			'pages'     => array( E2E::page( E2E::id(), 'A row of it', array(), array( 'parent' => array( 'type' => 'data_source_id', 'data_source_id' => $source ) ) ) ),
			'views'     => array( array( 'id' => E2E::id(), 'object' => 'view', 'type' => 'list', 'parent' => array( 'type' => 'database_id', 'database_id' => $inline ), 'data_source_id' => $source, 'configuration' => array( 'type' => 'list' ) ) ),
		)
	);
	$id = E2E::add( E2E::page( E2E::id(), 'Host' ), array( array_merge( E2E::block( 'child_database', array( 'title' => 'Untitled' ) ), array( 'id' => $inline ) ) ) );
	E2E::sync();
	$html = E2E::content( $id );
	E2E::check( 'its rows', false !== strpos( $html, 'A row of it' ), $html );
	E2E::check( 'and the name of the original', false !== strpos( $html, 'The original' ) && false === strpos( $html, 'Untitled' ), $html );
} );
