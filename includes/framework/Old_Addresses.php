<?php
declare(strict_types=1);

namespace Foldship\Framework;

use WP_Post;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Leads visitors from the former address of a page to its present one.
 *
 * WordPress does this for posts, but not for pages and other content with a hierarchy. Pages from
 * Notion move when their slug or parent changes there, together with everything below them.
 */
final class Old_Addresses {

	private const META = '_notion_old_address';

	public static function register(): void {
		add_action( 'post_updated', array( self::class, 'remember' ), 10, 3 );
		// Before WordPress guesses an address that looks similar.
		add_action( 'template_redirect', array( self::class, 'redirect' ), 5 );
	}

	public static function remember( int $post_id, WP_Post $after, WP_Post $before ): void {
		$is_same = $after->post_name === $before->post_name && $after->post_parent === $before->post_parent && $after->post_type === $before->post_type;
		if ( $is_same || 'publish' !== $after->post_status || 'publish' !== $before->post_status
			|| ( $after->post_type === $before->post_type && ! is_post_type_hierarchical( $after->post_type ) )
			|| '' === (string) get_post_meta( $post_id, '_notion_page_id', true ) ) {
			return;
		}
		$old = self::normalize( (string) get_permalink( $before ) );
		$new = self::normalize( (string) get_permalink( $after ) );
		if ( $old !== $new ) {
			delete_post_meta( $post_id, self::META, wp_slash( $new ) );
			delete_post_meta( $post_id, self::META, wp_slash( $old ) );
			if ( '' !== $old ) {
				add_post_meta( $post_id, self::META, wp_slash( $old ) );
			}
		}
	}

	public static function redirect(): void {
		if ( ! is_404() ) {
			return;
		}
		$address = self::find( esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ) ) );
		if ( '' !== $address && wp_safe_redirect( $address, 301 ) ) {
			exit;
		}
	}

	/** Where the content of a former address is now, or an empty string. */
	public static function find( string $url ): string {
		global $wpdb;
		$path = self::normalize( $url );
		// A page that moved took those below it along.
		$candidates = array();
		for ( $part = $path; '' !== $part && '.' !== $part; $part = dirname( $part ) ) {
			$candidates[] = $part;
		}
		if ( ! $candidates ) {
			return '';
		}
		$found = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT post_id, meta_value AS path FROM {$wpdb->postmeta}
				WHERE meta_key = %s AND meta_value IN (" . implode( ',', array_fill( 0, count( $candidates ), '%s' ) ) . ')
				ORDER BY CHAR_LENGTH(meta_value) DESC, meta_id DESC',
				...array_merge( array( self::META ), $candidates )
			)
		);
		foreach ( $found as $row ) {
			$post = get_post( (int) $row->post_id );
			if ( $post && $path !== $row->path ) {
				$post = get_page_by_path( get_page_uri( $post ) . substr( $path, strlen( $row->path ) ), OBJECT, $post->post_type );
			}
			if ( $post instanceof WP_Post && 'publish' === $post->post_status ) {
				return (string) get_permalink( $post );
			}
		}
		return '';
	}

	/** The path of an address as WordPress writes slugs, so that upper case and encoding make no difference. */
	private static function normalize( string $url ): string {
		$parts = explode( '/', trim( rawurldecode( (string) wp_parse_url( $url, PHP_URL_PATH ) ), '/' ) );
		return implode( '/', array_filter( array_map( 'sanitize_title', $parts ), static fn( string $part ): bool => '' !== $part ) );
	}
}
