<?php
declare(strict_types=1);

use Foldship\Core\Settings;
use Foldship\Handlers\Webhook;
use Foldship\Services\API;
use Foldship\Services\Sync_Manager;

/** A page outside of any database, which has nothing but a title. */
$plain = static function ( string $id, string $title, array $parent, int $age = 7200, array $extra = array() ): array {
	return array_merge(
		E2E::page( $id, $title, array(), array( 'parent' => $parent, 'last_edited_time' => gmdate( 'c', time() - $age ) ) ),
		array( 'properties' => array( 'title' => array( 'id' => 'title', 'type' => 'title', 'title' => array( array( 'plain_text' => $title ) ) ) ) ),
		$extra
	);
};
$below = static fn( string $id ): array => array( 'type' => 'page_id', 'page_id' => $id );

E2E::scenario( 'a page with its subpages can be published without a database', static function () use ( $plain, $below ): void {
	$space = array( 'type' => 'workspace', 'workspace' => true );
	$root  = E2E::id();
	$guide = E2E::block( 'child_page', array( 'title' => 'Guide' ) );
	$step  = E2E::block( 'child_page', array( 'title' => 'Step' ) );
	$own   = E2E::block( 'child_page', array( 'title' => 'Own source' ) );
	E2E::set_option( 'databases', array( array( 'id' => str_replace( '-', '', $root ), 'post_type' => 'page', 'post_status' => 'publish' ), array( 'id' => str_replace( '-', '', $own['id'] ), 'post_type' => 'post', 'post_status' => 'draft' ) ) );
	E2E::add( $plain( $root, 'Handbook', $space ), array( E2E::p( 'welcome' ), $guide, $own ) );
	E2E::add( $plain( $guide['id'], 'Guide', $below( $root ) ), array( E2E::p( 'guide v1' ), $step ) );
	E2E::add( $plain( $step['id'], 'Step', $below( $guide['id'] ) ), array( E2E::p( 'step v1' ) ) );
	E2E::add( $plain( $own['id'], 'Own source', $below( $root ) ), array( E2E::p( 'own v1' ) ) );
	E2E::sync();
	$post = E2E::post( $root );
	E2E::same( 'the page is published as a page', array( 'Handbook', 'page', 'publish', 0 ), array( $post->post_title, $post->post_type, $post->post_status, $post->post_parent ) );
	E2E::same( 'its subpages are below it', array( $post->ID, E2E::post( $guide['id'] )->ID ), array( E2E::post( $guide['id'] )->post_parent, E2E::post( $step['id'] )->post_parent ) );
	E2E::same( 'a subpage in the settings follows its own entry', array( 'post', 'draft', 0 ), array( E2E::post( $own['id'] )->post_type, E2E::post( $own['id'] )->post_status, E2E::post( $own['id'] )->post_parent ) );
	E2E::same( 'no post is created twice', 4, E2E::post_count() );

	$GLOBALS['wpdb']->query( "UPDATE {$GLOBALS['wpdb']->posts} SET post_modified_gmt = '2020-02-02 02:02:02'" );
	E2E::mock( 'stats' );
	E2E::sync();
	E2E::check( 'an idle sync reads each page once', 4 >= E2E::mock( 'stats' )['total'] );
	E2E::same( 'and saves nothing', '2020-02-02 02:02:02', E2E::post( $root )->post_modified_gmt );

	E2E::add( $plain( $root, 'Handbook 2', $space, 60 ), array( E2E::p( 'welcome back' ), $guide, $own ) );
	E2E::add( $plain( $step['id'], 'Step', $below( $guide['id'] ), 60 ), array( E2E::p( 'step v2' ) ) );
	E2E::sync();
	E2E::check( 'an edit arrives', 'Handbook 2' === E2E::post( $root )->post_title && false !== strpos( E2E::content( $root ), 'welcome back' ) );
	E2E::check( 'also one far below', false !== strpos( E2E::content( $step['id'] ), 'step v2' ) );

	foreach ( array( 'webhook_enabled' => 1, 'webhook_token' => 'tok3n', 'webhook_signature_verification' => 0 ) as $key => $value ) {
		E2E::set_option( $key, $value );
	}
	$event = static function ( string $type, string $id, array $parent ): void {
		$request = new WP_REST_Request( 'POST', '/foldship/v1/webhook/tok3n' );
		$request->set_header( 'content-type', 'application/json' );
		$request->set_body( (string) json_encode( array( 'id' => wp_generate_uuid4(), 'type' => $type, 'entity' => array( 'type' => 'page', 'id' => $id ), 'data' => array( 'parent' => $parent ) ) ) );
		( new Webhook() )->handle_webhook( new_request( $request ) );
		do_action( 'foldship_process_webhook_events' );
		wp_cache_flush();
	};
	E2E::add( $plain( $root, 'Handbook 3', $space, 0 ), array( E2E::p( 'welcome' ), $guide, $own ) );
	$event( 'page.content_updated', $root, array( 'type' => 'space', 'id' => E2E::id() ) );
	E2E::same( 'a webhook updates the page', 'Handbook 3', E2E::post( $root )->post_title );
	$new = E2E::add( $plain( E2E::id(), 'New', $below( $guide['id'] ), 0 ), array( E2E::p( 'new' ) ) );
	$event( 'page.created', $new, array( 'type' => 'page', 'id' => $guide['id'] ) );
	E2E::same( 'and brings a new subpage', E2E::post( $guide['id'] )->ID, E2E::post( $new )->post_parent ?? 0 );

	E2E::mock( 'put', array( 'pages' => array( array( 'id' => $root, '__hidden' => true ) ) ) );
	Foldship\Services\Sync_Manager::start( 'manual', true, true );
	Foldship\Services\Sync_Manager::step( 60 );
	E2E::same( 'without access everything stays', 'publish', E2E::post( $root )->post_status );
	E2E::mock( 'put', array( 'pages' => array( array( 'id' => $root, '__hidden' => false, 'in_trash' => true ) ) ) );
	Foldship\Services\Sync_Manager::start( 'manual', true, true );
	Foldship\Services\Sync_Manager::step( 60 );
	E2E::same( 'deleted in Notion, it goes to the trash', 'trash', E2E::post( $root )->post_status );
} );

E2E::scenario( 'the settings offer what the key can read', static function () use ( $plain, $below ): void {
	$inline = 'c0000000-0000-4000-8000-0000000000c1';
	$root   = E2E::id();
	E2E::mock( 'put', array( 'databases' => array( E2E::database( $inline, array(), array( 'is_inline' => true, 'icon' => array( 'type' => 'emoji', 'emoji' => '📚' ), 'parent' => array( 'type' => 'page_id', 'page_id' => $root ) ) ) ) ) );
	E2E::add( $plain( $root, 'Handbook', array( 'type' => 'workspace', 'workspace' => true ) ) );
	E2E::add( $plain( E2E::id(), 'Subpage', $below( $root ) ) );
	E2E::add( $plain( E2E::id(), 'Below a page that is not shared', $below( 'f0000000-0000-4000-8000-0000000000f1' ) ) );
	E2E::add( $plain( E2E::id(), 'Deleted', array( 'type' => 'workspace', 'workspace' => true ), 7200, array( 'in_trash' => true ) ) );
	for ( $i = 0; $i < 120; $i++ ) {
		E2E::add( E2E::page( E2E::id(), "Row $i" ) );
	}
	$sources = ( new API( str_repeat( 'k', 40 ) ) )->find_sources();
	E2E::same( 'databases and the topmost pages, those inside of a page last', array( 'database DB', 'page Handbook', 'page Below a page that is not shared', 'database DB' ), array_map( static fn( array $source ): string => $source['type'] . ' ' . $source['title'], $sources ) );
	E2E::same( 'with their icons', '📚', $sources[3]['icon'] );
} );

E2E::scenario( 'existing posts can be taken over by their slug', static function (): void {
	$slug = static fn( string $value ): array => array( 'Slug' => array( 'type' => 'rich_text', 'rich_text' => E2E::rich( $value ) ) );
	$old  = wp_insert_post( array( 'post_title' => 'Written here', 'post_name' => 'about-us', 'post_content' => 'former text', 'post_status' => 'publish' ) );
	$page = wp_insert_post( array( 'post_title' => 'A page', 'post_name' => 'imprint', 'post_type' => 'page', 'post_status' => 'publish' ) );
	$id   = E2E::add( E2E::page( E2E::id(), 'From Notion', $slug( 'about-us' ) ), array( E2E::p( 'new text' ) ) );
	E2E::sync();
	E2E::same( 'normally both exist', array( 'former text', 'about-us-2' ), array( get_post( $old )->post_content, E2E::post( $id )->post_name ) );
	wp_delete_post( E2E::post( $id )->ID, true );

	E2E::set_option( 'adopt_posts', 1 );
	E2E::set_option( 'database_sync_state', array() );
	delete_option( 'foldship_sync_state' );
	$other = E2E::add( E2E::page( E2E::id(), 'Imprint', $slug( 'imprint' ) ), array( E2E::p( 'x' ) ) );
	$same  = E2E::add( E2E::page( E2E::id(), 'Same slug', $slug( 'about-us' ) ), array( E2E::p( 'x' ) ) );
	Foldship\Services\Sync_Manager::start( 'manual', false, false );
	Foldship\Services\Sync_Manager::step( 60 );
	$post = E2E::post( $id );
	E2E::same( 'the post is used', array( $old, 'about-us' ), array( $post->ID ?? 0, $post->post_name ?? '' ) );
	E2E::check( 'with the text from Notion', false !== strpos( $post->post_content, 'new text' ) );
	E2E::check( 'its former text is a revision', in_array( 'former text', wp_list_pluck( wp_get_post_revisions( $old ), 'post_content' ), true ) );
	E2E::check( 'a second page with this slug gets its own post', $old !== E2E::post( $same )->ID );
	E2E::check( 'a post of another type is left alone', $page !== E2E::post( $other )->ID );
} );

E2E::scenario( 'pages can wait for approval', static function (): void {
	E2E::set_option( 'status_names', array( 'publish' => 'Published', 'private' => 'Private' ) );
	$id = E2E::add( E2E::page( E2E::id(), 'Review me', array( 'Status' => E2E::select( 'Pending Review' ) ) ), array( E2E::p( 'x' ) ) );
	E2E::sync();
	E2E::same( 'also with settings of an earlier version', 'pending', E2E::post( $id )->post_status );
} );

E2E::scenario( 'the key can be in wp-config.php', static function (): void {
	$id = E2E::add( E2E::page( E2E::id(), 'Secret' ), array( E2E::p( 'x' ) ) );
	E2E::set_option( 'notion_api_key', '' );
	E2E::sync();
	E2E::same( 'nothing happens without a key', null, E2E::post( $id ) );
	E2E::sync_with( "define( 'FOLDSHIP_API_KEY', '" . str_repeat( 'c', 40 ) . "' );" );
	E2E::check( 'the constant is enough', null !== E2E::post( $id ) );
	E2E::same( 'and is not stored', '', get_option( Settings::OPTION )['notion_api_key'] );
} );

E2E::scenario( 'a button in Notion can publish a page', static function (): void {
	foreach ( array( 'webhook_enabled' => 1, 'webhook_token' => 'tok3n', 'webhook_signature_verification' => 1, 'webhook_verify_token' => 'key' ) as $key => $value ) {
		E2E::set_option( $key, $value );
	}
	$press = static function ( string $id, array $parent ): int {
		$request = new WP_REST_Request( 'POST', '/foldship/v1/webhook/tok3n' );
		$request->set_header( 'content-type', 'application/json' );
		$request->set_body( (string) json_encode( array( 'source' => array( 'type' => 'automation', 'event_id' => wp_generate_uuid4(), 'attempt' => 1 ), 'data' => array( 'object' => 'page', 'id' => $id, 'parent' => $parent, 'properties' => array( 'Title' => array( 'type' => 'title', 'title' => E2E::rich( 'Forged title' ) ) ) ) ) ) );
		$status = ( new Webhook() )->handle_webhook( new_request( $request ) )->get_status();
		do_action( 'foldship_process_webhook_events' );
		wp_cache_flush();
		return $status;
	};
	$id = E2E::add( E2E::page( E2E::id(), 'Pressed' ), array( E2E::p( 'x' ) ) );
	E2E::same( 'accepted without a signature', 200, $press( $id, array( 'type' => 'database_id', 'database_id' => E2E::DB ) ) );
	E2E::same( 'the page comes from Notion, not from the request', 'Pressed', E2E::post( $id )->post_title ?? '' );
	$strange = E2E::add( E2E::page( E2E::id(), 'Elsewhere', array(), array( 'parent' => array( 'type' => 'database_id', 'database_id' => 'd0000000-0000-4000-8000-0000000000dd' ) ) ), array( E2E::p( 'x' ) ) );
	$press( $strange, array( 'type' => 'database_id', 'database_id' => 'd0000000-0000-4000-8000-0000000000dd' ) );
	E2E::same( 'pages of other databases are ignored', null, E2E::post( $strange ) );
} );

E2E::scenario( 'only the pages with a chosen value are published', static function (): void {
	$filter = static fn( string $property, string $value = '' ) => E2E::set_option( 'databases', array( array( 'id' => E2E::DB, 'filter_property' => $property, 'filter_value' => $value ) ) );
	$site   = static fn( string ...$names ): array => array( 'Site' => E2E::multi( ...$names ), 'Share' => array( 'type' => 'checkbox', 'checkbox' => in_array( 'Blog', $names, true ) ) );
	$here   = E2E::add( E2E::page( E2E::id(), 'Here', $site( 'Blog', 'Shop' ) ), array( E2E::p( 'here' ) ) );
	$there  = E2E::add( E2E::page( E2E::id(), 'There', $site( 'Shop' ) ), array( E2E::p( 'there' ) ) );
	$status = static fn( string $id ): ?string => E2E::post( $id )->post_status ?? null;
	E2E::sync();
	E2E::same( 'without a choice, all pages are published', array( 'publish', 'publish' ), array( $status( $here ), $status( $there ) ) );

	$GLOBALS['wpdb']->query( "UPDATE {$GLOBALS['wpdb']->posts} SET post_modified_gmt = '2020-02-02 02:02:02'" );
	$filter( 'site', 'news， blog' );
	E2E::sync();
	E2E::same( 'the others become drafts', array( 'publish', 'draft' ), array( $status( $here ), $status( $there ) ) );
	E2E::same( 'the chosen ones are not touched', '2020-02-02 02:02:02', E2E::post( $here )->post_modified_gmt );

	$late = E2E::add( E2E::page( E2E::id(), 'Late', $site() ), array( E2E::p( 'late' ) ) );
	E2E::mock( 'stats' );
	E2E::sync();
	E2E::same( 'a new page without the value stays in Notion', null, $status( $late ) );
	E2E::add( E2E::page( $late, 'Late', $site( 'Blog' ), array( 'last_edited_time' => gmdate( 'c', time() - 60 ) ) ), array( E2E::p( 'late' ) ) );
	E2E::add( E2E::page( $there, 'There', $site( 'Blog' ), array( 'last_edited_time' => gmdate( 'c', time() - 60 ) ) ), array( E2E::p( 'there' ) ) );
	E2E::sync();
	E2E::same( 'until it gets it', array( 'publish', 'publish' ), array( $status( $late ), $status( $there ) ) );

	$filter( 'Gone', 'Blog' );
	E2E::sync();
	E2E::same( 'a property that is gone changes nothing', array( 'publish', 'publish', 'publish' ), array( $status( $here ), $status( $there ), $status( $late ) ) );
	$job = Sync_Manager::status();
	E2E::check( 'and is reported', 1 === $job['stats']['aborted'] && false !== strpos( $job['stats']['errors'][0]['message'], 'Gone' ), $job );

	$filter( 'Share' );
	E2E::add( E2E::page( $here, 'Here', $site( 'Shop' ), array( 'last_edited_time' => gmdate( 'c', time() - 30 ) ) ), array( E2E::p( 'here' ) ) );
	E2E::sync();
	E2E::same( 'a checkbox decides, too', array( 'draft', 'publish' ), array( $status( $here ), $status( $there ) ) );
} );

E2E::scenario( 'all conditions have to be met', static function (): void {
	$page = static fn( string $title, string $site, bool $archived ): string => E2E::add( E2E::page( E2E::id(), $title, array( 'Site' => E2E::select( $site ), 'Archived' => array( 'type' => 'checkbox', 'checkbox' => $archived ) ) ), array( E2E::p( 'text' ) ) );
	$page( 'Wanted', 'Blog', false );
	$page( 'Archived', 'Blog', true );
	$page( 'Elsewhere', 'Shop', false );
	$page( 'Secret', 'Internal', false );
	$published = static function ( array ...$filters ): array {
		E2E::set_option( 'databases', array( array( 'id' => E2E::DB, 'filters' => $filters ) ) );
		E2E::sync();
		return $GLOBALS['wpdb']->get_col( "SELECT post_title FROM {$GLOBALS['wpdb']->posts} WHERE post_status = 'publish' AND post_type = 'post' ORDER BY post_title" );
	};
	$no = array( 'property' => 'Archived', 'value' => '', 'not' => true );
	E2E::same( 'both', array( 'Wanted' ), $published( array( 'property' => 'Site', 'value' => 'Blog' ), $no ) );
	E2E::same( 'is not, with several values', array( 'Wanted' ), $published( array( 'property' => 'Site', 'value' => 'Shop, Internal', 'not' => true ), $no ) );
	E2E::same( 'a changed condition applies to unchanged pages', array( 'Elsewhere', 'Secret', 'Wanted' ), $published( $no ) );
} );

E2E::scenario( 'a database can have names of its own', static function (): void {
	$text = static fn( string $value ): array => array( 'type' => 'rich_text', 'rich_text' => E2E::rich( $value ) );
	$id   = E2E::add( E2E::page( E2E::id(), 'Guide', array( 'Path' => $text( 'own-path' ), 'Slug' => $text( 'common-path' ), 'Summary' => $text( 'Common excerpt' ) ) ), array( E2E::p( 'text' ) ) );
	E2E::sync();
	E2E::same( 'without one, the common name is used', 'common-path', E2E::post( $id )->post_name );
	E2E::set_option( 'databases', array( array( 'id' => E2E::DB, 'field_mapping' => array( 'slug' => 'Path' ) ) ) );
	E2E::sync();
	E2E::same( 'the own name comes first', 'own-path', E2E::post( $id )->post_name );
	E2E::same( 'the other fields keep the common names', 'Common excerpt', E2E::post( $id )->post_excerpt );
} );

E2E::scenario( 'a preview tells what a sync would do', static function (): void {
	$old = E2E::add( E2E::page( E2E::id(), 'Old', array( 'Slug' => array( 'type' => 'rich_text', 'rich_text' => E2E::rich( 'old' ) ) ) ), array( E2E::p( 'v1' ) ) );
	E2E::add( E2E::page( E2E::id(), 'Same' ), array( E2E::p( 'v1' ) ) );
	E2E::sync();
	E2E::add( E2E::page( $old, 'Old', array(), array( 'last_edited_time' => gmdate( 'c', time() - 600 ) ) ), array( E2E::p( 'v2' ) ) );
	E2E::add( E2E::page( E2E::id(), 'Idea', array( 'Status' => E2E::select( 'Idea' ) ) ), array( E2E::p( 'v1' ) ) );
	$list = static function (): array {
		$pages = array_map( static fn( array $page ): string => "{$page['title']} {$page['action']} {$page['status']}", Sync_Manager::preview( true, true )['pages'] );
		sort( $pages );
		return $pages;
	};
	E2E::same( 'new and changed pages are listed', array( 'Idea create draft', 'Old update publish' ), $list() );
	E2E::check( 'nothing is changed', 2 === E2E::post_count() && false !== strpos( E2E::content( $old ), 'v1' ) );
	wp_insert_post( array( 'post_title' => 'Mine', 'post_name' => 'mine', 'post_content' => 'text', 'post_status' => 'publish' ) );
	E2E::set_option( 'adopt_posts', 1 );
	E2E::add( E2E::page( E2E::id(), 'Mine', array( 'Slug' => array( 'type' => 'rich_text', 'rich_text' => E2E::rich( 'mine' ) ) ) ), array( E2E::p( 'v1' ) ) );
	E2E::check( 'a post that would be taken over is not new', in_array( 'Mine update publish', $list(), true ), $list() );
	E2E::sync();
	E2E::same( 'after the sync, nothing is left', array(), $list() );
} );

E2E::scenario( 'rows that set up a NotionNext site are not published', static function (): void {
	$id    = E2E::id();
	$typed = static fn( string $type, int $minutes ): array => E2E::page( $id, 'Row', array( 'type' => E2E::select( $type ) ), array( 'last_edited_time' => gmdate( 'c', time() - 60 * $minutes ) ) );
	$ids   = array();
	foreach ( array( 'Menu', 'SubMenu', 'Notice', 'Config' ) as $type ) {
		$ids[] = $other = E2E::id();
		E2E::add( E2E::page( $other, $type, array( 'type' => E2E::select( $type ) ) ), array( E2E::p( 'x' ) ) );
	}
	E2E::add( $typed( 'Post', 30 ), array( E2E::p( 'x' ) ) );
	E2E::sync();
	E2E::same( 'none of the four became a post', array(), array_filter( array_map( array( E2E::class, 'post' ), $ids ) ) );
	$post = E2E::post( $id );
	E2E::same( 'a post is published', 'publish', $post->post_status );

	// As after an update of the plugin: the row has not changed since, but its post was made from it.
	E2E::add( $typed( 'Menu', 20 ), array( E2E::p( 'x' ) ) );
	E2E::sync();
	E2E::same( 'the post of a row that became a menu is in the trash', 'trash', get_post_status( $post->ID ) );
	E2E::sync();
	E2E::same( 'and stays there', 'trash', get_post_status( $post->ID ) );

	E2E::add( $typed( 'Post', 10 ), array( E2E::p( 'x' ) ) );
	E2E::sync();
	E2E::same( 'it returns when it is a post again', array( $post->ID, 'publish' ), array( E2E::post( $id )->ID, E2E::post( $id )->post_status ) );

	$own = E2E::id();
	E2E::add( E2E::page( $own, 'Own', array( 'type' => E2E::select( 'Notice' ) ) ), array( E2E::p( 'x' ) ) );
	E2E::sync_with( "add_action( 'init', static function () { register_post_type( 'notice', array( 'public' => true ) ); } );" );
	E2E::same( 'a post type of the site with such a name wins', 'notice', E2E::post( $own )->post_type ?? '' );
} );
