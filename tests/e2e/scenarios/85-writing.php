<?php
declare(strict_types=1);

use Foldship\Handlers\Address_Writer;
use Foldship\Services\API;
use Foldship\Services\Sync_Manager;

E2E::scenario( 'addresses are written to Notion, if the settings ask for it', static function (): void {
	$url  = static fn( ?string $value = null ): array => array( 'type' => 'url', 'url' => $value );
	$page = static fn( string $id, string $title, string $status = 'Published', array $extra = array() ): array => E2E::page( $id, $title, array( 'Link' => $url(), 'Status' => E2E::select( $status ) ), $extra );
	$read = static fn( string $id ): ?string => ( new API( str_repeat( 'k', 40 ) ) )->get_page( $id )['properties']['Link']['url'] ?? null;
	$of   = static fn( string $id ): string => (string) get_permalink( E2E::post( $id )->ID );
	E2E::mock( 'put', array( 'databases' => array( E2E::database( E2E::DB, array( 'Title' => array( 'type' => 'title' ), 'Link' => array( 'type' => 'url' ), 'Notes' => array( 'type' => 'rich_text' ), 'Count' => array( 'type' => 'number' ) ) ) ) ) );
	$child  = E2E::block( 'child_page', array( 'title' => 'Below' ) );
	$public = E2E::add( $page( E2E::id(), 'Public' ), array( $child ) );
	E2E::add( array( 'properties' => array( 'title' => array( 'type' => 'title', 'title' => E2E::rich( 'Below' ) ) ) ) + E2E::page( $child['id'], 'Below', array(), array( 'parent' => array( 'type' => 'page_id', 'page_id' => $public ) ) ) );
	$draft  = E2E::add( $page( E2E::id(), 'Draft', 'Idea' ) );
	$later  = E2E::add( E2E::page( E2E::id(), 'Later', array( 'Link' => $url(), 'Date' => array( 'type' => 'date', 'date' => array( 'start' => '2099-01-01' ) ) ) ) );
	$writes = static fn(): int => E2E::mock( 'stats' )['requests']['PATCH pages/:id'] ?? 0;

	E2E::sync();
	E2E::same( 'normally nothing in Notion changes', 0, $writes() );

	E2E::set_option( 'address_property', 'URL, Link' );
	E2E::sync();
	E2E::same( 'the address of a public post is written', $of( $public ), $read( $public ) );
	E2E::same( 'that of others is not', array( null, null ), array( $read( $draft ), $read( $later ) ) );
	E2E::same( 'one request is enough', 1, $writes() );
	E2E::set_option( 'sync_schedule', 'hourly' );
	E2E::sync();
	E2E::same( 'this edit is no news', array( 0, 0, 0 ), array( Sync_Manager::status()['stats']['updated'], Sync_Manager::status()['stats']['failed'], $writes() ) );

	wp_update_post( array( 'ID' => E2E::post( $later )->ID, 'post_status' => 'publish', 'post_date' => '2026-01-01 00:00:00', 'post_date_gmt' => '2026-01-01 00:00:00', 'edit_date' => true ) );
	E2E::sync();
	E2E::same( 'a scheduled post follows once it is public', $of( $later ), $read( $later ) );

	E2E::mock( 'fault', array( 'match' => 'PATCH', 'status' => 403, 'times' => 9 ) );
	E2E::add( $page( $draft, 'Draft', 'Published', array( 'last_edited_time' => gmdate( 'c', time() - 300 ) ) ) );
	$writes();
	E2E::sync();
	$stats = Sync_Manager::status()['stats'];
	E2E::same( 'without permission the post is published all the same', array( 'publish', 0, 1 ), array( E2E::post( $draft )->post_status, $stats['failed'], $writes() ) );
	E2E::check( 'and the reason is shown', false !== strpos( $stats['errors'][0]['message'] ?? '', 'update content' ), $stats['errors'] );
	E2E::mock( 'fault', array( 'match' => 'nothing', 'status' => 403 ) );
	for ( $i = 0; $i < 8; ++$i ) {
		@file_get_contents( E2E::mock_origin() . '/v1/pages/x', false, stream_context_create( array( 'http' => array( 'method' => 'PATCH', 'content' => '{}' ) ) ) );
	}
	E2E::sync();
	E2E::same( 'the next sync catches up', $of( $draft ), $read( $draft ) );

	E2E::add( $page( $draft, 'Draft', 'Idea', array( 'last_edited_time' => gmdate( 'c' ) ) ) );
	E2E::mock( 'put', array( 'pages' => array( E2E::page( $draft, 'Draft', array( 'Link' => $url( $of( $draft ) ), 'Status' => E2E::select( 'Idea' ) ), array( 'last_edited_time' => gmdate( 'c' ) ) ) ) ) );
	E2E::sync();
	E2E::same( 'it disappears when the post is no longer public', null, $read( $draft ) );

	$GLOBALS['wpdb']->update( $GLOBALS['wpdb']->posts, array( 'post_name' => 'moved' ), array( 'ID' => E2E::post( $public )->ID ) );
	wp_cache_flush();
	Sync_Manager::start( 'manual', false, true );
	while ( 'running' === Sync_Manager::status()['status'] || get_option( 'foldship_sync_request' ) ) {
		Sync_Manager::step( 20 );
	}
	E2E::same( 'a full sync finds addresses that changed here', $of( $public ), $read( $public ) );

	E2E::set_option( 'address_property', 'Count' );
	delete_post_meta_by_key( Address_Writer::META_ADDRESS );
	E2E::sync();
	E2E::check( 'a property of another type is explained', false !== strpos( Sync_Manager::status()['stats']['errors'][0]['message'] ?? '', 'Count' ), Sync_Manager::status()['stats'] );
	E2E::mock( 'stats' );
	E2E::set_option( 'address_property', 'Missing' );
	E2E::sync();
	E2E::same( 'a database without the property is left alone', array( 0, array() ), array( $writes(), Sync_Manager::status()['stats']['errors'] ) );
} );

E2E::scenario( 'translations for WPML', static function (): void {
	// Not the real plugin, which is not free: only the hooks from its documentation.
	$wpml = <<<'PHP'
define( 'ICL_SITEPRESS_VERSION', '4.6' );
$stored = static fn(): array => get_option( 'foldship_e2e_wpml', array() );
add_filter( 'wpml_active_languages', static fn() => array( 'en' => array( 'native_name' => 'English', 'translated_name' => 'English', 'default_locale' => 'en_US' ), 'de' => array( 'native_name' => 'Deutsch', 'translated_name' => 'German', 'default_locale' => 'de_DE' ) ) );
add_filter( 'wpml_post_language_details', static fn( $nothing, $id ) => array( 'language_code' => $stored()[ $id ]['language_code'] ?? 'en' ), 10, 2 );
add_filter( 'wpml_element_trid', static fn( $nothing, $id, $type ) => $stored()[ $id ]['trid'] ?? $id, 10, 3 );
add_action( 'wpml_set_element_language_details', static function ( $details ) use ( $stored ): void {
	$details['trid'] = $details['trid'] ? $details['trid'] : 1000 + $details['element_id'];
	update_option( 'foldship_e2e_wpml', array( $details['element_id'] => $details ) + $stored() );
} );
PHP;
	$english = E2E::id();
	$german  = E2E::id();
	E2E::add( E2E::page( $english, 'Hello', array( 'Language' => E2E::select( 'English' ) ) ) );
	E2E::add( E2E::page( $german, 'Hallo', array( 'Language' => E2E::select( 'Deutsch' ), 'Translations' => array( 'type' => 'relation', 'relation' => array( array( 'id' => $english ) ) ) ) ) );
	E2E::sync_with( $wpml );
	$stored = get_option( 'foldship_e2e_wpml' );
	$hallo  = $stored[ E2E::post( $german )->ID ] ?? array();
	$hello  = $stored[ E2E::post( $english )->ID ] ?? array();
	E2E::same( 'each post has its language', array( 'de', 'en', 'post_post' ), array( $hallo['language_code'] ?? '', $hello['language_code'] ?? '', $hallo['element_type'] ?? '' ) );
	E2E::check( 'and both belong together', isset( $hallo['trid'], $hello['trid'] ) && $hallo['trid'] === $hello['trid'], $stored );
} );

E2E::scenario( 'fields of JetEngine', static function (): void {
	// Not the real plugin, which is not free. The format is that of its importer on WordPress.org.
	$jet = <<<'PHP'
class E2E_Jet_Boxes {
	public function get_fields_for_context( $context, $type ) {
		return 'post_type' !== $context || 'post' !== $type ? array() : array(
			array( 'name' => 'day', 'type' => 'date' ),
			array( 'name' => 'stamp', 'type' => 'datetime-local', 'is_timestamp' => true ),
			array( 'name' => 'done', 'type' => 'switcher' ),
			array( 'name' => 'colors', 'type' => 'checkbox', 'options' => array( array( 'key' => 'red', 'value' => 'Red' ), array( 'key' => 'blue', 'value' => 'Blue' ) ) ),
			array( 'name' => 'sizes', 'type' => 'checkbox', 'is_array' => true ),
			array( 'name' => 'styles', 'type' => 'select', 'is_multiple' => true ),
			array( 'name' => 'photo', 'type' => 'media', 'value_format' => 'both' ),
		);
	}
}
function jet_engine() {
	static $plugin;
	return $plugin ??= (object) array( 'meta_boxes' => new E2E_Jet_Boxes() );
}
PHP;
	$types = array( 'day' => 'date', 'stamp' => 'date', 'done' => 'checkbox', 'colors' => 'multi_select', 'sizes' => 'multi_select', 'styles' => 'multi_select', 'photo' => 'file' );
	E2E::set_option( 'custom_field_mappings', array_map( static fn( string $name, string $type ): array => array( 'notion_property' => $name, 'wp_field' => $name, 'field_type' => $type ), array_keys( $types ), $types ) );
	E2E::mock( 'put', array( 'files' => array( 'jet.png' => array( 'type' => 'image/png', 'base64' => e2e_png( 15 ) ) ) ) );
	$moment = array( 'type' => 'date', 'date' => array( 'start' => '2026-01-05T20:00:00.000Z' ) );
	$id     = E2E::add(
		E2E::page(
			E2E::id(),
			'Jet',
			array(
				'day'    => $moment,
				'stamp'  => $moment,
				'done'   => array( 'type' => 'checkbox', 'checkbox' => true ),
				'colors' => E2E::multi( 'red' ),
				'sizes'  => E2E::multi( 'S', 'L' ),
				'styles' => E2E::multi( 'old', 'new' ),
				'photo'  => array( 'type' => 'files', 'files' => array( array( 'type' => 'file', 'name' => 'jet.png', 'file' => array( 'url' => E2E::mock_origin() . '/files/jet.png?X-Amz-Algorithm=AWS4' ) ) ) ),
			)
		)
	);
	E2E::sync_with( $jet );
	$post  = E2E::post( $id )->ID;
	$photo = get_post_meta( $post, 'photo', true );
	E2E::same(
		'are stored in its format',
		array( '2026-01-06', (string) gmmktime( 4, 0, 0, 1, 6, 2026 ), 'true', array( 'red' => 'true', 'blue' => 'false' ), array( 'S', 'L' ), array( 'old', 'new' ) ),
		array_map( static fn( string $name ) => get_post_meta( $post, $name, true ), array_slice( array_keys( $types ), 0, 6 ) )
	);
	E2E::same( 'an image with its ID and address', array( true, wp_get_attachment_url( $photo['id'] ?? 0 ) ), array( ( $photo['id'] ?? 0 ) > 0, $photo['url'] ?? null ) );
} );
