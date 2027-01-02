<?php
declare(strict_types=1);

use Foldship\Services\Sync_Manager;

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

E2E::scenario( 'text arrives as it was written', static function (): void {
	$title = 'If a<b & c <canvas>';
	$id    = E2E::add(
		E2E::page( E2E::id(), $title, array( 'Summary' => array( 'type' => 'rich_text', 'rich_text' => E2E::rich( 'Uses <video> & co.' ) ) ) ),
		array( E2E::block( 'code', array( 'language' => 'shell', 'rich_text' => E2E::rich( "https://www.youtube.com/watch?v=dQw4w9WgXcQ\n[gallery]" ) ) ) )
	);
	$link  = E2E::add( E2E::page( E2E::id(), 'Link' ), array( E2E::block( 'link_to_page', array( 'type' => 'page_id', 'page_id' => $id ) ) ) );
	E2E::sync();
	E2E::sync();
	$plain = static fn( string $html ): string => html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES | ENT_HTML5 );
	$post  = E2E::post( $id );
	E2E::same( 'title', $title, $plain( $post->post_title ) );
	E2E::same( 'excerpt', 'Uses <video> & co.', $plain( $post->post_excerpt ) );
	E2E::check( 'title in a link', false !== strpos( $plain( E2E::rendered( $link ) ), $title ), E2E::content( $link ) );
	E2E::same( 'code with an address and a shortcode', "https://www.youtube.com/watch?v=dQw4w9WgXcQ\n[gallery]", trim( $plain( E2E::rendered( $id ) ) ) );
} );

E2E::scenario( 'dates in a sentence follow the format and time zone of the site', static function (): void {
	$dates = array(
		'2026年5月1日'                       => array( 'start' => '2026-05-01', 'end' => null ),
		'2026年5月1日 → 2026年5月3日'           => array( 'start' => '2026-05-01', 'end' => '2026-05-03' ),
		'2026年5月2日 06:30 → 08:00'         => array( 'start' => '2026-05-01T22:30:00.000+00:00', 'end' => '2026-05-02T00:00:00.000+00:00' ),
		'2026年5月2日 06:30 → 2026年5月3日 06:30' => array( 'start' => '2026-05-01T22:30:00.000+00:00', 'end' => '2026-05-02T22:30:00.000+00:00' ),
	);
	$text  = array();
	foreach ( $dates as $date ) {
		$text[] = E2E::block( 'paragraph', array( 'rich_text' => array( array( 'type' => 'mention', 'mention' => array( 'type' => 'date', 'date' => $date ), 'plain_text' => $date['start'], 'href' => null, 'annotations' => array() ) ) ) );
	}
	$former = array( get_option( 'date_format' ), get_option( 'time_format' ) );
	update_option( 'date_format', 'Y年n月j日' );
	update_option( 'time_format', 'H:i' );
	$id = E2E::add( E2E::page( E2E::id(), 'Dates' ), $text );
	E2E::sync();
	update_option( 'date_format', $former[0] );
	update_option( 'time_format', $former[1] );
	preg_match_all( '#<p [^>]*>([^<]*)</p>#', E2E::content( $id ), $found );
	E2E::same( 'days, ranges and times', array_keys( $dates ), $found[1] );
} );

E2E::scenario( 'an automatic excerpt is made of sentences', static function (): void {
	$id = E2E::add(
		E2E::page( E2E::id(), 'Excerpt' ),
		array(
			E2E::block( 'table_of_contents', array() ),
			E2E::block( 'equation', array( 'expression' => 'x^2' ) ),
			E2E::block( 'code', array( 'language' => 'mermaid', 'rich_text' => E2E::rich( 'graph LR' ) ) ),
			E2E::block( 'table', array(), array( E2E::block( 'table_row', array( 'cells' => array( E2E::rich( 'cell' ) ) ) ) ) ),
			E2E::block( 'heading_2', array( 'rich_text' => E2E::rich( 'Heading' ) ) ),
			E2E::p( 'First sentence.' ),
		)
	);
	E2E::sync();
	E2E::same( 'only text', 'Heading First sentence.', preg_replace( '/\s+/', ' ', trim( get_the_excerpt( E2E::post( $id ) ) ) ) );
	E2E::check( 'the page itself is complete', false !== strpos( E2E::rendered( $id ), 'graph LR' ) );
} );

E2E::scenario( 'database tables show every property type', static function (): void {
	$inline = 'c0000000-0000-4000-8000-000000000009';
	$schema = array();
	$values = array(
		'Qty'     => array( 'number', 0, '0' ),
		'Done'    => array( 'checkbox', true, 'is-checked' ),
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
	$base = (string) getenv( 'FOLDSHIP_TEST_BASE_URL' );
	if ( '' === $base ) {
		return;
	}
	$plain = wp_insert_post( array( 'post_title' => 'Plain', 'post_content' => 'nothing special', 'post_status' => 'publish' ) );
	$id    = E2E::id();
	$math  = E2E::id();
	E2E::add( E2E::page( $id, 'Text only' ), array( E2E::p( 'just text' ) ) );
	E2E::add( E2E::page( $math, 'Math' ), array( E2E::block( 'equation', array( 'expression' => 'x^2' ) ), E2E::block( 'code', array( 'language' => 'css', 'rich_text' => E2E::rich( 'a { }' ) ) ) ) );
	E2E::sync();
	$get = static fn( int $post ): string => (string) file_get_contents( $base . '/?p=' . $post );
	$own = static fn( string $html ): int => preg_match_all( '#(?:src|href)=["\'][^"\']*plugins/foldship/#', $html );
	$styled = static fn( string $html ): int => substr_count( $html, '.notion-code{' );
	$html   = $get( $plain );
	E2E::same( 'non-Notion page: nothing', array( 0, 0 ), array( $own( $html ), $styled( $html ) ) );
	$html = $get( E2E::post( $id )->ID );
	E2E::same( 'text page: no files, and the styles in the page', array( 0, 1 ), array( $own( $html ), $styled( $html ) ) );
	$html = $get( E2E::post( $math )->ID );
	E2E::check( 'math page: KaTeX without Mermaid', false !== strpos( $html, 'katex.min.js' ) && ! preg_match( '#<script[^>]*mermaid\.min\.js#', $html ) );
	E2E::check( 'code page: highlighting', (bool) preg_match( '#<script[^>]*/js/code\.js#', $html ) );
	$html = (string) file_get_contents( $base . '/?s=t' );
	E2E::check( 'list with excerpts: no scripts', 0 === $own( $html ) && 1 === $styled( $html ) && false !== strpos( $html, 'Math' ), implode( ' ', preg_match_all( '#plugins/foldship/[^"\']*#', $html, $found ) ? $found[0] : array() ) );
} );

E2E::scenario( 'boards, relations and content without access', static function (): void {
	$inline = 'c0000000-0000-4000-8000-0000000000b0';
	$source = 'e0000000-0000-4000-8000-0000000000b0';
	$denied = 'c0000000-0000-4000-8000-0000000000b1';
	$empty  = 'c0000000-0000-4000-8000-0000000000b2';
	$shared = E2E::id();
	$target = E2E::add( E2E::page( E2E::id(), 'Related' ), array( E2E::p( 'x' ) ) );
	$option = static fn( string $name ): array => array( 'id' => "o$name", 'name' => $name );
	$schema = array(
		'Title' => array( 'id' => 'title', 'type' => 'title' ),
		'Year'  => array( 'id' => 'y', 'type' => 'select', 'select' => array( 'options' => array( $option( '2024' ), $option( '2025' ), $option( '2026' ) ) ) ),
		'State' => array( 'id' => 's', 'type' => 'status', 'status' => array( 'options' => array( $option( 'Draft' ), $option( 'Review' ) ), 'groups' => array( array( 'name' => 'To do', 'option_ids' => array( 'oDraft' ) ), array( 'name' => 'Doing', 'option_ids' => array( 'oReview' ) ) ) ) ),
		'Link'  => array( 'id' => 'l', 'type' => 'relation' ),
		'Site'  => array( 'id' => 'u', 'type' => 'url' ),
	);
	$row    = static fn( string $title, ?string $year, string $state ): array => E2E::page( E2E::id(), $title, array( 'Year' => array( 'type' => 'select', 'select' => null === $year ? null : $option( $year ) ), 'State' => array( 'type' => 'status', 'status' => $option( $state ) ), 'Link' => array( 'type' => 'relation', 'relation' => array( array( 'id' => $target ), array( 'id' => $shared ) ) ), 'Site' => array( 'type' => 'url', 'url' => 'https://www.example.com/a/' ) ), array( 'parent' => array( 'type' => 'data_source_id', 'data_source_id' => $source, 'database_id' => $inline ) ) );
	$board  = static fn( array $group ): array => array( 'id' => 'f0000000-0000-4000-8000-0000000000b0', 'type' => 'board', 'parent' => array( 'type' => 'database_id', 'database_id' => $inline ), 'data_source_id' => $source, 'configuration' => array( 'type' => 'board', 'group_by' => $group, 'properties' => array( array( 'property_id' => 'l' ), array( 'property_id' => 'u' ) ) ) );
	$block  = static fn( string $id, string $title ): array => array_merge( E2E::block( 'child_database', array( 'title' => $title ) ), array( 'id' => $id ) );
	E2E::mock(
		'put',
		array(
			'databases' => array( E2E::database( $inline, $schema ), E2E::database( $empty, $schema ) ),
			'pages'     => array( $row( 'Row one', '2025', 'Draft' ), $row( 'Row two', '2024', 'Review' ), $row( 'Row three', null, 'Draft' ), E2E::page( $shared, 'Not published here', array(), array( 'parent' => array( 'type' => 'workspace', 'workspace' => true ) ) ) ),
			'views'     => array( $board( array( 'type' => 'select', 'property_id' => 'y', 'sort' => array( 'type' => 'descending' ), 'hide_empty_groups' => false ) ) ),
		)
	);
	$id = E2E::add(
		E2E::page( E2E::id(), 'Board' ),
		array(
			$block( $inline, 'Inline' ),
			$block( $denied, 'No access' ),
			$block( $empty, 'Nothing' ),
			E2E::block( 'link_to_page', array( 'type' => 'page_id', 'page_id' => $shared ) ),
			E2E::block( 'link_to_page', array( 'type' => 'page_id', 'page_id' => E2E::id() ) ),
			E2E::block( 'link_to_page', array( 'type' => 'database_id', 'database_id' => $inline ) ),
			E2E::block( 'bookmark', array( 'url' => "https://www.notion.so/$inline?v=" . E2E::id() ) ),
			E2E::block( 'bookmark', array( 'url' => "https://www.notion.so/$inline" ) ),
			E2E::block( 'bookmark', array( 'url' => "https://site.notion.site/$inline?v=" . E2E::id() ) ),
			E2E::block( 'numbered_list_item', array( 'rich_text' => E2E::rich( 'third' ), 'list_start_index' => 3, 'list_format' => 'letters' ) ),
			E2E::block( 'video', array( 'type' => 'external', 'external' => array( 'url' => 'https://vimeo.com/76979871/abc123' ) ) ),
			E2E::block( 'video', array( 'type' => 'external', 'external' => array( 'url' => 'https://www.bilibili.com/video/BV1xx411c7mD?p=2' ) ) ),
		)
	);
	E2E::sync();
	$html = E2E::content( $id );
	E2E::same( 'the page arrives', 0, Sync_Manager::status()['stats']['failed'] ?? null );
	E2E::check( 'groups that are numbers, sorted, with the empty one', (bool) preg_match( '#notion-database-board.*2026.*2025.*Row one.*2024.*Row two#s', $html ), $html );
	E2E::check( 'rows without a group come along', false !== strpos( $html, 'Row three' ) );
	E2E::check( 'related pages are links', false !== strpos( $html, (string) get_permalink( E2E::post( $target )->ID ) ), $html );
	E2E::check( 'short addresses', false !== strpos( $html, '>example.com/a</a>' ), $html );
	E2E::check( 'a database without access shows its title', false !== strpos( $html, 'No access' ) );
	E2E::check( 'an empty database says so', (bool) preg_match( '#<h4 class="notion-database-title">DB</h4><p class="notion-database-note">[^<]+</p>#', $html ), substr( $html, (int) strpos( $html, 'No access' ) ) );
	E2E::check( 'a linked page has its title', false !== strpos( $html, '>Not published here</a>' ), $html );
	E2E::same( 'a linked database, too', 2, substr_count( $html, '>DB</a>' ) );
	E2E::same( 'others have a card', 2, substr_count( $html, 'notion-embed-card ' ) );
	E2E::check( 'numbered lists keep their start and style', (bool) preg_match( '#<ol[^>]* start="3" type="a"#', $html ), $html );
	E2E::check( 'Vimeo and Bilibili play', false !== strpos( $html, 'player.vimeo.com/video/76979871?h=abc123' ) && false !== strpos( html_entity_decode( $html ), 'bvid=BV1xx411c7mD&page=2' ), $html );

	$dashboard = array( 'id' => E2E::id(), 'type' => 'dashboard', 'parent' => array( 'type' => 'database_id', 'database_id' => $empty ), 'data_source_id' => null, 'configuration' => array( 'type' => 'dashboard', 'rows' => array() ) );
	E2E::mock( 'put', array( 'views' => array( $dashboard, $board( array( 'type' => 'status', 'group_by' => 'group', 'property_id' => 's', 'sort' => array( 'type' => 'manual' ), 'hide_empty_groups' => true ) ) ) ) );
	Sync_Manager::start( 'manual', true, true );
	Sync_Manager::step( 60 );
	E2E::check( 'groups of a status', (bool) preg_match( '#To do.*Row one.*Doing.*Row two#s', E2E::content( $id ) ), E2E::content( $id ) );
	E2E::check( 'an empty dashboard says so, too', (bool) preg_match( '#<h4 class="notion-database-title">DB</h4><p class="notion-database-note">[^<]+</p>#', E2E::content( $id ) ), E2E::content( $id ) );
} );

E2E::scenario( 'a view that Notion does not give out leaves the others', static function (): void {
	$inline = 'c0000000-0000-4000-8000-0000000000fd';
	$source = 'e0000000-0000-4000-8000-0000000000fd';
	$view   = static fn( string $type ): array => array( 'id' => E2E::id(), 'type' => $type, 'name' => 'Untitled', 'parent' => array( 'type' => 'database_id', 'database_id' => $inline ), 'data_source_id' => $source );
	$row    = E2E::page( E2E::id(), 'Only row', array(), array( 'parent' => array( 'type' => 'data_source_id', 'data_source_id' => $source, 'database_id' => $inline ) ) );
	$block  = array_merge( E2E::block( 'child_database', array( 'title' => 'New database' ) ), array( 'id' => $inline ) );
	$widget = $view( 'feed' );
	$board  = array( 'dashboard_view_id' => 'x' ) + $view( 'table' );
	$dash   = $view( 'dashboard' );
	$dash   = array( 'data_source_id' => null, 'configuration' => array( 'type' => 'dashboard', 'rows' => array( array( 'widgets' => array( array( 'view_id' => $widget['id'] ), array( 'view_id' => $board['id'] ) ) ) ) ) ) + $dash;
	$widget['dashboard_view_id'] = $board['dashboard_view_id'] = $dash['id'];
	E2E::mock( 'put', array( 'databases' => array( E2E::database( $inline, array(), array( 'title' => array() ) ) ), 'sources' => array( array( 'id' => $source, 'properties' => array( 'Depth' => array( 'id' => 'dp', 'type' => 'number' ) ) ) ), 'pages' => array( array( 'properties' => $row['properties'] + array( 'Depth' => array( 'id' => 'dp', 'type' => 'number', 'number' => 4217 ) ) ) + $row ), 'views' => array( $view( 'feed' ), $view( 'table' ), $view( 'board' ), $dash, $widget, $board ) ) );
	E2E::set_option( 'embedded_database_tabs', 1 );
	$id = E2E::add( E2E::page( E2E::id(), 'With a feed' ), array( $block ) );
	E2E::sync();
	$html = E2E::content( $id );
	preg_match_all( '#<div class="notion-tab-title">([^<]+)</div>#', $html, $tabs );
	E2E::same( 'the other views are there, named by their kind', array( 'Table', 'Board', 'Dashboard' ), $tabs[1] );
	E2E::check( 'with their rows', false !== strpos( $html, 'Only row' ), $html );
	E2E::check( 'and the properties of the data source that they show', false !== strpos( $html, '4217' ), $html );
	E2E::check( 'a dashboard keeps its other widgets', 1 === substr_count( $html, '<section class="notion-dashboard-widget' ), $html );
	E2E::check( 'no placeholder as a title', false === strpos( $html, 'New database' ) && false === strpos( $html, 'Untitled' ), $html );
	E2E::set_option( 'embedded_database_tabs', 0 );
	E2E::sync();
	$html = E2E::content( $id );
	E2E::check( 'alone, the first view that can be read is shown', false !== strpos( $html, 'notion-database-table' ) && false !== strpos( $html, '4217' ), $html );
} );

E2E::scenario( 'every kind of view', static function (): void {
	require_once dirname( __DIR__ ) . '/showcase.php';
	E2E::set_option( 'embedded_database_tabs', 1 );
	$id = E2E::add( E2E::page( E2E::id(), 'Views' ), e2e_all_views() );
	E2E::sync();
	$html   = E2E::rendered( $id );
	preg_match_all( '#<section class="notion-panel"><div class="notion-tab-title">([^<]+)</div>(.*?)(?=<section class="notion-panel|<h2)#s', $html, $found );
	E2E::same( 'all views, in the order of Notion', '按类型 进度 日历 排期 清单 每月字数 地图 投稿 概览', implode( ' ', $found[1] ) );
	$panels = array_combine( array( 'table', 'board', 'calendar', 'timeline', 'list', 'chart', 'map', 'form', 'dashboard' ), $found[2] );
	foreach ( array( 'table', 'board', 'calendar', 'timeline', 'list', 'map' ) as $type ) {
		$missing = array_filter( array( '春日阅读清单', 'Notion 模板入门', '城市散步笔记', '用公式写作', '夏天的二十首歌', '搭建个人知识库', '年中回顾', '图表怎么选' ), static fn( string $title ): bool => false === strpos( $panels[ $type ], $title ) );
		E2E::same( "$type: every row", array(), $missing );
	}
	E2E::same( 'the groups of a table follow the options', array( '文章', '教程', '随笔' ), preg_match_all( '#<summary><span class="notion-tag[^>]*>([^<]+)#', $panels['table'], $groups ) ? $groups[1] : array() );
	E2E::check( 'numbers keep their format', false !== strpos( $panels['table'], '>5,400<' ) && false !== strpos( $panels['table'], '>45%<' ), $panels['table'] );
	E2E::same( 'a calendar has one table per month', 7, substr_count( $panels['calendar'], '<table' ) );
	E2E::check( 'an entry of a timeline is as long as its dates', (bool) preg_match( '#left: 0%; ?width: 5\.202%#', $panels['timeline'] ), $panels['timeline'] );
	E2E::check( 'a chart adds up its values', (bool) preg_match( '#<tr><th[^>]*>Feb 2026</th>.*?5,400.*?1,800#s', $panels['chart'] ), $panels['chart'] );
	E2E::check( 'a month without entries is part of the chart', false !== strpos( $panels['chart'], '>May 2026' ), $panels['chart'] );
	E2E::same( 'a map has a pin for each place', 5, substr_count( $panels['map'], 'notion-map-pin' ) );
	E2E::check( 'a form is a link, and its answers stay private', false !== strpos( $panels['form'], 'href="https://www.notion.so/form"' ) && false === strpos( $panels['form'], '图表怎么选' ), $panels['form'] );
	E2E::same( 'a dashboard has all its widgets', 4, substr_count( $panels['dashboard'], '<section class="notion-dashboard-widget' ) );
	E2E::check( 'with totals and averages', false !== strpos( $panels['dashboard'], '21,600' ) && false !== strpos( $panels['dashboard'], '3,925' ), $panels['dashboard'] );
	E2E::check( 'uploaded HTML cannot reach the page', (bool) preg_match( '#<iframe [^>]*sandbox="(?![^"]*allow-same-origin)[^"]*"#', $html ), $html );
	E2E::check( 'and keeps its characters', (bool) preg_match( '#srcdoc="([^"]*)"#', $html, $source ) && false !== strpos( html_entity_decode( $source[1], ENT_QUOTES | ENT_HTML5 ), '<p id="a">[gallery] &lt;b&gt;</p>' ), $source[1] ?? '' );
	E2E::check( 'merged cells', false !== strpos( $html, 'colspan="2"' ) && false !== strpos( $html, 'rowspan="2"' ), $html );

	E2E::set_option( 'embedded_database_tabs', 0 );
	E2E::sync();
	$html = E2E::content( $id );
	E2E::check( 'or only the first view', false !== strpos( $html, 'notion-database-table' ) && false === strpos( $html, 'notion-database-board' ), $html );
	$before = E2E::post( $id )->post_modified_gmt;
	sleep( 1 );
	E2E::sync();
	E2E::same( 'the next sync changes nothing', $before, E2E::post( $id )->post_modified_gmt );
} );
