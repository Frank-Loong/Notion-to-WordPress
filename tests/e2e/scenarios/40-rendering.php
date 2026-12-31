<?php
declare(strict_types=1);

E2E::scenario( 'blocks keep all of their content', static function (): void {
	$id     = E2E::id();
	$target = E2E::id();
	E2E::add( E2E::page( $target, 'Target' ), array( E2E::p( 'x' ) ) );
	E2E::add(
		E2E::page( $id, 'Blocks' ),
		array(
			E2E::block( 'callout', array( 'rich_text' => E2E::rich( 'callout title' ), 'icon' => array( 'type' => 'emoji', 'emoji' => '💡' ), 'color' => 'blue_background' ), array( E2E::p( 'callout body' ) ) ),
			E2E::block( 'table', array( 'has_column_header' => true, 'has_row_header' => false ), array( E2E::block( 'table_row', array( 'cells' => array( E2E::rich( 'Stock' ), E2E::rich( 'Name' ) ) ) ), E2E::block( 'table_row', array( 'cells' => array( E2E::rich( '0' ), E2E::rich( 'Widget' ) ) ) ) ) ),
			E2E::block( 'link_to_page', array( 'type' => 'page_id', 'page_id' => $target ) ),
			E2E::block( 'table_of_contents', array() ),
			E2E::block( 'heading_2', array( 'rich_text' => E2E::rich( 'Section A' ) ) ),
			E2E::block( 'heading_2', array( 'rich_text' => E2E::rich( 'Hidden B' ), 'is_toggleable' => true ), array( E2E::p( 'inside toggle heading' ) ) ),
			E2E::p( "first line\nsecond line" ),
			E2E::block( 'equation', array( 'expression' => 'a \\hspace{1cm} b \\frac{1}{2}' ) ),
			E2E::block( 'image', array( 'type' => 'external', 'external' => array( 'url' => 'https://img.example/x.png' ), 'caption' => E2E::rich( 'bold caption', array( 'bold' => true ) ) ) ),
		)
	);
	E2E::sync();
	E2E::sync();
	$html = E2E::content( $id );
	E2E::check( 'callout children', false !== strpos( $html, 'callout body' ) );
	E2E::check( 'a lone "0" is not dropped', (bool) preg_match( '#<td[^>]*>0</td>#', $html ) );
	E2E::check( 'link to page is a working link', false !== strpos( $html, (string) get_permalink( E2E::post( $target )->ID ) ) && false === strpos( $html, $target ) );
	E2E::check( 'table of contents lists headings', (bool) preg_match( '#notion-table-of-contents.*?href="\#[^"]+"[^>]*>Section A</a>#s', $html ) );
	E2E::check( 'toggle heading collapses', (bool) preg_match( '#<details[^>]*>\s*<summary[^>]*>.*?Hidden B.*?</summary>.*inside toggle heading.*</details>#s', $html ) );
	E2E::check( 'line break kept', (bool) preg_match( '#first line\s*<br ?/?>\s*second line#', E2E::rendered( $id ) ) );
	E2E::check( 'LaTeX \\hspace untouched', false !== strpos( $html, '\\hspace{1cm}' ) && false === strpos( $html, '\\ce{' ) );
	E2E::check( 'LaTeX backslashes not doubled', false === strpos( $html, '\\\\frac' ) );
	E2E::check( 'caption markup not shown as text', false === strpos( $html, '&lt;strong&gt;' ) );
} );

E2E::scenario( 'database tables show every property type', static function (): void {
	$inline = 'c0000000-0000-4000-8000-000000000009';
	$schema = array();
	$values = array(
		'Qty'     => array( 'number', 0, '0' ),
		'Done'    => array( 'checkbox', true, '✓' ),
		'Owner'   => array( 'people', array( array( 'name' => 'Ada' ) ), 'Ada' ),
		'Mail'    => array( 'email', 'a@b.co', 'a@b.co' ),
		'Phone'   => array( 'phone_number', '555-01', '555-01' ),
		'Sum'     => array( 'formula', array( 'type' => 'number', 'number' => 7 ), '7' ),
		'Roll'    => array( 'rollup', array( 'type' => 'array', 'array' => array( array( 'type' => 'number', 'number' => 3 ), array( 'type' => 'number', 'number' => 4 ) ) ), '3' ),
		'Doc'     => array( 'files', array( array( 'name' => 'spec.pdf', 'type' => 'external', 'external' => array( 'url' => 'https://f.example/spec.pdf' ) ) ), 'spec.pdf' ),
		'Ticket'  => array( 'unique_id', array( 'prefix' => 'T', 'number' => 12 ), 'T-12' ),
		'Range'   => array( 'date', array( 'start' => '2026-01-01', 'end' => '2026-01-09' ), '2026-01-09' ),
		'Where'   => array( 'place', array( 'lat' => 1.5, 'lon' => 2.5, 'name' => null, 'address' => '1 Main Street' ), '1 Main Street' ),
		'Created' => array( 'created_time', '2026-02-03T04:05:00.000Z', '2026' ),
	);
	$props = array();
	foreach ( $values as $name => list( $type, $value ) ) {
		$schema[ $name ] = array( 'id' => $name, 'type' => $type );
		$props[ $name ]  = array( 'type' => $type, $type => $value );
	}
	$row                     = E2E::page( E2E::id(), 'Row', $props );
	$row['parent']           = array( 'type' => 'database_id', 'database_id' => $inline );
	$schema['Title']         = array( 'id' => 'title', 'type' => 'title' );
	$block                   = E2E::block( 'child_database', array( 'title' => 'Inline' ) );
	$block['id']             = $inline;
	$id                      = E2E::id();
	E2E::mock( 'put', array( 'databases' => array( E2E::database( $inline, $schema ) ), 'pages' => array( $row ) ) );
	E2E::add( E2E::page( $id, 'Has DB' ), array( $block ) );
	E2E::sync();
	$html = E2E::content( $id );
	foreach ( $values as $name => list( $type, , $expected ) ) {
		E2E::check( $type, (bool) preg_match( '#<td[^>]*>(?:(?!</td>).)*' . preg_quote( $expected, '#' ) . '#su', $html ) );
	}
} );

E2E::scenario( 'an embedded database looks like its view in Notion', static function (): void {
	$inline = 'c0000000-0000-4000-8000-000000000010';
	$source = 'e0000000-0000-4000-8000-000000000010';
	$image  = imagecreatetruecolor( 60, 40 );
	ob_start();
	imagepng( $image );
	E2E::mock( 'put', array( 'files' => array( 'shot.png' => array( 'type' => 'image/png', 'base64' => base64_encode( (string) ob_get_clean() ) ) ) ) );
	$file   = static fn( string $name ): array => array( 'name' => $name, 'type' => 'file', 'file' => array( 'url' => E2E::mock_origin() . '/files/' . $name . '?X-Amz-Algorithm=AWS4' ) );
	$row    = E2E::page( E2E::id(), 'Row', array( 'Shots' => array( 'type' => 'files', 'files' => array( $file( 'plan.pdf' ), $file( 'shot.png' ) ) ), 'Shown' => array( 'type' => 'rich_text', 'rich_text' => E2E::rich( 'SHOWN' ) ), 'Hidden' => array( 'type' => 'rich_text', 'rich_text' => E2E::rich( 'HIDDEN' ) ) ) );
	$block  = E2E::block( 'child_database', array( 'title' => 'Inline' ) );
	$is     = static fn( string $name ): array => array( 'property' => $name, 'checkbox' => array( 'equals' => true ) );
	$schema = array( 'Title' => array( 'id' => 'title', 'type' => 'title' ), 'Shots' => array( 'id' => '%3Ashot', 'type' => 'files' ), 'Shown' => array( 'id' => 'a%7Cb', 'type' => 'rich_text' ), 'Hidden' => array( 'id' => 'h', 'type' => 'rich_text' ) );
	$view   = array(
		'id'             => E2E::id(),
		'type'           => 'gallery',
		'parent'         => array( 'type' => 'database_id', 'database_id' => $inline ),
		'data_source_id' => $source,
		'filter'         => array( 'or' => array( $is( 'A' ), array( 'and' => array( $is( 'B' ), $is( 'C' ) ) ) ) ),
		'quick_filters'  => array( 'D' => array( 'checkbox' => array( 'equals' => true ) ) ),
		'configuration'  => array( 'type' => 'gallery', 'cover' => array( 'type' => 'property', 'property_id' => ':shot' ), 'properties' => array( array( 'property_id' => 'a|b' ), array( 'property_id' => 'h', 'visible' => false ) ) ),
	);
	$block['id']   = $inline;
	$row['parent'] = array( 'type' => 'data_source_id', 'data_source_id' => $source, 'database_id' => $inline );
	E2E::mock( 'put', array( 'databases' => array( E2E::database( $inline, $schema ) ), 'pages' => array( $row ), 'views' => array( $view ) ) );
	$id = E2E::add( E2E::page( E2E::id(), 'Gallery' ), array( $block ) );
	E2E::sync();
	$html = E2E::content( $id );
	E2E::check( 'the view is read with its filters', false !== strpos( $html, 'notion-database-gallery' ), $html );
	E2E::check( 'its properties are shown, others are not', false !== strpos( $html, 'SHOWN' ) && false === strpos( $html, 'HIDDEN' ), $html );
	E2E::check( 'cards show the first image of the chosen property', (bool) preg_match( '#notion-gallery-cover"><img [^>]*src="[^"?]*/uploads[^"?]*/shot[^"?]*\.png"#', $html ), $html );
} );

E2E::scenario( 'child pages follow their parent', static function (): void {
	$parent = E2E::id();
	$child  = E2E::block( 'child_page', array( 'title' => 'Child' ) );
	E2E::add( E2E::page( $parent, 'Parent' ), array( E2E::p( 'top' ), $child ) );
	$child_page = array( 'id' => $child['id'], 'parent' => array( 'type' => 'page_id', 'page_id' => $parent ), 'created_time' => '2026-01-05T08:00:00.000Z', 'last_edited_time' => gmdate( 'c', time() - 7200 ), 'url' => 'https://www.notion.so/' . str_replace( '-', '', $child['id'] ), 'properties' => array( 'title' => array( 'type' => 'title', 'title' => array( array( 'plain_text' => 'Child' ) ) ) ) );
	E2E::add( $child_page, array( E2E::p( 'child v1' ) ) );
	E2E::sync();
	E2E::check( 'child published', false !== strpos( E2E::content( $child['id'] ), 'child v1' ) );
	E2E::check( 'parent links to the local child', false !== strpos( E2E::content( $parent ), (string) get_permalink( E2E::post( $child['id'] )->ID ) ), E2E::content( $parent ) );
	E2E::add( array_merge( $child_page, array( 'last_edited_time' => gmdate( 'c' ) ) ), array( E2E::p( 'child v2' ) ) );
	E2E::sync();
	E2E::check( 'child edit synced while the parent is unchanged', false !== strpos( E2E::content( $child['id'] ), 'child v2' ) );
	E2E::check( 'way back to the parent', false !== strpos( E2E::content( $child['id'] ), (string) get_permalink( E2E::post( $parent )->ID ) ) );
} );

E2E::scenario( 'visitors only download what a page needs', static function (): void {
	$base = (string) getenv( 'NTWP_TEST_BASE_URL' );
	if ( '' === $base ) {
		return;
	}
	$plain = wp_insert_post( array( 'post_title' => 'Plain', 'post_content' => 'nothing special', 'post_status' => 'publish' ) );
	$id    = E2E::id();
	$math  = E2E::id();
	E2E::add( E2E::page( $id, 'Text only' ), array( E2E::p( 'just text' ) ) );
	E2E::add( E2E::page( $math, 'Math' ), array( E2E::block( 'equation', array( 'expression' => 'x^2' ) ) ) );
	E2E::sync();
	$get = static fn( int $post ): string => (string) file_get_contents( $base . '/?p=' . $post );
	$own = static fn( string $html ): int => preg_match_all( '#(?:src|href)=["\'][^"\']*plugins/notion-to-wordpress/#', $html );
	E2E::same( 'non-Notion page: 0 plugin files', 0, $own( $get( $plain ) ) );
	$html = $get( E2E::post( $id )->ID );
	E2E::check( 'text page: no KaTeX, no Mermaid', false === strpos( $html, 'katex' ) && false === strpos( $html, 'mermaid' ) );
	$html = $get( E2E::post( $math )->ID );
	E2E::check( 'math page: KaTeX without Mermaid', false !== strpos( $html, 'katex.min.js' ) && ! preg_match( '#<script[^>]*mermaid\.min\.js#', $html ) );
} );
