<?php
declare(strict_types=1);

namespace Foldship\Utils;

use DOMDocument;
use DOMElement;
use DOMText;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Makes an SVG image safe to store in the media library.
 *
 * An SVG opened on its own can run scripts in the site's origin. Only elements
 * that draw something stay, without event handlers and outside addresses.
 */
class Svg_Cleaner {

	private const NAMESPACE_SVG   = 'http://www.w3.org/2000/svg';
	private const NAMESPACE_XLINK = 'http://www.w3.org/1999/xlink';
	private const NAMESPACE_XML   = 'http://www.w3.org/XML/1998/namespace';

	private const ELEMENTS = '/^(?:svg|g|a|defs|symbol|use|switch|title|desc|style|path|rect|circle|ellipse|line|polyline|polygon|image|text|tspan|textPath|linearGradient|radialGradient|stop|clipPath|mask|pattern|marker|filter|fe[A-Z][A-Za-z]+)$/';

	/** The safe version of an image, or an empty string when it is not one. */
	public static function clean( string $source ): string {
		if ( '' === $source || ! class_exists( DOMDocument::class ) ) {
			return '';
		}
		$document = new DOMDocument();
		$previous = libxml_use_internal_errors( true );
		$loaded   = $document->loadXML( $source, LIBXML_NONET );
		libxml_clear_errors();
		libxml_use_internal_errors( $previous );
		// phpcs:disable WordPress.NamingConventions.ValidVariableName -- Properties of PHP.
		$root = $document->documentElement;
		if ( ! $loaded || ! $root || 'svg' !== $root->localName || self::NAMESPACE_SVG !== $root->namespaceURI || ( $document->doctype && $document->doctype->entities->length > 0 ) ) {
			return '';
		}
		self::clean_element( $root );
		$document->encoding = 'UTF-8';
		// phpcs:enable
		return "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n" . $document->saveXML( $root );
	}

	private static function clean_element( DOMElement $element ): void {
		// phpcs:disable WordPress.NamingConventions.ValidVariableName -- Properties of PHP.
		foreach ( iterator_to_array( $element->attributes ) as $attribute ) {
			if ( ! self::is_safe_attribute( (string) $attribute->namespaceURI, (string) $attribute->localName, $attribute->value ) ) {
				$element->removeAttributeNode( $attribute );
			}
		}
		foreach ( iterator_to_array( $element->childNodes ) as $child ) {
			if ( $child instanceof DOMElement && self::NAMESPACE_SVG === $child->namespaceURI && preg_match( self::ELEMENTS, (string) $child->localName ) && ( 'style' !== $child->localName || self::is_safe_style( $child->textContent ) ) ) {
				self::clean_element( $child );
			} elseif ( ! $child instanceof DOMText ) {
				$element->removeChild( $child );
			}
		}
		// phpcs:enable
	}

	private static function is_safe_attribute( string $xml_namespace, string $name, string $value ): bool {
		if ( 'href' === $name && in_array( $xml_namespace, array( '', self::NAMESPACE_XLINK ), true ) ) {
			return 1 === preg_match( '#^\s*(?:\#|data:image/(?:png|jpe?g|gif|webp);base64,)#i', $value );
		}
		if ( '' !== $xml_namespace ) {
			return self::NAMESPACE_XML === $xml_namespace && 'space' === $name;
		}
		return 0 !== stripos( $name, 'on' ) && self::is_safe_style( $value );
	}

	/** Styles may refer to other parts of the image, but not load anything. */
	private static function is_safe_style( string $css ): bool {
		return ! preg_match( '/@import|\\\\|url\s*\(\s*["\']?\s*(?!["\'\s#]|data:)/i', $css );
	}
}
