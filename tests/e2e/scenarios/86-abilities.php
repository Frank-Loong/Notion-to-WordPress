<?php
declare(strict_types=1);

use Foldship\Services\Sync_Manager;

E2E::scenario( 'assistants can publish through the abilities of WordPress', static function (): void {
	if ( ! function_exists( 'wp_get_ability' ) ) {
		return; // Since WordPress 6.9.
	}
	$ask = static function ( string $ability, ?array $input = null ): array {
		$is_read = in_array( $ability, array( 'get-status', 'preview-sync', 'check-page' ), true );
		$request = new WP_REST_Request( $is_read ? 'GET' : 'POST', "/wp-abilities/v1/abilities/foldship/$ability/run" );
		if ( null !== $input && $is_read ) {
			$request->set_query_params( array( 'input' => $input ) );
		} elseif ( null !== $input ) {
			$request->set_header( 'Content-Type', 'application/json' );
			$request->set_body( (string) wp_json_encode( array( 'input' => $input ) ) );
		}
		$answer = rest_do_request( $request );
		wp_cache_flush();
		return array( $answer->get_status(), $answer->get_data() );
	};
	$child = E2E::block( 'child_page', array( 'title' => 'Below' ) );
	$first = E2E::add( E2E::page( E2E::id(), 'First', array( 'Status' => E2E::select( 'Published' ) ) ), array( E2E::p( 'x' ), $child ) );
	E2E::add( array( 'properties' => array( 'title' => array( 'type' => 'title', 'title' => E2E::rich( 'Below' ) ) ) ) + E2E::page( $child['id'], 'Below', array(), array( 'parent' => array( 'type' => 'page_id', 'page_id' => $first ) ) ) );

	wp_set_current_user( 0 );
	E2E::same( 'not for visitors', array( 401, 401 ), array( $ask( 'sync' )[0], $ask( 'get-status' )[0] ) );
	wp_set_current_user( 1 );
	list( $code, $status ) = $ask( 'get-status' );
	E2E::same( 'the state', array( 200, true, 'idle', null ), array( $code, $status['connected'] ?? null, $status['status'] ?? null, $status['last_sync'] ?? null ) );
	E2E::same( 'the key stays secret', false, strpos( (string) wp_json_encode( $status ), 'kkkk' ) );
	list( $code, $preview ) = $ask( 'preview-sync' );
	E2E::same( 'what a sync would do', array( 200, 'First', 'create' ), array( $code, $preview['pages'][0]['title'] ?? null, $preview['pages'][0]['action'] ?? null ) );
	E2E::same( 'nothing happened yet', null, E2E::post( $first ) );

	list( $code, $one ) = $ask( 'publish-page', array( 'page' => 'https://www.notion.so/team/First-' . str_replace( '-', '', $first ) . '?pvs=4' ) );
	E2E::same( 'a single new page', array( 200, 'publish', get_permalink( E2E::post( $first )->ID ?? 0 ), array() ), array( $code, $one['status'] ?? null, $one['url'] ?? null, $one['errors'] ?? null ) );
	E2E::add( E2E::page( $first, 'First', array( 'Status' => E2E::select( 'Idea' ) ), array( 'last_edited_time' => gmdate( 'c' ) ) ), array( E2E::p( 'x' ), $child ) );
	E2E::same( 'again after an edit', 'draft', $ask( 'publish-page', array( 'page' => $first ) )[1]['status'] ?? null );
	list( , $below ) = $ask( 'publish-page', array( 'page' => $child['id'] ) );
	E2E::same( 'a subpage', E2E::post( $child['id'] )->ID ?? -1, $below['post_id'] ?? null );

	$foreign = E2E::page( E2E::id(), 'Foreign', array(), array( 'parent' => array( 'type' => 'database_id', 'database_id' => 'd0000000-0000-4000-8000-0000000000ff' ) ) );
	E2E::mock( 'put', array( 'pages' => array( $foreign ) ) );
	E2E::check( 'not from elsewhere in Notion', $ask( 'publish-page', array( 'page' => $foreign['id'] ) )[0] >= 400 && null === E2E::post( $foreign['id'] ) );
	E2E::same( 'nor without a link', 400, $ask( 'publish-page', array( 'page' => str_repeat( 'x', 40 ) ) )[0] );
	E2E::same( 'nor without anything', 400, $ask( 'publish-page', array() )[0] );

	$second = E2E::add( E2E::page( E2E::id(), 'Second' ), array( E2E::p( 'y' ) ) );
	list( $code, $status ) = $ask( 'sync' );
	E2E::same( 'everything', array( 200, 'completed', 1 ), array( $code, $status['status'] ?? null, $status['result']['imported'] ?? null ) );
	E2E::check( 'the page is there', null !== E2E::post( $second ) && null !== ( $status['last_sync'] ?? null ) );
	Sync_Manager::start( 'manual', true, true );
	E2E::set_option( 'databases', array() );
	E2E::check( 'a missing setup is explained', $ask( 'publish-page', array( 'page' => $first ) )[0] >= 400 && $ask( 'preview-sync' )[0] >= 400 );
} );

E2E::scenario( 'a published page can be checked', static function (): void {
	$good = E2E::add( E2E::page( E2E::id(), 'Good' ), array( E2E::p( 'It’s a “quoted” text -- with dashes...' ), E2E::p( 'The end.' ) ) );
	$link = static fn( string $text, string $url ): array => E2E::block( 'paragraph', array( 'rich_text' => array( array( 'type' => 'text', 'plain_text' => $text, 'annotations' => array(), 'href' => $url, 'text' => array( 'content' => $text, 'link' => array( 'url' => $url ) ) ) ) ) );
	E2E::mock( 'put', array( 'files' => array( 'there.png' => array( 'type' => 'image/png', 'base64' => e2e_png( 3 ) ) ) ) );
	$image = static fn( string $name ): array => E2E::block( 'image', array( 'type' => 'external', 'external' => array( 'url' => E2E::mock_origin() . "/files/$name" ) ) );
	$bad   = E2E::add( E2E::page( E2E::id(), 'Bad' ), array( E2E::p( 'x' ), $link( 'Elsewhere', 'https://www.notion.so/Secret-' . str_repeat( 'f', 32 ) ), $image( 'there.png' ), $image( 'gone.png' ), E2E::block( 'custom_block', array() ), E2E::p( 'y' ) ) );
	$draft = E2E::add( E2E::page( E2E::id(), 'Draft', array( 'Status' => E2E::select( 'Idea' ) ) ), array( E2E::p( 'x' ) ) );
	E2E::sync();
	$check = static fn( string $id ) => \Foldship\Services\Page_Check::run( E2E::post( $id )->ID );
	E2E::same( 'without problems', array( true, array() ), array( $check( $good )['ok'], array_column( $check( $good )['problems'], 'problem' ) ) );
	$problems = array_column( $check( $bad )['problems'], null, 'problem' );
	E2E::same( 'each problem is named', array( 'unsupported', 'notion_links', 'broken_files', 'missing_descriptions' ), array_keys( $problems ) );
	E2E::same( 'with the file', array( E2E::mock_origin() . '/files/gone.png' ), $problems['broken_files']['items'] ?? null );
	E2E::same( 'a draft is not public', array( 'not_public' ), array_column( $check( $draft )['problems'], 'problem' ) );
	wp_update_post( array( 'ID' => E2E::post( $good )->ID, 'post_password' => 'x' ) );
	E2E::same( 'nor is a protected post', array( 'password' ), array_column( $check( $good )['problems'], 'problem' ) );
	$own = wp_insert_post( array( 'post_title' => 'Own', 'post_status' => 'publish' ) );
	E2E::check( 'posts of other origin are refused', is_wp_error( \Foldship\Services\Page_Check::run( $own ) ) );
	if ( function_exists( 'wp_get_ability' ) ) {
		wp_set_current_user( 1 );
		$request = new WP_REST_Request( 'GET', '/wp-abilities/v1/abilities/foldship/check-page/run' );
		$request->set_query_params( array( 'input' => array( 'post_id' => (string) E2E::post( $bad )->ID ) ) );
		$answer = rest_do_request( $request );
		E2E::same( 'assistants can ask for it', array( 200, false, 4 ), array( $answer->get_status(), $answer->get_data()['ok'] ?? null, count( $answer->get_data()['problems'] ?? array() ) ) );
	}
} );
