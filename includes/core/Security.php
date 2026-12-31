<?php
declare(strict_types=1);

namespace NTWP\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Decides which HTML from Notion may reach the site. */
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
				'data-mermaid'       => true,
			),
			'div'     => array(
				'id'              => true,
				'class'           => true,
				'style'           => true,
				'data-expression' => true,
				'data-latex'      => true,
				'data-mermaid'    => true,
			),
			'span'    => array(
				'id'              => true,
				'class'           => true,
				'style'           => true,
				'data-expression' => true,
				'data-latex'      => true,
			),
			'iframe'  => array(
				'src'             => true,
				'width'           => true,
				'height'          => true,
				'frameborder'     => true,
				'allowfullscreen' => true,
				'allow'           => true,
				'scrolling'       => true,
				'border'          => true,
				'framespacing'    => true,
				'class'           => true,
				'id'              => true,
				'loading'         => true,
				'referrerpolicy'  => true,
				'title'           => true,
				'type'            => true,
				'style'           => true,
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
		);
		foreach ( $extensions as $tag => $attrs ) {
			$allowed_html[ $tag ] = array_merge( $allowed_html[ $tag ] ?? array(), $attrs );
		}

		return self::filter_iframe_src( wp_kses( (string) $content, $allowed_html ) );
	}

	private static function filter_iframe_src( string $html ): string {
		return preg_replace_callback(
			'/<iframe\b[^>]*src=["\']([^"\']+)["\'][^>]*>(.*?)<\/iframe>/i',
			fn( array $matches ): string => self::is_iframe_url_allowed( $matches[1] ) ? $matches[0] : '',
			$html
		) ?? $html;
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
}
