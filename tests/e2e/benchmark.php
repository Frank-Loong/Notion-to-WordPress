<?php
/**
 * How long a database takes to sync, against a Notion that needs 150 ms per answer.
 *
 * Real numbers depend on Notion, which allows about three requests per second on
 * average. The number of requests is therefore what matters most.
 */
declare(strict_types=1);

const PAGES = 300;

E2E::reset( array( 'debug_level' => 1 ) );
E2E::mock( 'put', array( 'latency' => (int) ( getenv( 'FOLDSHIP_LATENCY' ) ?: 150 ) ) );
$pages  = array();
$blocks = array();
for ( $number = 1; $number <= PAGES; ++$number ) {
	$page                  = E2E::page( E2E::id(), 'Page ' . $number, array( 'Tags' => E2E::multi( 'Tag ' . ( $number % 10 ) ) ) );
	$pages[]               = $page;
	$blocks[ $page['id'] ] = array_map( static fn( int $line ): array => E2E::p( 'Paragraph ' . $line . str_repeat( ' text', 40 ) ), range( 1, 20 ) );
	// Every third page has content that takes another request to read.
	if ( 0 === $number % 3 ) {
		$blocks[ $page['id'] ][] = E2E::block( 'toggle', array( 'rich_text' => E2E::rich( 'More' ) ), array( E2E::p( 'Nested' ) ) );
	}
}
foreach ( array_chunk( $pages, 100 ) as $chunk ) {
	E2E::mock( 'put', array( 'pages' => $chunk, 'blocks' => array_intersect_key( $blocks, array_flip( array_column( $chunk, 'id' ) ) ) ) );
}

$measure = static function ( string $label ): void {
	E2E::mock( 'stats' );
	$started = microtime( true );
	$used    = E2E::sync();
	$seconds = microtime( true ) - $started;
	$notion  = E2E::mock( 'stats' );
	printf( "%-20s %6.1f s  %4d requests on %3d connections  %6d queries  %4d MB\n", $label, $seconds, $notion['total'], $notion['connections'], $used['queries'] ?? 0, ( $used['memory'] ?? 0 ) / MB_IN_BYTES );
};
printf( "%d pages, %d paragraphs\n", PAGES, PAGES * 20 );
$measure( 'first sync' );
printf( "%-20s %6d\n", 'posts created', E2E::post_count() );
$measure( 'nothing changed' );
foreach ( array_slice( $pages, 0, 10 ) as $page ) {
	E2E::mock( 'put', array( 'pages' => array( array( 'id' => $page['id'], 'last_edited_time' => gmdate( 'c', time() - 600 ) ) ) ) );
}
$measure( 'ten pages edited' );
