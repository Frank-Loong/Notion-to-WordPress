<?php
declare(strict_types=1);

namespace Foldship\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Decides which HTML from Notion may reach the site, and which addresses the server may load. */
class Security {

	const DEFAULT_IFRAME_WHITELIST = array(
		'www.youtube.com',
		'www.youtube-nocookie.com',
		'youtu.be',
		'player.vimeo.com',
		'player.bilibili.com',
		'b23.tv',
		'v.qq.com',
	);

	public static function custom_kses( string $content ): string {
		$allowed_html = wp_kses_allowed_html( 'post' );
		foreach ( $allowed_html as $tag => $attributes ) {
			$allowed_html[ $tag ]['id'] = true;
		}

		$extensions = array(
			'pre'     => array(
				'id'                 => true,
				'class'              => true,
				'data-original-code' => true,
			),
			'div'     => array(
				'id'              => true,
				'class'           => true,
				'style'           => true,
				'data-expression' => true,
			),
			'span'    => array(
				'id'              => true,
				'class'           => true,
				'style'           => true,
				'data-expression' => true,
			),
			'iframe'  => array(
				'src'             => true,
				'width'           => true,
				'height'          => true,
				'allowfullscreen' => true,
				'allow'           => true,
				'class'           => true,
				'loading'         => true,
				'referrerpolicy'  => true,
				'title'           => true,
				'sandbox'         => true,
				'srcdoc'          => true,
			),
			'input'   => array(
				'type'     => true,
				'checked'  => true,
				'disabled' => true,
				'class'    => true,
			),
			'details' => array(
				'class' => true,
				'open'  => true,
			),
			'summary' => array( 'class' => true ),
			'video'   => array(
				'controls'    => true,
				'width'       => true,
				'height'      => true,
				'src'         => true,
				'poster'      => true,
				'preload'     => true,
				'playsinline' => true,
				'class'       => true,
				'id'          => true,
			),
			'audio'   => array(
				'controls' => true,
				'preload'  => true,
				'src'      => true,
				'class'    => true,
				'id'       => true,
			),
			'source'  => array(
				'src'  => true,
				'type' => true,
			),
			'img'     => array(
				'referrerpolicy' => true,
				'decoding'       => true,
			),
			// The lines and rings of charts.
			'svg'     => array(
				'viewbox'             => true,
				'preserveaspectratio' => true,
			),
			'path'    => array( 'd' => true ),
			'circle'  => array(
				'cx'                => true,
				'cy'                => true,
				'r'                 => true,
				'pathlength'        => true,
				'stroke-dasharray'  => true,
				'stroke-dashoffset' => true,
			),
			'title'   => array(),
		);
		foreach ( $extensions as $tag => $attrs ) {
			$allowed_html[ $tag ] = array_merge(
				array(
					'class'       => true,
					'aria-hidden' => true,
				),
				$allowed_html[ $tag ] ?? array(),
				$attrs
			);
		}

		// Positions in calendars, charts and maps. Older versions of WordPress do not know all of them.
		$styles  = static fn( array $names ): array => array_merge( $names, array( 'left', 'top', 'bottom', 'width', 'height', 'min-width', 'opacity', 'aspect-ratio', '--notion-chart-height' ) );
		add_filter( 'safe_style_css', $styles );
		$content = wp_kses( $content, $allowed_html );
		remove_filter( 'safe_style_css', $styles );
		return self::filter_iframes( $content );
	}

	/** Keeps frames of allowed websites, and frames with their own HTML when they are cut off from this site. */
	private static function filter_iframes( string $html ): string {
		return preg_replace_callback(
			'/<iframe\b([^>]*)>.*?<\/iframe>/is',
			static function ( array $matches ): string {
				if ( preg_match( '/\ssrcdoc=/i', $matches[1] ) ) {
					return preg_match( '/\ssandbox="[^"]*"/i', $matches[1], $sandbox ) && false === stripos( $sandbox[0], 'allow-same-origin' ) && ! preg_match( '/\ssrc=/i', $matches[1] ) ? $matches[0] : '';
				}
				return preg_match( '/\ssrc=["\']([^"\']+)["\']/i', $matches[1], $source ) && self::is_iframe_url_allowed( $source[1] ) ? $matches[0] : '';
			},
			$html
		) ?? throw new \RuntimeException( esc_html__( 'The text is too long to check its embeds.', 'foldship' ) );
	}

	private static function get_allowed_iframe_hosts( string $whitelist_string ): array {
		$hosts = array_filter( array_map( 'trim', explode( ',', strtolower( $whitelist_string ) ) ) );
		return empty( $hosts ) ? self::DEFAULT_IFRAME_WHITELIST : $hosts;
	}

	public static function is_iframe_url_allowed( string $url ): bool {
		$whitelist_string = (string) Settings::get( 'iframe_whitelist' );
		if ( trim( $whitelist_string ) === '*' ) {
			return true;
		}
		$allowed_hosts = self::get_allowed_iframe_hosts( $whitelist_string );
		$host          = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		$site_host     = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		return '' !== $host && ( $host === $site_host || in_array( $host, $allowed_hosts, true ) );
	}

	/** Whether an address leads to the internet. A page must never make the server read this machine or its network. */
	public static function is_public_url( string $url ): bool {
		$scheme = strtolower( (string) wp_parse_url( $url, PHP_URL_SCHEME ) );
		$host   = strtolower( trim( (string) wp_parse_url( $url, PHP_URL_HOST ), '[]' ) );
		if ( '' === $host || ! in_array( $scheme, array( 'http', 'https' ), true ) ) {
			return false;
		}
		if ( self::is_integration_test() && '127.0.0.1' === $host ) {
			return true;
		}
		if ( 'localhost' === $host || str_ends_with( $host, '.localhost' ) || false === wp_http_validate_url( $url ) ) {
			return false;
		}
		$addresses = filter_var( $host, FILTER_VALIDATE_IP ) ? array( $host ) : gethostbynamel( $host );
		foreach ( $addresses ? $addresses : array( '' ) as $address ) {
			if ( false === filter_var( $address, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
				return false;
			}
		}
		return true;
	}

	/** Only the test suite may read files from this machine. */
	public static function is_integration_test(): bool {
		return defined( 'FOLDSHIP_INTEGRATION_TEST' ) && FOLDSHIP_INTEGRATION_TEST;
	}
}
