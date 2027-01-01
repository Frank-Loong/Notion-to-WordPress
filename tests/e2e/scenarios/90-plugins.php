<?php
declare(strict_types=1);

use Foldship\Handlers\Post_Languages;

if ( ! class_exists( 'ACF' ) || ! defined( 'RWMB_VER' ) || ! defined( 'PODS_VERSION' ) || ! defined( 'POLYLANG_VERSION' ) || ! defined( 'AIOSEO_VERSION' ) || ! function_exists( 'WC' ) ) {
	return; // "tests/e2e/run.sh --plugins" installs them.
}

E2E::scenario( 'with the real Advanced Custom Fields: shows what is in Notion', static function (): void {
	$fields = array(
		'note'   => array( 'type' => 'text' ),
		'text'   => array( 'type' => 'textarea' ),
		'price'  => array( 'type' => 'number' ),
		'done'   => array( 'type' => 'true_false' ),
		'day'    => array( 'type' => 'date_picker', 'return_format' => 'd/m/Y' ),
		'start'  => array( 'type' => 'date_time_picker', 'return_format' => 'Y-m-d H:i' ),
		'size'   => array( 'type' => 'select', 'choices' => array( 'S' => 'S', 'L' => 'L' ), 'return_format' => 'value' ),
		'colors' => array( 'type' => 'checkbox', 'choices' => array( 'red' => 'Red', 'blue' => 'Blue' ), 'return_format' => 'value' ),
		'styles' => array( 'type' => 'select', 'multiple' => 1, 'choices' => array( 'old' => 'Old', 'new' => 'New' ), 'return_format' => 'value' ),
		'link'   => array( 'type' => 'url' ),
		'photo'  => array( 'type' => 'image', 'return_format' => 'array' ),
		'terms'  => array( 'type' => 'file', 'return_format' => 'id' ),
	);
	acf_import_field_group(
		array(
			'key'      => 'group_shop',
			'title'    => 'Shop',
			'fields'   => array_map( static fn( string $name, array $field ): array => $field + array( 'key' => "field_$name", 'name' => $name, 'label' => $name ), array_keys( $fields ), $fields ),
			'location' => array( array( array( 'param' => 'post_type', 'operator' => '==', 'value' => 'post' ) ) ),
		)
	);
	$types = array( 'price' => 'number', 'done' => 'checkbox', 'day' => 'date', 'start' => 'date', 'colors' => 'multi_select', 'styles' => 'multi_select', 'photo' => 'file', 'terms' => 'file' );
	E2E::set_option( 'custom_field_mappings', array_map( static fn( string $name ): array => array( 'notion_property' => $name, 'wp_field' => $name, 'field_type' => $types[ $name ] ?? 'text' ), array_keys( $fields ) ) );
	E2E::mock( 'put', array( 'files' => array( 'photo.png' => array( 'type' => 'image/png', 'base64' => e2e_png( 40 ) ), 'terms.pdf' => array( 'type' => 'application/pdf', 'base64' => base64_encode( "%PDF-1.4\n%%EOF" ) ) ) ) );
	$file = static fn( string $name ): array => array( 'type' => 'files', 'files' => array( array( 'type' => 'file', 'name' => $name, 'file' => array( 'url' => E2E::mock_origin() . "/files/$name?X-Amz-Algorithm=AWS4" ) ) ) );
	$date = static fn( ?string $start ): array => array( 'type' => 'date', 'date' => $start ? array( 'start' => $start ) : null );
	$full = array(
		'note'   => e2e_text( 'A "quote" and C:\new' ),
		'text'   => e2e_text( "First\nSecond" ),
		'price'  => array( 'type' => 'number', 'number' => 12.5 ),
		'done'   => array( 'type' => 'checkbox', 'checkbox' => true ),
		'day'    => $date( '2026-01-05' ),
		'start'  => $date( '2026-01-05T20:00:00.000Z' ),
		'size'   => E2E::select( 'L' ),
		'colors' => E2E::multi( 'red', 'blue' ),
		'styles' => E2E::multi( 'new' ),
		'link'   => array( 'type' => 'url', 'url' => 'https://example.com/?a=1&b=2' ),
		'photo'  => $file( 'photo.png' ),
		'terms'  => $file( 'terms.pdf' ),
	);
	$id = E2E::add( E2E::page( E2E::id(), 'Shop', $full ) );
	E2E::sync();
	$post  = E2E::post( $id )->ID;
	$photo = get_field( 'photo', $post );
	E2E::same(
		'every type',
		array( 'A "quote" and C:\new', "First\nSecond", '12.5', true, '05/01/2026', '2026-01-06 04:00', 'L', array( 'red', 'blue' ), array( 'new' ), 'https://example.com/?a=1&b=2' ),
		array_map( static fn( string $name ) => 'text' === $name ? get_field( $name, $post, false ) : ( 'price' === $name ? (string) get_field( $name, $post ) : get_field( $name, $post ) ), array_slice( array_keys( $fields ), 0, 10 ) )
	);
	E2E::same( 'an image with its sizes', array( 'image/png', 600 ), array( $photo['mime_type'] ?? null, $photo['width'] ?? null ) );
	E2E::same( 'a document', 'application/pdf', get_post_mime_type( (int) get_field( 'terms', $post ) ) );
	E2E::same( 'the editor finds the fields', 'field_day', get_post_meta( $post, '_day', true ) );

	$empty = array(
		'note'   => e2e_text( '' ),
		'text'   => e2e_text( '' ),
		'price'  => array( 'type' => 'number', 'number' => null ),
		'done'   => array( 'type' => 'checkbox', 'checkbox' => false ),
		'day'    => $date( null ),
		'start'  => $date( null ),
		'size'   => E2E::select( null ),
		'colors' => E2E::multi(),
		'styles' => E2E::multi(),
		'link'   => array( 'type' => 'url', 'url' => null ),
		'photo'  => array( 'type' => 'files', 'files' => array() ),
		'terms'  => array( 'type' => 'files', 'files' => array() ),
	);
	E2E::add( E2E::page( $id, 'Shop', $empty, array( 'last_edited_time' => gmdate( 'c' ) ) ) );
	E2E::sync();
	wp_cache_flush();
	acf_get_store( 'values' )->reset();
	E2E::same( 'what is cleared in Notion is empty', array(), array_filter( get_fields( $post ) ) );
} );

E2E::scenario( 'with the real Polylang: posts get their language and their translations', static function (): void {
	E2E::same( 'languages are found by code, locale and name', array( 'fr', 'fr', 'fr', 'fr', 'fr', 'zh', 'zh', '' ), array_map( array( Post_Languages::class, 'find' ), array( 'fr', 'fr-FR', 'French', 'français', '法语', '中文', 'Chinese', 'PHP' ) ) );

	$row = static function ( string $id, string $title, ?string $language, array $translations = array(), int $age = 7200 ): array {
		$relation = array( 'type' => 'relation', 'relation' => array_map( static fn( string $other ): array => array( 'id' => $other ), $translations ) );
		return E2E::page( $id, $title, array( 'Language' => E2E::select( $language ), 'Translations' => $relation, 'Category' => E2E::select( 'News' ), 'Tags' => E2E::multi( 'Notion' ) ), array( 'last_edited_time' => gmdate( 'c', time() - $age ) ) );
	};
	$english = E2E::id();
	$french  = E2E::id();
	$chinese = E2E::id();
	$plain   = E2E::id();
	$child   = E2E::block( 'child_page', array( 'title' => 'Sous-page' ) );
	// The relation of the first one names a page that does not exist here yet.
	E2E::add( $row( $french, 'Bonjour', 'French', array( $english ), 7300 ), array( $child ) );
	E2E::add( array( 'properties' => array( 'title' => array( 'type' => 'title', 'title' => E2E::rich( 'Sous-page' ) ) ) ) + E2E::page( $child['id'], 'Sous-page', array(), array( 'parent' => array( 'type' => 'page_id', 'page_id' => $french ) ) ), array( E2E::p( 'x' ) ) );
	E2E::add( $row( $english, 'Hello', 'English' ) );
	E2E::add( $row( $chinese, '你好', '中文', array( $english ) ) );
	E2E::add( $row( $plain, 'Anything', null ) );
	E2E::sync();
	$post     = static fn( string $id ): int => E2E::post( $id )->ID;
	$language = static fn( string $id ): string => (string) pll_get_post_language( $post( $id ) );
	$others   = static function ( string $id ) use ( $post ): array {
		$found = pll_get_post_translations( $post( $id ) );
		ksort( $found );
		return $found;
	};
	E2E::same( 'the language comes from Notion', array( 'en', 'fr', 'zh' ), array_map( $language, array( $english, $french, $chinese ) ) );
	E2E::same( 'a subpage has that of its parent', 'fr', $language( $child['id'] ) );
	E2E::same( 'without one, Polylang decides', 'en', $language( $plain ) );
	$all = array( 'en' => $post( $english ), 'fr' => $post( $french ), 'zh' => $post( $chinese ) );
	E2E::same( 'all three are translations of each other', array( $all, $all, $all ), array( $others( $english ), $others( $french ), $others( $chinese ) ) );
	E2E::same( 'categories and tags exist in every language', array( array( 'News', 'Notion' ), array( 'News', 'Notion' ) ), array_map( static fn( string $id ): array => array( get_the_category( $post( $id ) )[0]->name ?? '', get_the_tags( $post( $id ) )[0]->name ?? '' ), array( $french, $chinese ) ) );
	E2E::same( 'and only where a post needs them', array( 'News fr', 'News en', 'News zh' ), array_map( static fn( string $id ): string => get_term( (int) $id )->name . ' ' . pll_get_term_language( (int) $id ), $GLOBALS['wpdb']->get_col( "SELECT term_id FROM {$GLOBALS['wpdb']->terms} WHERE name = 'News' ORDER BY slug" ) ) );
	$news = static function ( string $id ) use ( $post ): array {
		$found = pll_get_term_translations( get_the_category( $post( $id ) )[0]->term_id );
		ksort( $found );
		return $found;
	};
	E2E::same( 'connected with each other', array( array( 'en', 'fr', 'zh' ), $news( $french ), $news( $french ) ), array( array_keys( $news( $french ) ), $news( $english ), $news( $chinese ) ) );
	$terms = static fn(): int => (int) wp_count_terms( array( 'taxonomy' => array( 'category', 'post_tag' ), 'hide_empty' => false, 'lang' => '' ) );
	$count = $terms();

	E2E::mock( 'stats' );
	E2E::sync();
	E2E::check( 'nothing is read again', 4 >= E2E::mock( 'stats' )['total'] );

	E2E::add( $row( $chinese, '你好', '中文', array(), 300 ) );
	E2E::add( $row( $plain, 'Anything', 'fr', array(), 300 ) );
	E2E::sync();
	E2E::same( 'an emptied relation separates the translation', array( array( 'zh' => $post( $chinese ) ), array( 'en' => $post( $english ), 'fr' => $post( $french ) ) ), array( $others( $chinese ), $others( $english ) ) );
	E2E::same( 'a language can change', 'fr', $language( $plain ) );
	E2E::same( 'without more categories or tags', $count, $terms() );
	E2E::add( $row( $chinese, '你好', '中文', array( $english ), 250 ) );
	E2E::sync();
	E2E::same( 'a translation that comes later joins the others', array( $all, $all, $all ), array( $others( $english ), $others( $french ), $others( $chinese ) ) );

	foreach ( array( $english => 'English', $chinese => '中文' ) as $id => $name ) {
		E2E::add( array_replace_recursive( $row( $id, $name, $name, array(), 200 ), array( 'properties' => array( 'Category' => E2E::select( 'News > Site' ) ) ) ) );
	}
	E2E::sync();
	$path = static function ( string $id ) use ( $post ): string {
		$term = get_the_category( $post( $id ) )[0];
		return get_term( $term->parent )->name . '/' . $term->name . ' ' . pll_get_term_language( $term->parent ) . '/' . pll_get_term_language( $term->term_id );
	};
	E2E::same( 'a category inside another has the parent of its language', array( 'News/Site en/en', 'News/Site zh/zh' ), array( $path( $english ), $path( $chinese ) ) );
	E2E::same( 'and is connected, too', get_the_category( $post( $chinese ) )[0]->term_id, pll_get_term( get_the_category( $post( $english ) )[0]->term_id, 'zh' ) );
} );

E2E::scenario( 'with the real All in One SEO: title, description and keyword arrive', static function (): void {
	$seo  = static fn( string $title, string $description, string $keyword ): array => array( 'SEO Title' => e2e_text( $title ), 'SEO Description' => e2e_text( $description ), 'Focus Keyword' => e2e_text( $keyword ) );
	$data = static fn( string $id ) => \AIOSEO\Plugin\Common\Models\Post::getPost( E2E::post( $id )->ID );
	$id   = E2E::add( E2E::page( E2E::id(), 'Boats', $seo( 'Fold a "boat"', 'Five steps & no glue', 'paper boat' ) ) );
	E2E::sync();
	$head = html_entity_decode( (string) strstr( wp_remote_retrieve_body( wp_remote_get( (string) get_permalink( E2E::post( $id )->ID ) ) ), '</head>', true ), ENT_QUOTES );
	E2E::check( 'visitors get them', false !== strpos( $head, '<title>Fold a "boat"</title>' ) && false !== strpos( $head, '"Five steps & no glue"' ), $head );
	E2E::same( 'the editor shows the keyword', 'paper boat', $data( $id )->keyphrases->focus->keyphrase );
	$row                 = $data( $id );
	$row->robots_noindex = true;
	$row->save();
	E2E::add( E2E::page( $id, 'Boats', $seo( '', 'Six steps', '' ), array( 'last_edited_time' => gmdate( 'c' ) ) ) );
	E2E::sync();
	E2E::same( 'changes and emptied fields arrive, and its other data stays', array( '', 'Six steps', '', true ), array( (string) $data( $id )->title, $data( $id )->description, $data( $id )->keyphrases->focus->keyphrase, (bool) $data( $id )->robots_noindex ) );
} );

/** Notion properties for every kind of field, filled or empty. */
function e2e_field_values( bool $filled ): array {
	$file = static fn( string $name ): array => array( 'type' => 'files', 'files' => $filled ? array( array( 'type' => 'file', 'name' => $name, 'file' => array( 'url' => E2E::mock_origin() . "/files/$name?X-Amz-Algorithm=AWS4" ) ) ) : array() );
	$date = static fn( string $start ): array => array( 'type' => 'date', 'date' => $filled ? array( 'start' => $start ) : null );
	return array(
		'note'   => e2e_text( $filled ? 'A "quote" and C:\new' : '' ),
		'price'  => array( 'type' => 'number', 'number' => $filled ? 12.5 : null ),
		'done'   => array( 'type' => 'checkbox', 'checkbox' => $filled ),
		'day'    => $date( '2026-01-05' ),
		'start'  => $date( '2026-01-05T20:00:00.000Z' ),
		'stamp'  => $date( '2026-01-05T20:00:00.000Z' ),
		'size'   => E2E::select( $filled ? 'L' : null ),
		'colors' => $filled ? E2E::multi( 'red', 'blue' ) : E2E::multi(),
		'photo'  => $file( 'photo.png' ),
		'terms'  => $file( 'terms.pdf' ),
	);
}
function e2e_map_fields( array $names, string $prefix ): void {
	$types = array( 'price' => 'number', 'done' => 'checkbox', 'day' => 'date', 'start' => 'date', 'stamp' => 'date', 'colors' => 'multi_select', 'photo' => 'file', 'terms' => 'file' );
	E2E::set_option( 'custom_field_mappings', array_map( static fn( string $name ): array => array( 'notion_property' => $name, 'wp_field' => $prefix . $name, 'field_type' => $types[ $name ] ?? 'text' ), $names ) );
	E2E::mock( 'put', array( 'files' => array( 'photo.png' => array( 'type' => 'image/png', 'base64' => e2e_png( 40 ) ), 'terms.pdf' => array( 'type' => 'application/pdf', 'base64' => base64_encode( "%PDF-1.4\n%%EOF" ) ) ) ) );
}

E2E::scenario( 'with the real Meta Box: shows what is in Notion', static function (): void {
	$fields = array(
		'note'   => array( 'type' => 'text' ),
		'price'  => array( 'type' => 'number', 'step' => 'any' ),
		'done'   => array( 'type' => 'switch' ),
		'day'    => array( 'type' => 'date', 'js_options' => array( 'dateFormat' => 'dd/mm/yy' ) ),
		'start'  => array( 'type' => 'datetime' ),
		'stamp'  => array( 'type' => 'datetime', 'timestamp' => true ),
		'size'   => array( 'type' => 'select', 'options' => array( 'S' => 'Small', 'L' => 'Large' ) ),
		'colors' => array( 'type' => 'checkbox_list', 'options' => array( 'red' => 'Red', 'blue' => 'Blue' ) ),
		'photo'  => array( 'type' => 'single_image' ),
		'terms'  => array( 'type' => 'file_input' ),
	);
	$box  = array( 'id' => 'shop', 'title' => 'Shop', 'post_types' => 'post', 'fields' => array_map( static fn( string $name, array $field ): array => $field + array( 'id' => "mb_$name", 'name' => $name ), array_keys( $fields ), $fields ) );
	$code = 'add_filter( "rwmb_meta_boxes", static fn( $boxes ) => array_merge( $boxes, array( ' . var_export( $box, true ) . ' ) ) );';
	e2e_map_fields( array_keys( $fields ), 'mb_' );
	$id = E2E::add( E2E::page( E2E::id(), 'Shop', e2e_field_values( true ) ) );
	E2E::sync_with( $code );
	$post = E2E::post( $id )->ID;
	$raw  = static fn( string $name ) => get_post_meta( $post, "mb_$name", true );
	E2E::same( 'every type', array( 'A "quote" and C:\new', '12.5', '1', '05/01/2026', '2026-01-06 04:00', (string) gmmktime( 4, 0, 0, 1, 6, 2026 ), 'L' ), array_map( 'strval', array_map( $raw, array_slice( array_keys( $fields ), 0, 7 ) ) ) );
	E2E::same( 'several options in rows of their own', array( 'red', 'blue' ), get_post_meta( $post, 'mb_colors' ) );
	E2E::same( 'an image from the media library', 'image/png', get_post_mime_type( (int) $raw( 'photo' ) ) );
	E2E::check( 'the address of a document', 1 === preg_match( '#^http.*/terms.*\.pdf$#', (string) $raw( 'terms' ) ), $raw( 'terms' ) );

	E2E::add( E2E::page( $id, 'Shop', e2e_field_values( false ), array( 'last_edited_time' => gmdate( 'c' ) ) ) );
	E2E::sync_with( $code );
	E2E::same( 'what is cleared in Notion is empty', array(), array_filter( array_map( $raw, array_keys( $fields ) ) ) );
} );

E2E::scenario( 'with the real Pods: shows what is in Notion', static function (): void {
	$fields = array(
		'note'   => array( 'type' => 'text' ),
		'price'  => array( 'type' => 'number', 'number_decimals' => 2 ),
		'done'   => array( 'type' => 'boolean' ),
		'day'    => array( 'type' => 'date' ),
		'start'  => array( 'type' => 'datetime' ),
		'size'   => array( 'type' => 'pick', 'pick_object' => 'custom-simple', 'pick_custom' => "S|Small\nL|Large" ),
		'colors' => array( 'type' => 'pick', 'pick_object' => 'custom-simple', 'pick_custom' => "red|Red\nblue|Blue", 'pick_format_type' => 'multi', 'pick_format_multi' => 'checkbox' ),
		'photo'  => array( 'type' => 'file' ),
		'terms'  => array( 'type' => 'file', 'file_type' => 'any' ),
	);
	$api = pods_api();
	$api->add_pod( array( 'create_extend' => 'extend', 'extend_pod_type' => 'post_type', 'extend_post_type' => 'post' ) );
	foreach ( $fields as $name => $field ) {
		$api->save_field( $field + array( 'pod' => 'post', 'name' => "pod_$name", 'label' => $name ) );
	}
	$api->cache_flush_pods();
	e2e_map_fields( array_merge( array_keys( $fields ), array( 'stamp' ) ), 'pod_' );
	$id = E2E::add( E2E::page( E2E::id(), 'Shop', e2e_field_values( true ) ) );
	E2E::sync();
	$post = E2E::post( $id )->ID;
	$get  = static fn( string $name ) => pods( 'post', $post )->field( array( 'name' => "pod_$name", 'raw' => true ) );
	E2E::same( 'every type', array( 'A "quote" and C:\new', 12.5, 1, '2026-01-05', '2026-01-06 04:00:00', 'L' ), array( $get( 'note' ), (float) $get( 'price' ), (int) $get( 'done' ), $get( 'day' ), $get( 'start' ), $get( 'size' ) ) );
	E2E::same( 'several options', array( 'red', 'blue' ), array_values( (array) $get( 'colors' ) ) );
	E2E::same( 'files from the media library', array( 'image/png', 'application/pdf' ), array_map( static fn( string $name ) => get_post_mime_type( (int) pods( 'post', $post )->field( "pod_$name.ID" ) ), array( 'photo', 'terms' ) ) );
	E2E::same( 'a field Pods does not know is an ordinary one', '2026-01-05T20:00:00.000Z', get_post_meta( $post, 'pod_stamp', true ) );
	E2E::same( 'the post itself is stored once', array( 'Shop', 0 ), array( get_post( $post )->post_title, count( wp_get_post_revisions( $post ) ) ) );

	E2E::add( E2E::page( $id, 'Shop', e2e_field_values( false ), array( 'last_edited_time' => gmdate( 'c' ) ) ) );
	E2E::sync();
	// Pods remembers what it has read in this process, so look at the database.
	wp_cache_flush();
	E2E::same( 'what is cleared in Notion is empty', array(), array_filter( array_map( static fn( string $name ) => trim( (string) get_post_meta( $post, "pod_$name", true ), '0.-: ' ), array_keys( $fields ) ) ) );
	E2E::same( 'without files that were there before', '0', $GLOBALS['wpdb']->get_var( $GLOBALS['wpdb']->prepare( "SELECT COUNT(*) FROM {$GLOBALS['wpdb']->prefix}podsrel WHERE item_id = %d", $post ) ) );
	$api->delete_pod( array( 'name' => 'post' ) );
} );

E2E::scenario( 'with the real MCP Adapter: an assistant publishes a page', static function (): void {
	wp_set_current_user( 1 );
	$session = '';
	$call    = static function ( string $method, array $params ) use ( &$session ): array {
		$request = new WP_REST_Request( 'POST', '/mcp/mcp-adapter-default-server' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_header( 'Accept', 'application/json, text/event-stream' );
		$request->set_header( 'Mcp-Session-Id', $session );
		$request->set_body( (string) wp_json_encode( array( 'jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => (object) $params ) ) );
		$answer  = rest_do_request( $request );
		$session = $answer->get_headers()['Mcp-Session-Id'] ?? $session;
		return (array) json_decode( (string) wp_json_encode( $answer->get_data() ), true );
	};
	$tool    = static fn( string $name, array $input = array() ): array => $call( 'tools/call', array( 'name' => "mcp-adapter-$name", 'arguments' => (object) $input ) )['result'] ?? array();
	$run     = static fn( string $ability, array $input = array() ): array => $tool( 'execute-ability', array( 'ability_name' => "foldship/$ability", 'parameters' => (object) $input ) )['structuredContent'] ?? array();

	$call( 'initialize', array( 'protocolVersion' => '2025-06-18', 'capabilities' => (object) array(), 'clientInfo' => array( 'name' => 'test', 'version' => '1' ) ) );
	$found = (string) wp_json_encode( $tool( 'discover-abilities' ), JSON_UNESCAPED_SLASHES );
	foreach ( array( 'get-status', 'preview-sync', 'sync', 'publish-page' ) as $ability ) {
		E2E::check( "it finds $ability", false !== strpos( $found, "foldship/$ability" ), $found );
	}
	$page = E2E::add( E2E::page( E2E::id(), 'From a chat', array( 'Status' => E2E::select( 'Published' ) ) ), array( E2E::p( 'x' ) ) );
	$done = $run( 'publish-page', array( 'page' => $page ) );
	wp_cache_flush();
	E2E::same( 'it gets the address', array( true, get_permalink( E2E::post( $page )->ID ?? 0 ) ), array( $done['success'] ?? null, $done['data']['url'] ?? null ) );
	$next = E2E::add( E2E::page( E2E::id(), 'Another' ), array( E2E::p( 'x' ) ) );
	$done = $run( 'sync' );
	wp_cache_flush();
	E2E::check( 'it syncs', 'completed' === ( $done['data']['status'] ?? null ) && null !== E2E::post( $next ), $done );
	E2E::check( 'it reads the state', true === ( $run( 'get-status' )['data']['connected'] ?? null ), $run( 'get-status' ) );
	$done = $tool( 'execute-ability', array( 'ability_name' => 'foldship/publish-page', 'parameters' => array( 'page' => 'x' ) ) );
	E2E::check( 'it learns what is wrong', ! empty( $done['isError'] ), $done );
	wp_set_current_user( 0 );
} );

E2E::scenario( 'with the real WooCommerce: products come from Notion', static function (): void {
	$number = static fn( $value ): array => array( 'type' => 'number', 'number' => $value );
	$files  = array();
	foreach ( array( 'front', 'back', 'side' ) as $i => $name ) {
		$files[ "$name.png" ] = array( 'type' => 'image/png', 'base64' => e2e_png( 50 + 30 * $i ) );
	}
	E2E::mock( 'put', array( 'files' => $files ) );
	$file = static fn( string ...$names ): array => array( 'type' => 'files', 'files' => array_map( static fn( string $name ): array => array( 'type' => 'file', 'name' => $name, 'file' => array( 'url' => E2E::mock_origin() . "/files/$name.png?X-Amz-Algorithm=AWS4&s=" . uniqid() ) ), $names ) );
	$row  = static fn( array $more = array() ): array => $more + array(
		'Type'           => E2E::select( 'Product' ),
		'Date'           => array( 'type' => 'date', 'date' => array( 'start' => '2026-01-05' ) ),
		'Price'          => $number( 24.5 ),
		'Sale Price'     => $number( 19 ),
		'SKU'            => e2e_text( 'BOAT-1' ),
		'Stock'          => $number( 8 ),
		'Gallery'        => $file( 'back', 'side' ),
		'Featured Image' => $file( 'front' ),
		'Category'       => E2E::multi( 'Toys > Paper' ),
		'Tags'           => E2E::multi( 'new' ),
		'Summary'        => e2e_text( 'Floats.' ),
	);
	$edited = static fn( int $ago ): array => array( 'last_edited_time' => gmdate( 'c', time() - $ago ) );
	$id     = E2E::add( E2E::page( E2E::id(), 'Paper boat', $row() ), array( E2E::p( 'A boat made of paper.' ) ) );
	$lamp   = E2E::add( E2E::page( E2E::id(), 'Lamp', array( 'Type' => E2E::select( 'Product' ), 'Price' => e2e_text( '12.00' ), 'Stock' => array( 'type' => 'checkbox', 'checkbox' => false ) ) ) );
	$post   = E2E::add( E2E::page( E2E::id(), 'No product', array( 'Price' => $number( 5 ) ) ) );
	E2E::sync();
	$product = static function ( string $id ): WC_Product {
		wp_cache_flush();
		return wc_get_product( E2E::post( $id )->ID );
	};
	$boat = $product( $id );
	E2E::same( 'price, offer, number and stock', array( 'simple', '24.5', '19', '19', true, 'BOAT-1', 8, 'instock' ), array( $boat->get_type(), $boat->get_regular_price(), $boat->get_sale_price(), $boat->get_price(), $boat->is_on_sale(), $boat->get_sku(), $boat->get_stock_quantity(), $boat->get_stock_status() ) );
	E2E::same( 'texts', array( 'Paper boat', 'Floats.', true ), array( $boat->get_name(), $boat->get_short_description(), false !== strpos( $boat->get_description(), 'made of paper' ) ) );
	E2E::same( 'pictures', array( true, 2 ), array( $boat->get_image_id() > 0, count( $boat->get_gallery_image_ids() ) ) );
	$terms = wc_get_product_terms( $boat->get_id(), 'product_cat' );
	E2E::same( 'categories of the shop', array( array( 'Paper' ), 'Toys', array( 'new' ) ), array( wp_list_pluck( $terms, 'name' ), get_term( $terms[0]->parent ?? 0 )->name ?? '', wp_list_pluck( wc_get_product_terms( $boat->get_id(), 'product_tag' ), 'name' ) ) );
	E2E::same( 'it can be found by price', array( $boat->get_id() ), wc_get_products( array( 'return' => 'ids', 'sku' => 'BOAT-1' ) ) );
	global $wpdb;
	E2E::same( 'also in the index of the shop', array( '19.0000', '1' ), array_values( (array) $wpdb->get_row( "SELECT min_price, onsale FROM {$wpdb->prefix}wc_product_meta_lookup WHERE product_id = {$boat->get_id()}", ARRAY_A ) ) );
	E2E::same( 'the last edit stays that in Notion', true, abs( (int) get_post_timestamp( $boat->get_id(), 'modified' ) - time() + 7200 ) < 120 );
	E2E::same( 'text and a checkbox work, too', array( '12.00', 'outofstock', false ), array( $product( $lamp )->get_regular_price(), $product( $lamp )->get_stock_status(), $product( $lamp )->get_manage_stock() ) );
	E2E::same( 'other posts are left alone', array( 'post', '' ), array( E2E::post( $post )->post_type, get_post_meta( E2E::post( $post )->ID, '_price', true ) ) );
	E2E::mock( 'stats' );
	E2E::sync();
	E2E::check( 'nothing is imported again', 2 >= E2E::mock( 'stats' )['total'] );

	wc_update_product_stock( $product( $id ), 3, 'decrease' );
	E2E::add( E2E::page( $id, 'Paper boat', $row( array( 'Sale Price' => $number( null ), 'Gallery' => $file( 'side' ) ) ), $edited( 400 ) ) );
	E2E::sync();
	$boat = $product( $id );
	E2E::same( 'sales are not undone', 5, $boat->get_stock_quantity() );
	E2E::same( 'the offer ends', array( '24.5', '', 1 ), array( $boat->get_price(), $boat->get_sale_price(), count( $boat->get_gallery_image_ids() ) ) );
	E2E::add( E2E::page( $id, 'Paper boat', $row( array( 'Stock' => $number( 20 ), 'Gallery' => $file() ) ), $edited( 300 ) ) );
	E2E::add( E2E::page( $lamp, 'Lamp', array( 'Type' => E2E::select( 'Product' ), 'Price' => $number( 30 ), 'SKU' => e2e_text( 'BOAT-1' ) ), $edited( 300 ) ) );
	E2E::sync();
	E2E::same( 'a new number counts', array( 20, array() ), array( $product( $id )->get_stock_quantity(), $product( $id )->get_gallery_image_ids() ) );
	$errors = \Foldship\Services\Sync_Manager::status()['stats']['errors'];
	E2E::same( 'an SKU that is taken is reported, the rest is stored', array( 1, 'Lamp', true, '30' ), array( count( $errors ), $errors[0]['page'] ?? '', false !== strpos( $errors[0]['message'] ?? '', 'BOAT-1' ), $product( $lamp )->get_regular_price() ) );
	wp_set_object_terms( $boat->get_id(), 'variable', 'product_type' );
	E2E::add( E2E::page( $id, 'Paper boat', $row( array( 'Price' => $number( 99 ) ) ), $edited( 200 ) ) );
	E2E::sync();
	E2E::same( 'a product with variations keeps its prices', array( 'variable', false ), array( $product( $id )->get_type(), '99' === get_post_meta( $boat->get_id(), '_regular_price', true ) ) );
} );
