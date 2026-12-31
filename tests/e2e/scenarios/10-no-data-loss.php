<?php
declare(strict_types=1);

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
