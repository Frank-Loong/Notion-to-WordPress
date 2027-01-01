<?php
declare(strict_types=1);

use Foldship\Admin\Site_Health;
use Foldship\Handlers\Field_Writer;
use Foldship\Services\Sync_Manager;

/** Text property. */
function e2e_text( string $text ): array {
	return array( 'type' => 'rich_text', 'rich_text' => '' === $text ? array() : E2E::rich( $text ) );
}

E2E::scenario( 'every database has its own type and status', static function (): void {
	$pages = 'd0000000-0000-4000-8000-000000000002';
	E2E::mock( 'put', array( 'databases' => array( E2E::database( E2E::DB ), E2E::database( $pages ) ) ) );
	E2E::set_option( 'databases', array( array( 'id' => E2E::DB, 'post_status' => 'publish' ), array( 'id' => $pages, 'post_type' => 'page' ) ) );
	$bare = static fn( string $title, string $database ): array => E2E::page( E2E::id(), $title, array(), array( 'parent' => array( 'type' => 'database_id', 'database_id' => $database ), 'properties' => array( 'Title' => array( 'id' => 'title', 'type' => 'title', 'title' => E2E::rich( $title ) ) ) ) );
	$post = E2E::add( $bare( 'A post', E2E::DB ) );
	$page = E2E::add( $bare( 'A page', $pages ) );
	$own  = $bare( 'Decides for itself', $pages );
	$own['properties'] += array( 'Type' => E2E::select( 'Post' ), 'Status' => E2E::select( 'Private' ) );
	E2E::add( $own );
	E2E::sync();
	$seen = static fn( string $id ): array => array( E2E::post( $id )->post_type, E2E::post( $id )->post_status );
	E2E::same( 'first database', array( 'post', 'publish' ), $seen( $post ) );
	E2E::same( 'second database', array( 'page', 'draft' ), $seen( $page ) );
	E2E::same( 'properties of the page come first', array( 'post', 'private' ), $seen( $own['id'] ) );
} );

E2E::scenario( 'the words for a status can be chosen, and unfinished pages left out', static function (): void {
	$status = static fn( string $name ): array => array( 'Status' => E2E::select( $name ) );
	$now    = static fn(): array => array( 'last_edited_time' => gmdate( 'c' ) );
	$ready  = E2E::add( E2E::page( E2E::id(), 'Ready', $status( 'done' ) ), array( E2E::p( 'x' ) ) );
	$idea   = E2E::add( E2E::page( E2E::id(), 'Idea', $status( 'Idea' ) ), array( E2E::p( 'x' ) ) );
	E2E::set_option( 'status_names', array( 'publish' => 'Published, Done', 'private' => 'Team' ) );
	E2E::set_option( 'unpublished_pages', 'skip' );
	E2E::sync();
	E2E::same( 'own word, in any case', 'publish', E2E::post( $ready )->post_status );
	E2E::same( 'an unfinished page is not imported', null, E2E::post( $idea ) );
	E2E::mock( 'stats' );
	E2E::sync();
	E2E::check( 'and costs nothing', E2E::mock( 'stats' )['total'] <= 2 );

	E2E::add( E2E::page( $idea, 'Idea', $status( 'Team' ), $now() ), array( E2E::p( 'x' ) ) );
	E2E::add( E2E::page( $ready, 'Ready', $status( 'Idea' ), $now() ), array( E2E::p( 'x' ) ) );
	E2E::sync();
	E2E::same( 'it arrives when it is ready', 'private', E2E::post( $idea )->post_status );
	E2E::same( 'a post that needs more work becomes a draft', 'draft', E2E::post( $ready )->post_status );

	$old = E2E::add( E2E::page( E2E::id(), 'Old idea', $status( 'Idea' ) ), array( E2E::p( 'x' ) ) );
	E2E::sync();
	E2E::same( 'still left out', null, E2E::post( $old ) );
	E2E::set_option( 'unpublished_pages', 'draft' );
	E2E::sync();
	E2E::same( 'a changed setting reaches pages that were not edited', 'draft', E2E::post( $old )->post_status ?? '' );
	$before = E2E::post( $idea )->post_modified_gmt;
	E2E::mock( 'stats' );
	E2E::set_option( 'status_names', array( 'publish' => 'Team', 'private' => '' ) );
	E2E::sync();
	E2E::same( 'so does a changed word', 'publish', E2E::post( $idea )->post_status );
	E2E::check( 'without reading the other pages again', E2E::mock( 'stats' )['total'] <= 5 );
	E2E::same( 'and the date stays that of the edit', $before, E2E::post( $idea )->post_modified_gmt );
} );

E2E::scenario( 'a page without a status property is never left out', static function (): void {
	E2E::set_option( 'unpublished_pages', 'skip' );
	$page = E2E::page( E2E::id(), 'Plain' );
	unset( $page['properties']['Status'] );
	E2E::add( $page );
	E2E::sync();
	E2E::same( 'it follows the database', 'draft', E2E::post( $page['id'] )->post_status ?? '' );
} );

E2E::scenario( 'categories know how many posts they have', static function (): void {
	$category = static fn( string $name ): array => array( 'Category' => E2E::select( $name ) );
	$count    = static function ( string $name ): int {
		wp_cache_flush();
		$term = get_term_by( 'name', $name, 'category' );
		return $term ? $term->count : -1;
	};
	$first = E2E::add( E2E::page( E2E::id(), 'One', $category( 'Tea' ) ) );
	E2E::add( E2E::page( E2E::id(), 'Two', $category( 'Tea' ) ) );
	E2E::sync();
	E2E::same( 'after a sync', 2, $count( 'Tea' ) );
	E2E::add( E2E::page( $first, 'One', $category( 'Coffee' ), array( 'last_edited_time' => gmdate( 'c' ) ) ) );
	E2E::sync();
	E2E::same( 'after a change', array( 1, 1 ), array( $count( 'Tea' ), $count( 'Coffee' ) ) );
	E2E::add( E2E::page( $first, 'One', $category( 'Tea' ), array( 'last_edited_time' => gmdate( 'c' ) ) ) );
	Sync_Manager::sync_posts( array( E2E::post( $first )->ID ) );
	E2E::same( 'after a single update', array( 2, 0 ), array( $count( 'Tea' ), $count( 'Coffee' ) ) );
} );

E2E::scenario( 'the owner gets one message when syncing stops working', static function (): void {
	$watch = 'add_filter( "pre_wp_mail", function ( $sent, $mail ) { update_option( "foldship_e2e_mails", array_merge( get_option( "foldship_e2e_mails", array() ), array( $mail ) ) ); return true; }, 10, 2 );';
	$mails = static function (): array {
		wp_cache_flush();
		return get_option( 'foldship_e2e_mails', array() );
	};
	$break = static fn( int $times ): array => E2E::mock( 'fault', array( 'match' => '/databases/', 'status' => 401, 'times' => $times ) );
	E2E::add( E2E::page( E2E::id(), 'Fine' ) );
	E2E::sync_with( $watch );
	$break( 50 );
	E2E::sync_with( $watch );
	E2E::same( 'not at once', 0, count( $mails() ) );
	update_option( 'foldship_last_sync', wp_date( 'Y-m-d H:i:s', time() - 2 * DAY_IN_SECONDS ) );
	E2E::sync_with( $watch );
	E2E::sync_with( $watch );
	$sent = $mails();
	E2E::same( 'once after a day', array( 'admin@example.test' ), array_column( $sent, 'to' ) );
	E2E::check( 'with the reason and the way to the settings', false !== strpos( $sent[0]['message'] ?? '', 'page=foldship' ) && false !== strpos( $sent[0]['message'] ?? '', E2E::DB ), $sent );
	update_option( 'foldship_last_sync', wp_date( 'Y-m-d H:i:s', time() - 3 * DAY_IN_SECONDS ) );
	E2E::set_option( 'failure_mail', 0 );
	E2E::sync_with( $watch );
	E2E::same( 'unless it is turned off', 1, count( $mails() ) );
} );

E2E::scenario( 'slug and author follow Notion', static function (): void {
	$writer = username_exists( 'columnist' ) ? get_user_by( 'login', 'columnist' )->ID : wp_insert_user( array( 'user_login' => 'columnist', 'user_pass' => 'x', 'user_email' => 'writer@example.test', 'display_name' => '小王', 'role' => 'author' ) );
	$author = static fn( string $name, string $email = '' ): array => array( 'Author' => array( 'type' => 'people', 'people' => array( array_filter( array( 'object' => 'user', 'name' => $name, 'person' => array_filter( array( 'email' => $email ) ) ) ) ) ) );
	$now    = array( 'last_edited_time' => gmdate( 'c' ) );
	$email  = E2E::add( E2E::page( E2E::id(), 'By email', $author( 'Somebody', 'writer@example.test' ) + array( 'Slug' => e2e_text( 'my-own-address' ) ) ) );
	$name   = E2E::add( E2E::page( E2E::id(), 'By name', $author( '小王' ) ) );
	$other  = E2E::add( E2E::page( E2E::id(), 'By a stranger', $author( 'Nobody here' ) ) );
	E2E::sync();
	E2E::same( 'slug', 'my-own-address', E2E::post( $email )->post_name );
	E2E::same( 'author by email address', $writer, (int) E2E::post( $email )->post_author );
	E2E::same( 'author by name', $writer, (int) E2E::post( $name )->post_author );
	E2E::same( 'unknown people do not change the author', 1, (int) E2E::post( $other )->post_author );

	E2E::add( E2E::page( $email, 'By email', array( 'Slug' => e2e_text( 'Another Address' ) ), $now ) );
	E2E::sync();
	E2E::same( 'a new slug arrives', 'another-address', E2E::post( $email )->post_name );
	E2E::add( E2E::page( $email, 'By email', array( 'Slug' => e2e_text( '' ) ), $now ), array( E2E::p( 'x' ) ) );
	E2E::sync();
	E2E::same( 'an emptied slug keeps the address, so links stay valid', 'another-address', E2E::post( $email )->post_name );
} );

E2E::scenario( 'files, taxonomies and SEO data are stored where WordPress looks for them', static function (): void {
	E2E::mock( 'put', array( 'files' => array( 'photo.png' => array( 'type' => 'image/png', 'base64' => e2e_png( 120 ) ), 'terms.pdf' => array( 'type' => 'application/pdf', 'base64' => base64_encode( "%PDF-1.4\n%%EOF" ) ) ) ) );
	$file = static fn( string $name ): array => array( 'type' => 'files', 'files' => array( array( 'type' => 'file', 'name' => $name, 'file' => array( 'url' => E2E::mock_origin() . "/files/$name?X-Amz-Algorithm=AWS4" ) ) ) );
	register_taxonomy( 'topic', 'post' );
	$properties = array(
		'Photo'  => $file( 'photo.png' ),
		'Terms'  => $file( 'terms.pdf' ),
		'Topics' => E2E::multi( 'Tea', 'Coffee' ),
		'Price'  => array( 'type' => 'number', 'number' => 12.5 ),
	);
	$id = E2E::add( E2E::page( E2E::id(), 'Shop', $properties ) );
	$field = static fn( string $property, string $name, string $type ): array => array( 'notion_property' => $property, 'wp_field' => $name, 'field_type' => $type );
	E2E::set_option( 'custom_field_mappings', array( $field( 'Photo', 'photo', 'file' ), $field( 'Terms', 'terms', 'file' ), $field( 'Topics', 'topic', 'taxonomy' ), $field( 'Price', 'price', 'number' ) ) );
	E2E::sync_with( 'add_action( "init", static function () { register_taxonomy( "topic", "post" ); } );' );
	$post = E2E::post( $id )->ID;
	E2E::check( 'an image becomes an attachment', wp_attachment_is_image( (int) get_post_meta( $post, 'photo', true ) ), get_post_meta( $post, 'photo', true ) );
	E2E::same( 'so does a document', 'application/pdf', get_post_mime_type( (int) get_post_meta( $post, 'terms', true ) ) );
	E2E::same( 'number', '12.5', get_post_meta( $post, 'price', true ) );
	E2E::same( 'terms of a custom taxonomy', array( 'Coffee', 'Tea' ), wp_get_object_terms( $post, 'topic', array( 'fields' => 'names' ) ) );

	E2E::same( 'without an SEO plugin nothing is stored', array(), Field_Writer::seo_plugin() );
	define( 'SEOPRESS_VERSION', '1' );
	Field_Writer::write( $post, array( 'managed' => array(), 'seo' => array( 'title' => 'Buy "tea"', 'description' => 'Best \o/ tea', 'keyword' => 'tea' ) ) );
	E2E::same( 'SEO title', 'Buy "tea"', get_post_meta( $post, '_seopress_titles_title', true ) );
	E2E::same( 'SEO description', 'Best \o/ tea', get_post_meta( $post, '_seopress_titles_desc', true ) );
	Field_Writer::write( $post, array( 'managed' => array(), 'seo' => array( 'title' => '' ) ) );
	E2E::same( 'an emptied one is removed', false, metadata_exists( 'post', $post, '_seopress_titles_title' ) );
} );

E2E::scenario( 'fields of Advanced Custom Fields get the format they expect', static function (): void {
	// Stand-ins with the signatures of ACF. The plugin itself cannot be installed here.
	$GLOBALS['e2e_acf'] = array();
	if ( ! function_exists( 'update_field' ) ) {
		function acf_get_field_groups( array $filter = array() ): array {
			return array( array( 'key' => 'group_1' ) );
		}
		function acf_get_fields( array $group ): array {
			$field = static fn( string $name, string $type, int $multiple = 0 ): array => array( 'key' => "field_$name", 'name' => $name, 'type' => $type, 'multiple' => $multiple );
			return array( $field( 'day', 'date_picker' ), $field( 'start', 'date_time_picker' ), $field( 'colors', 'checkbox' ), $field( 'sizes', 'select', 1 ), $field( 'note', 'text' ) );
		}
		function update_field( string $key, $value, int $post_id ): bool {
			$GLOBALS['e2e_acf'][ $key ] = $value;
			return true;
		}
	}
	$post = wp_insert_post( array( 'post_title' => 'ACF', 'post_status' => 'publish' ) );
	Field_Writer::write(
		$post,
		array(
			'managed'       => array(),
			'custom_fields' => array( 'day' => '2026-01-05', 'start' => '2026-01-05T20:00:00.000Z', 'colors' => 'red,blue', 'sizes' => '', 'note' => 'text', 'plain' => 'outside of ACF' ),
		)
	);
	E2E::same(
		'values by field key, times in the timezone of the site',
		array( 'field_day' => '20260105', 'field_start' => '2026-01-06 04:00:00', 'field_colors' => array( 'red', 'blue' ), 'field_sizes' => array(), 'field_note' => 'text' ),
		$GLOBALS['e2e_acf']
	);
	E2E::same( 'other fields are ordinary custom fields', 'outside of ACF', get_post_meta( $post, 'plain', true ) );
} );

E2E::scenario( 'single posts can be updated and protected', static function (): void {
	$id     = E2E::add( E2E::page( E2E::id(), 'Single' ), array( E2E::p( 'v1' ) ) );
	$second = E2E::add( E2E::page( E2E::id(), 'Second' ), array( E2E::p( 'v1' ) ) );
	E2E::sync();
	$post = E2E::post( $id )->ID;
	// Same edit time: only a forced update picks this up.
	E2E::add( E2E::page( $id, 'Single' ), array( E2E::p( 'v2' ) ) );
	E2E::add( E2E::page( $second, 'Second' ), array( E2E::p( 'v2' ) ) );
	$stats = Sync_Manager::sync_posts( array( $post ) );
	E2E::same( 'one post updated', 1, $stats['updated'] ?? $stats );
	E2E::check( 'with the current text', false !== strpos( E2E::content( $id ), 'v2' ) );
	E2E::check( 'and only this one', false === strpos( E2E::content( $second ), 'v2' ) );
	E2E::check( 'posts from elsewhere are refused', is_wp_error( Sync_Manager::sync_posts( array( wp_insert_post( array( 'post_title' => 'Own' ) ) ) ) ) );

	update_post_meta( $post, '_notion_protect_from_deletion', 'yes' );
	foreach ( array( $id => 'Single', $second => 'Second' ) as $page => $title ) {
		E2E::add( E2E::page( $page, $title, array(), array( 'archived' => true, 'in_trash' => true, 'last_edited_time' => gmdate( 'c' ) ) ) );
	}
	E2E::sync();
	E2E::same( 'a protected post stays when its page is deleted', array( 'publish', 'trash' ), array( get_post_status( $post ), E2E::post( $second )->post_status ) );
} );

E2E::scenario( 'other plugins can take part', static function (): void {
	$id   = E2E::add( E2E::page( E2E::id(), 'Hooks' ), array( E2E::p( 'text' ) ) );
	$code = <<<'PHP'
add_filter( 'foldship_content', static fn( $content, $page, $blocks ) => $content . '<p>' . count( $blocks ) . ' block, added by a filter</p>', 10, 3 );
add_filter( 'foldship_metadata', static fn( $metadata, $page, $database ) => array( 'excerpt' => 'From ' . $database, 'managed' => array_merge( $metadata['managed'], array( 'excerpt' ) ) ) + $metadata, 10, 3 );
add_action( 'foldship_page_imported', static fn( $post_id, $page, $metadata, $is_new ) => add_post_meta( $post_id, 'seen', ( $is_new ? 'new ' : 'known ' ) . $metadata['title'] ), 10, 4 );
add_action( 'foldship_page_removed', static fn( $post_id, $page_id ) => add_post_meta( $post_id, 'seen', 'removed' ), 10, 2 );
add_action( 'foldship_sync_finished', static fn( $stats, $status, $trigger ) => update_option( 'foldship_e2e_finished', "$status $trigger {$stats['imported']}" ), 10, 3 );
PHP;
	E2E::sync_with( $code );
	$post = E2E::post( $id );
	E2E::check( 'content', false !== strpos( $post->post_content, '1 block, added by a filter' ), $post->post_content );
	E2E::same( 'metadata', 'From ' . E2E::DB, $post->post_excerpt );
	E2E::same( 'end of the sync', 'completed cron 1', get_option( 'foldship_e2e_finished' ) );
	E2E::sync_with( $code );
	E2E::same( 'filters do not cause new imports', array( 'new Hooks' ), get_post_meta( $post->ID, 'seen' ) );
	E2E::add( E2E::page( $id, 'Hooks', array(), array( 'archived' => true, 'in_trash' => true, 'last_edited_time' => gmdate( 'c' ) ) ) );
	E2E::sync_with( $code );
	E2E::same( 'every step is announced', array( 'new Hooks', 'removed' ), get_post_meta( $post->ID, 'seen' ) );
} );

E2E::scenario( 'the history and Site Health tell how it went', static function (): void {
	E2E::same( 'nothing yet', array(), Sync_Manager::history() );
	E2E::add( E2E::page( E2E::id(), 'One' ) );
	E2E::sync();
	E2E::sync();
	$history = Sync_Manager::history();
	E2E::same( 'scheduled syncs without changes are not listed', array( array( 'cron', 'completed', 1 ) ), array_map( static fn( array $entry ): array => array( $entry['trigger'], $entry['status'], $entry['stats']['imported'] ), $history ) );
	E2E::check( 'but count as the last sync', Sync_Manager::last_success() >= $history[0]['time'] );
	E2E::same( 'Site Health: fine', 'good', Site_Health::test()['status'] );
	E2E::same( 'the test is listed', true, isset( Site_Health::add_test( array() )['direct']['foldship'] ) );

	$broken = E2E::add( E2E::page( E2E::id(), 'Broken' ), array( E2E::p( 'x' ) ) );
	E2E::mock( 'fault', array( 'match' => $broken . '/children', 'status' => 400, 'times' => 20 ) );
	E2E::sync();
	$report = Site_Health::test();
	E2E::same( 'Site Health: a page failed', 'recommended', $report['status'] );
	E2E::same( 'the history says so, too', 1, Sync_Manager::history()[0]['stats']['failed'] );
	E2E::check( 'no key in the debug information', false === strpos( (string) json_encode( Site_Health::add_debug_information( array() ) ), 'kkkk' ) );
} );

E2E::scenario( 'WP-CLI', static function (): void {
	$wp = trim( (string) ( getenv( 'FOLDSHIP_WP_CLI' ) ?: shell_exec( 'command -v wp' ) ) );
	if ( '' === $wp ) {
		E2E::check( 'skipped: "wp" is not installed', true );
		return;
	}
	$run = static function ( string $command ) use ( $wp ): string {
		$output = (string) shell_exec( escapeshellarg( $wp ) . ' --allow-root --path=' . escapeshellarg( rtrim( ABSPATH, '/' ) ) . " notion $command 2>&1" );
		wp_cache_flush();
		return $output;
	};
	$id = E2E::add( E2E::page( E2E::id(), 'From the shell' ), array( E2E::p( 'v1' ) ) );
	$output = $run( 'status' );
	E2E::check( 'status shows access', (bool) preg_match( '/' . str_replace( '-', '-?', E2E::DB ) . '.*ok/', $output ), $output );
	$output = $run( 'sync --dry-run' );
	E2E::check( 'a dry run lists the page', (bool) preg_match( '/create.*From the shell/', $output ), $output );
	E2E::same( 'and changes nothing', 0, E2E::post_count() );
	$output = $run( 'sync' );
	E2E::check( 'sync', false !== strpos( $output, 'Success: 1 imported, 0 updated, 0 removed.' ), $output );
	E2E::add( E2E::page( $id, 'From the shell' ), array( E2E::p( 'v2' ) ) );
	$output = $run( 'update ' . E2E::post( $id )->ID );
	E2E::check( 'update', false !== strpos( $output, 'Success: 0 imported, 1 updated, 0 removed.' ) && false !== strpos( E2E::content( $id ), 'v2' ), $output );
	E2E::mock( 'fault', array( 'match' => 'databases/', 'status' => 401, 'times' => 20 ) );
	$output = $run( 'sync' );
	E2E::check( 'problems are reported', false !== strpos( $output, 'Error:' ), $output );
} );

E2E::scenario( 'custom fields have the chosen format', static function (): void {
	$fields = array( 'When' => 'date', 'Edited' => 'date', 'Done' => 'checkbox', 'Open' => 'checkbox', 'Tags' => 'multi_select', 'Text' => 'rich_text', 'Site' => 'text', 'Total' => 'number', 'People' => 'text', 'Docs' => 'text' );
	E2E::set_option( 'custom_field_mappings', array_map( static fn( string $name, string $type ): array => array( 'notion_property' => $name, 'wp_field' => strtolower( $name ), 'field_type' => $type ), array_keys( $fields ), $fields ) );
	$id = E2E::add(
		E2E::page(
			E2E::id(),
			'Fields',
			array(
				'When'   => array( 'type' => 'formula', 'formula' => array( 'type' => 'date', 'date' => array( 'start' => '2026-03-04' ) ) ),
				'Edited' => array( 'type' => 'last_edited_time', 'last_edited_time' => '2026-02-03T04:05:00.000Z' ),
				'Done'   => array( 'type' => 'formula', 'formula' => array( 'type' => 'boolean', 'boolean' => true ) ),
				'Open'   => array( 'type' => 'checkbox', 'checkbox' => false ),
				'Tags'   => E2E::multi( 'red', 'blue' ),
				'Text'   => array( 'type' => 'rich_text', 'rich_text' => E2E::rich( 'bold "text"', array( 'bold' => true ) ) ),
				'Site'   => array( 'type' => 'url', 'url' => 'https://example.com/?a=1&b=2' ),
				'Total'  => array( 'type' => 'rollup', 'rollup' => array( 'type' => 'number', 'number' => 2.5 ) ),
				'People' => array( 'type' => 'people', 'people' => array( array( 'name' => 'Ada' ), array( 'name' => 'Bob' ) ) ),
				'Docs'   => array( 'type' => 'files', 'files' => array( array( 'name' => 'a.pdf' ), array( 'name' => 'b.pdf' ) ) ),
			)
		),
		array( E2E::p( 'x' ) )
	);
	E2E::sync();
	$post  = E2E::post( $id )->ID;
	$value = static fn( string $field ) => get_post_meta( $post, $field, true );
	E2E::same( 'dates', array( '2026-03-04', '2026-02-03T04:05:00.000Z' ), array( $value( 'when' ), $value( 'edited' ) ) );
	E2E::same( 'checkboxes', array( '1', '0' ), array( $value( 'done' ), $value( 'open' ) ) );
	E2E::same( 'several options', 'red,blue', $value( 'tags' ) );
	E2E::check( 'text with its formatting', (bool) preg_match( '#^<strong>bold (?:"|&quot;)text(?:"|&quot;)</strong>$#', $value( 'text' ) ), $value( 'text' ) );
	E2E::same( 'addresses', 'https://example.com/?a=1&b=2', $value( 'site' ) );
	E2E::same( 'numbers of a rollup', '2.5', $value( 'total' ) );
	E2E::same( 'people and files', array( 'Ada, Bob', 'a.pdf, b.pdf' ), array( $value( 'people' ), $value( 'docs' ) ) );
} );

E2E::scenario( 'a featured image can stay on its own website', static function (): void {
	$id = E2E::add( E2E::page( E2E::id(), 'Cover', array(), array( 'cover' => array( 'type' => 'external', 'external' => array( 'url' => 'https://img.example/cover.png' ) ) ) ), array( E2E::p( 'x' ) ) );
	E2E::sync_with( "add_filter( 'foldship_use_external_featured_image', '__return_true' );" );
	$post = E2E::post( $id )->ID;
	E2E::same( 'nothing is downloaded', 0, count( get_posts( array( 'post_type' => 'attachment', 'post_status' => 'any' ) ) ) );
	E2E::check( 'themes find an image', has_post_thumbnail( $post ) );
	$html = get_the_post_thumbnail( $post, 'large', array( 'class' => 'x', 'sizes' => '100vw' ) );
	E2E::check( 'and show it', (bool) preg_match( '#^<img [^>]*src="https://img\.example/cover\.png"[^>]*alt="Cover"#', $html ) && false !== strpos( $html, 'sizes="100vw"' ), $html );
} );

E2E::scenario( 'a value that Notion cannot calculate leaves the post as it is', static function (): void {
	$id      = E2E::id();
	$status  = static fn( array $formula ): array => array(
		'Status' => array(
			'type'    => 'formula',
			'formula' => $formula,
		),
	);
	$unknown = $status( array( 'type' => 'unsupported', 'unsupported' => array() ) );
	E2E::add( E2E::page( $id, 'Known', $status( array( 'type' => 'string', 'string' => 'Published' ) ) ), array( E2E::p( 'v1' ) ) );
	E2E::sync();
	E2E::same( 'published', 'publish', E2E::post( $id )->post_status );

	$new = E2E::id();
	E2E::add( E2E::page( $id, 'Known', $unknown, array( 'last_edited_time' => gmdate( 'c' ) ) ), array( E2E::p( 'v2' ) ) );
	E2E::add( E2E::page( $new, 'New', $unknown ), array( E2E::p( 'v1' ) ) );
	E2E::sync();
	E2E::check( 'the edit arrives', false !== strpos( E2E::content( $id ), 'v2' ), E2E::content( $id ) );
	E2E::same( 'still published', 'publish', E2E::post( $id )->post_status );
	E2E::same( 'a new page waits as a draft', 'draft', E2E::post( $new )->post_status );
} );

E2E::scenario( 'checkboxes keep a post at the top and allow comments', static function (): void {
	$box   = static fn( bool $checked ): array => array( 'type' => 'checkbox', 'checkbox' => $checked );
	$now   = array( 'last_edited_time' => gmdate( 'c' ) );
	$state = static function ( string $id ): array {
		wp_cache_flush();
		return array( is_sticky( E2E::post( $id )->ID ), E2E::post( $id )->comment_status );
	};
	$id   = E2E::add( E2E::page( E2E::id(), 'News', array( 'Sticky' => $box( true ), 'Comments' => $box( false ) ) ) );
	$note = E2E::add( E2E::page( E2E::id(), 'Other', array( 'Comments' => e2e_text( 'Ask Ann about the picture' ) ) ) );
	E2E::sync();
	E2E::same( 'on top, without comments', array( true, 'closed' ), $state( $id ) );
	E2E::same( 'a text of that name changes nothing', array( false, 'open' ), $state( $note ) );
	stick_post( E2E::post( $note )->ID );
	E2E::add( E2E::page( $id, 'News', array( 'Sticky' => $box( false ), 'Comments' => $box( true ) ), $now ) );
	E2E::add( E2E::page( $note, 'Other', array(), $now ) );
	E2E::sync();
	E2E::same( 'and the other way round', array( false, 'open' ), $state( $id ) );
	E2E::same( 'what the database does not have is left to WordPress', array( true, 'open' ), $state( $note ) );
} );

E2E::scenario( 'categories can be inside others', static function (): void {
	$category = static fn( string ...$names ): array => array( 'Category' => E2E::multi( ...$names ), 'Tags' => E2E::multi( 'a > b' ) );
	$count    = static fn(): int => (int) wp_count_terms( array( 'taxonomy' => 'category', 'hide_empty' => false ) );
	$paths    = static function ( string $id ): array {
		clean_taxonomy_cache( 'category' );
		$paths = array_map( static fn( WP_Term $term ): string => ( $term->parent > 0 ? get_term( $term->parent )->name . '/' : '' ) . html_entity_decode( $term->name ), get_the_category( E2E::post( $id )->ID ) );
		sort( $paths );
		return $paths;
	};
	$before = $count();
	$id     = E2E::add( E2E::page( E2E::id(), 'Cheesecake', $category( 'Recipes > Cakes', 'Shops > Cakes', 'Drinks' ) ) );
	$other  = E2E::add( E2E::page( E2E::id(), 'Waffles', $category( 'Recipes > Cakes', 'C>D' ) ) );
	E2E::sync();
	E2E::same( 'the same name in two places', array( 'Drinks', 'Recipes/Cakes', 'Shops/Cakes' ), $paths( $id ) );
	E2E::same( 'existing ones are used', array( 'C>D', 'Recipes/Cakes' ), $paths( $other ) );
	E2E::same( 'none is made twice', $before + 6, $count() );
	E2E::same( 'tags have no levels', 'a > b', html_entity_decode( get_the_tags( E2E::post( $id )->ID )[0]->name ) );
} );

E2E::scenario( 'the type follows Notion where it names one', static function (): void {
	$edit = static function ( string $id, ?string $name ): string {
		E2E::add( E2E::page( $id, 'About', array( 'Type' => E2E::select( $name ) ), array( 'last_edited_time' => gmdate( 'c' ) ) ) );
		E2E::sync();
		return E2E::post( $id )->post_type;
	};
	$id = E2E::id();
	E2E::same( 'a post', 'post', $edit( $id, 'Post' ) );
	$post = E2E::post( $id )->ID;
	E2E::same( 'becomes a page', 'page', $edit( $id, 'Page' ) );
	E2E::same( 'other words leave it alone', array( 'page', 'page' ), array( $edit( $id, 'Tutorial' ), $edit( $id, null ) ) );
	E2E::same( 'it is still the same one', $post, E2E::post( $id )->ID );
} );

E2E::scenario( 'a chat channel hears about published posts and failures', static function (): void {
	$catch = 'add_filter( "pre_http_request", function ( $response, $request, $url ) {
		if ( false === strpos( $url, "chat.example.test" ) ) {
			return $response;
		}
		update_option( "foldship_e2e_sent", array_merge( get_option( "foldship_e2e_sent", array() ), array( json_decode( $request["body"], true ) ) ) );
		return array( "response" => array( "code" => 200, "message" => "" ), "body" => "", "headers" => array(), "cookies" => array() );
	}, 10, 3 );';
	$sent  = static function (): array {
		wp_cache_flush();
		return get_option( 'foldship_e2e_sent', array() );
	};
	$ready = static fn( bool $on ): array => array( 'Status' => array( 'type' => 'status', 'status' => array( 'name' => $on ? 'Published' : 'Draft' ) ) );
	$now   = array( 'last_edited_time' => gmdate( 'c' ) );
	E2E::add( E2E::page( E2E::id(), 'Before it was set up', $ready( true ) ) );
	E2E::sync_with( $catch );
	E2E::same( 'nothing without an address', array(), $sent() );

	E2E::set_option( 'notify_url', 'https://chat.example.test/hook' );
	$draft = E2E::add( E2E::page( E2E::id(), 'Later', $ready( false ) ) );
	$first = E2E::add( E2E::page( E2E::id(), 'Cats & dogs', $ready( true ) ) );
	$other = E2E::add( E2E::page( E2E::id(), 'Second', $ready( true ) ) );
	E2E::sync_with( $catch );
	$titles = array_column( $sent()[0]['posts'] ?? array(), 'title' );
	sort( $titles );
	E2E::same( 'one message for all posts of a sync, without drafts', array( 1, 'published', array( 'Cats & dogs', 'Second' ) ), array( count( $sent() ), $sent()[0]['event'] ?? '', $titles ) );
	E2E::check( 'with their addresses', false !== strpos( $sent()[0]['text'] ?? '', get_permalink( E2E::post( $first )->ID ) ), $sent() );
	E2E::add( E2E::page( $other, 'Second, edited', $ready( true ), $now ) );
	E2E::sync_with( $catch );
	E2E::same( 'an update is no news', 1, count( $sent() ) );
	E2E::add( E2E::page( $draft, 'Later', $ready( true ), $now ) );
	E2E::sync_with( $catch );
	E2E::same( 'a draft that gets ready is', array( 'Later' ), array_column( $sent()[1]['posts'] ?? array(), 'title' ) );

	$soon = E2E::add( E2E::page( E2E::id(), 'Scheduled', $ready( true ) + array( 'Date' => array( 'type' => 'date', 'date' => array( 'start' => gmdate( 'c', time() + HOUR_IN_SECONDS ) ) ) ) ) );
	E2E::sync_with( $catch );
	E2E::same( 'a scheduled post is not announced yet', array( 'future', 2 ), array( E2E::post( $soon )->post_status, count( $sent() ) ) );
	eval( $catch ); // phpcs:ignore Squiz.PHP.Eval -- The same for this process.
	wp_publish_post( E2E::post( $soon )->ID );
	do_action( 'publish_future_post', E2E::post( $soon )->ID );
	E2E::same( 'but when its time has come', array( 'Scheduled' ), array_column( $sent()[2]['posts'] ?? array(), 'title' ) );

	E2E::set_option( 'notify_published', 0 );
	E2E::add( E2E::page( E2E::id(), 'Quiet', $ready( true ) ) );
	E2E::sync_with( $catch );
	E2E::same( 'unless that is turned off', 3, count( $sent() ) );

	$fail  = array( 'aborted' => 0, 'failed' => 1, 'errors' => array( array( 'page' => 'Recipes', 'message' => 'No answer' ) ) );
	$works = array( 'aborted' => 0, 'failed' => 0, 'errors' => array() );
	foreach ( array( array( $fail, 'manual' ), array( $fail, 'cron' ), array( $fail, 'cron' ), array( $works, 'cron' ), array( $fail, 'cron' ) ) as list( $stats, $trigger ) ) {
		\Foldship\Handlers\Notifier::report( $stats, 'completed', $trigger );
	}
	E2E::same( 'a failure is reported once, and again after it was solved', array( 'published', 'published', 'published', 'failed', 'failed' ), array_column( $sent(), 'event' ) );
	E2E::check( 'with the reason', false !== strpos( $sent()[3]['text'] ?? '', 'Recipes: No answer' ), $sent()[3] ?? '' );
	remove_all_filters( 'pre_http_request' );
	$refuse = static fn(): array => array( 'response' => array( 'code' => 404, 'message' => '' ), 'body' => '', 'headers' => array(), 'cookies' => array() );
	add_filter( 'pre_http_request', $refuse );
	$error = \Foldship\Handlers\Notifier::test( 'https://chat.example.test/hook' );
	remove_filter( 'pre_http_request', $refuse );
	E2E::check( 'the test button tells what is wrong', false !== strpos( $error, '404' ), $error );
} );
