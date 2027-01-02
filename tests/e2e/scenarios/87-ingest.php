<?php
declare(strict_types=1);

E2E::scenario( 'pages from another machine are stored like the plugin’s own', static function (): void {
	$send = static function ( string $method, string $route = '', array $body = array() ): array {
		$request = new WP_REST_Request( $method, '/foldship/v1/ingest' . $route );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( (string) wp_json_encode( $body ) );
		$answer = rest_do_request( $request );
		wp_cache_flush();
		return array( $answer->get_status(), (array) $answer->get_data() );
	};
	$hex    = static fn( string $id ): string => str_replace( '-', '', $id );
	$signed = static fn( string $name, string $signature ): string => E2E::mock_origin() . "/files/$name?X-Amz-Algorithm=AWS4&amp;X-Amz-Signature=$signature";
	$html   = static fn( string $signature ): string => '<p id="notion-block-' . E2E::DB . '">&amp;lt; <script>alert(1)</script></p>'
		. '<figure class="wp-block-image"><img src="' . $signed( 'mine.png', $signature ) . '" alt="A &quot;picture&quot;"></figure>'
		. '<figure class="wp-block-image"><img src="https://example.com/other.png" alt=""></figure>'
		. '<div class="notion-file"><a href="' . $signed( 'report.pdf', $signature ) . '" download><span class="notion-file-name">report.pdf</span></a></div>';
	E2E::mock(
		'put',
		array(
			'files' => array(
				'mine.png'   => array( 'type' => 'image/png', 'base64' => e2e_png( 90 ) ),
				'report.pdf' => array( 'type' => 'application/pdf', 'base64' => base64_encode( "%PDF-1.4\n%%EOF" ) ),
			),
		)
	);
	$elsewhere = array( 'parent' => array( 'type' => 'database_id', 'database_id' => 'd0000000-0000-4000-8000-0000000000ff' ) );
	$page      = E2E::page( E2E::id(), 'Sent', array( 'Status' => E2E::select( 'Published' ), 'Tags' => E2E::multi( 'Sent here', 'Sent there' ) ), $elsewhere );

	wp_set_current_user( 0 );
	E2E::same( 'not by visitors', array( 401, 401, 401 ), array( $send( 'GET' )[0], $send( 'POST', '', array( 'page' => $page, 'html' => 'x' ) )[0], $send( 'DELETE', '/' . $hex( $page['id'] ) )[0] ) );
	wp_set_current_user( wp_insert_user( array( 'user_login' => 'writer' . wp_rand(), 'user_pass' => 'x', 'role' => 'editor' ) ) );
	E2E::same( 'nor by editors', 403, $send( 'POST', '', array( 'page' => $page, 'html' => 'x' ) )[0] );
	wp_set_current_user( 1 );
	E2E::same( 'the sender finds the plugin', array( 200, array( 'version' => FOLDSHIP_VERSION ) ), $send( 'GET' ) );
	E2E::same( 'a page is needed', array( 400, 400, 400 ), array( $send( 'POST' )[0], $send( 'POST', '', array( 'page' => array( 'id' => 'x', 'properties' => array( 'a' => 1 ) ), 'html' => '' ) )[0], $send( 'POST', '', array( 'page' => 'x', 'html' => '' ) )[0] ) );

	list( $code, $answer ) = $send( 'POST', '', array( 'page' => $page, 'html' => $html( 'a' ) ) );
	$post                  = E2E::post( $page['id'] );
	$content               = $post->post_content ?? '';
	E2E::same( 'stored', array( 200, 'imported', $post->ID ?? 0, get_permalink( $post ) ), array( $code, $answer['result'] ?? $answer, $answer['id'] ?? null, $answer['url'] ?? null ) );
	E2E::same( 'with its fields', array( 'Sent', 'publish', array( 'Sent here', 'Sent there' ) ), array( $post->post_title ?? '', $post->post_status ?? '', wp_get_post_tags( $post->ID, array( 'fields' => 'names' ) ) ) );
	E2E::same( 'without scripts', array( false, true ), array( strpos( $content, '<script' ), false !== strpos( $content, '&amp;lt;' ) ) );
	E2E::same( 'its files are here', array( array( 'mine.png', 'report.pdf' ), 0 ), array( e2e_stored_files(), substr_count( $content, 'X-Amz' ) ) );
	E2E::same( 'pictures have sizes', array( 1, 1 ), array( preg_match_all( '/<figure class="wp-block-image size-large"><img [^>]*class="wp-image-\d+"/', $content ), substr_count( E2E::rendered( $page['id'] ), 'srcset=' ) ) );
	E2E::check( 'those of other websites stay there', (bool) preg_match( '~<figure class="wp-block-image"><img [^>]*src="https://example.com/other.png"~', $content ), $content );

	E2E::same( 'the same again changes nothing', 'skipped', $send( 'POST', '', array( 'page' => $page, 'html' => $html( 'b' ) ) )[1]['result'] ?? null );
	$child = array( 'properties' => array( 'title' => array( 'type' => 'title', 'title' => E2E::rich( 'Below' ) ) ) ) + E2E::page( E2E::id(), 'Below', array(), array( 'parent' => array( 'type' => 'page_id', 'page_id' => $page['id'] ) ) );
	$link  = '<p><a href="https://www.notion.so/' . $hex( $page['id'] ) . '" target="_blank" rel="noopener noreferrer">up</a></p>';
	$send( 'POST', '', array( 'page' => $child, 'html' => $link, 'parent' => $hex( $page['id'] ) ) );
	$below = E2E::post( $child['id'] );
	E2E::same( 'a subpage is as visible as its parent', array( 'page', 'publish' ), array( $below->post_type ?? '', $below->post_status ?? '' ) );
	E2E::check( 'its links lead to this site', false !== strpos( $below->post_content ?? '', '<a href="' . get_permalink( $post ) . '">up</a>' ), $below->post_content ?? '' );

	E2E::sync();
	E2E::same( 'the sync of the plugin leaves them alone', array( 'publish', 'publish' ), array( get_post_status( $post ), get_post_status( $below ) ) );
	$own = E2E::add( E2E::page( E2E::id(), 'Own' ), array( E2E::p( 'x' ) ) );
	E2E::sync();
	E2E::same( 'and the other way round', array( 409, 409 ), array( $send( 'POST', '', array( 'page' => E2E::page( $own, 'Own' ), 'html' => '' ) )[0], $send( 'DELETE', '/' . $hex( $own ) )[0] ) );

	E2E::same( 'deleted in Notion', array( 'deleted', 'trash' ), array( $send( 'DELETE', '/' . $hex( $page['id'] ) )[1]['result'] ?? null, E2E::post( $page['id'] )->post_status ?? '' ) );
	E2E::same( 'twice is fine', array( 200, 'skipped' ), array( $send( 'DELETE', '/' . $hex( $page['id'] ) )[0], $send( 'DELETE', '/' . $hex( $page['id'] ) )[1]['result'] ?? null ) );
	$again = $send( 'POST', '', array( 'page' => $page, 'html' => $html( 'c' ) ) )[1];
	E2E::same( 'restored in Notion', array( 'updated', $post->ID, 'publish' ), array( $again['result'] ?? null, $again['id'] ?? null, E2E::post( $page['id'] )->post_status ?? '' ) );

	$menu = array_replace_recursive( $page, array( 'properties' => array( 'Type' => E2E::select( 'Menu' ) ) ) );
	E2E::same( 'a menu of NotionNext is taken away', array( 'deleted', 'trash' ), array( $send( 'POST', '', array( 'page' => $menu, 'html' => 'x' ) )[1]['result'] ?? null, get_post_status( $post->ID ) ) );
	$new = $send( 'POST', '', array( 'page' => array( 'id' => E2E::id() ) + $menu, 'html' => 'x' ) )[1];
	E2E::same( 'and not made', array( 0, 'skipped' ), array( $new['id'] ?? null, $new['result'] ?? null ) );
	$send( 'POST', '', array( 'page' => $page, 'html' => $html( 'c' ) ) );

	$late = E2E::page( E2E::id(), 'Late', array(), $elsewhere );
	$lost = '<figure class="wp-block-image"><img src="' . $signed( 'late.png', 'a' ) . '" alt=""></figure>';
	E2E::same( 'a file that fails is sent again', 502, $send( 'POST', '', array( 'page' => $late, 'html' => $lost ) )[0] );
	E2E::mock( 'put', array( 'files' => array( 'late.png' => array( 'type' => 'image/png', 'base64' => e2e_png( 30 ) ) ) ) );
	E2E::same( 'until it is there', 'updated', $send( 'POST', '', array( 'page' => $late, 'html' => $lost ) )[1]['result'] ?? null );

	E2E::set_option( 'output_format', 'gutenberg' );
	$send( 'POST', '', array( 'page' => $page, 'html' => $html( 'd' ) ) );
	E2E::same( 'for the block editor', array( 'core/html' ), array_column( parse_blocks( E2E::content( $page['id'] ) ), 'blockName' ) );
	wp_set_current_user( 0 );
} );
