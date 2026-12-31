<?php
declare(strict_types=1);

namespace NTWP\Services;

use NTWP\Core\Security;
use NTWP\Utils\Concurrent_Network_Manager;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Title, description and image of linked websites, for bookmark cards. */
class Link_Preview {

	private const TIMEOUT       = 4;
	private const MAX_REDIRECTS = 3;
	private const MAX_SIZE      = 262144;

	/**
	 * Load the previews of several addresses at once, so rendering does not wait for each website.
	 *
	 * @param array<int, string> $urls
	 */
	public static function prefetch( array $urls, int $concurrency ): void {
		$targets = array();
		foreach ( array_unique( $urls ) as $url ) {
			if ( null === self::cached( $url ) ) {
				$targets[ $url ] = $url;
			}
		}
		$bodies = array_fill_keys( array_keys( $targets ), '' );
		for ( $hop = 0; $targets && $hop <= self::MAX_REDIRECTS; ++$hop ) {
			$manager = new Concurrent_Network_Manager( $concurrency );
			foreach ( $targets as $url => $target ) {
				// Checked again after every redirect: a public page must not lead the server to an internal one.
				if ( Security::is_public_url( $target ) ) {
					$manager->add_request(
						$url,
						$target,
						array(
							'timeout'             => self::TIMEOUT,
							'redirection'         => 0,
							'limit_response_size' => self::MAX_SIZE,
							'headers'             => array( 'Accept' => 'text/html' ),
						)
					);
				}
			}
			$requested = $targets;
			$targets   = array();
			foreach ( $manager->execute() as $url => $response ) {
				$status   = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
				$location = $status >= 300 && $status < 400 ? Concurrent_Network_Manager::header( $response, 'location' ) : '';
				if ( '' !== $location ) {
					$targets[ $url ] = \WP_Http::make_absolute_url( $location, $requested[ $url ] );
				} elseif ( 200 === $status ) {
					$bodies[ $url ] = wp_remote_retrieve_body( $response );
				}
			}
		}
		foreach ( $bodies as $url => $body ) {
			$preview = self::parse( $body, (string) $url );
			set_transient( self::cache_key( (string) $url ), $preview, '' === $preview['title'] ? HOUR_IN_SECONDS : WEEK_IN_SECONDS );
		}
	}

	/** @return array<string, string> Title, description and image. */
	public static function get( string $url ): array {
		self::prefetch( array( $url ), 1 );
		return self::cached( $url ) ?? self::parse( '', $url );
	}

	/** @return array<string, string>|null */
	private static function cached( string $url ): ?array {
		$cached = get_transient( self::cache_key( $url ) );
		return is_array( $cached ) && isset( $cached['description'] ) ? $cached : null;
	}

	private static function cache_key( string $url ): string {
		return 'ntwp_link_' . md5( $url );
	}

	/** @return array{title: string, description: string, image: string} */
	private static function parse( string $html, string $url ): array {
		$preview = array(
			'title'       => '',
			'description' => '',
			'image'       => '',
		);
		if ( '' === trim( $html ) || ! class_exists( \DOMDocument::class ) ) {
			return $preview;
		}
		if ( ! preg_match( '//u', $html ) && preg_match( '/charset=["\']?([\w-]+)/i', $html, $charset ) && function_exists( 'mb_convert_encoding' ) ) {
			$html = in_array( strtolower( $charset[1] ), array_map( 'strtolower', mb_list_encodings() ), true ) ? (string) mb_convert_encoding( $html, 'UTF-8', $charset[1] ) : $html;
		}

		$document = new \DOMDocument();
		$previous = libxml_use_internal_errors( true );
		$document->loadHTML( '<?xml encoding="UTF-8">' . $html, LIBXML_NONET );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );

		$meta = array();
		foreach ( $document->getElementsByTagName( 'meta' ) as $element ) {
			$name  = strtolower( $element->getAttribute( $element->hasAttribute( 'property' ) ? 'property' : 'name' ) );
			$value = trim( $element->getAttribute( 'content' ) );
			if ( '' !== $value && ! isset( $meta[ $name ] ) ) {
				$meta[ $name ] = $value;
			}
		}
		$title                  = $document->getElementsByTagName( 'title' )->item( 0 );
		$preview['title']       = mb_substr( $meta['og:title'] ?? trim( $title->textContent ?? '' ), 0, 200 ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName -- Property of PHP.
		$preview['description'] = mb_substr( $meta['og:description'] ?? $meta['description'] ?? '', 0, 300 );
		$image                  = $meta['og:image'] ?? '';
		if ( '' !== $image && preg_match( '#^(?:https?:)?//|^(?![a-z][a-z0-9+.-]*:)#i', $image ) ) {
			$preview['image'] = \WP_Http::make_absolute_url( $image, $url );
		}
		return $preview;
	}

	/** $caption is HTML. */
	public static function render( string $url, string $caption = '' ): string {
		$preview = self::get( $url );
		$host    = preg_replace( '/^www\./', '', (string) wp_parse_url( $url, PHP_URL_HOST ) );
		$html    = '<a class="notion-embed-card notion-embed-fallback" href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer"><span class="notion-embed-card-body">'
			. '<strong>' . esc_html( '' !== $preview['title'] ? $preview['title'] : $url ) . '</strong>';
		if ( '' !== $preview['description'] ) {
			$html .= '<span class="notion-embed-card-description">' . esc_html( $preview['description'] ) . '</span>';
		}
		$html .= '<span class="notion-embed-card-url">' . esc_html( (string) $host ) . '</span></span>';
		if ( '' !== $preview['image'] ) {
			$image = Attachment_Processor::resolve_url( $preview['image'], '', '', 'image' );
			$html .= '<img class="notion-embed-card-cover" src="' . esc_url( $image ) . '" alt="" loading="lazy" referrerpolicy="no-referrer">';
		}
		return $html . '</a>' . ( '' !== $caption ? '<div class="notion-caption">' . $caption . '</div>' : '' );
	}
}
