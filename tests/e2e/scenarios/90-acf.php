<?php
declare(strict_types=1);

if ( ! class_exists( 'ACF' ) ) {
	return; // "tests/e2e/run.sh --acf" installs it.
}

E2E::scenario( 'Advanced Custom Fields shows what is in Notion', static function (): void {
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
