<?php
declare(strict_types=1);

namespace Foldship\Core;

use Foldship\Handlers\Integrator;
use Foldship\Services\Attachment_Processor;
use Foldship\Services\Database_Config;
use Foldship\Services\Property_Formatter;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Converts Notion rich text and Notion links. */
class Text_Processor {

	private const TAGS = array(
		'code'          => 'code',
		'bold'          => 'strong',
		'italic'        => 'em',
		'strikethrough' => 'del',
		'underline'     => 'u',
	);

	/** Notion ID of the page being converted; links to it become plain anchors. */
	private static string $current_page_id = '';

	/** @var array<int|string, int> IDs of the blocks on that page as keys. */
	private static array $current_blocks = array();

	/** @param array<int, string> $block_ids Blocks that are shown on the page, without those of child pages. */
	public static function set_current_page( string $page_id, array $block_ids = array() ): void {
		self::$current_page_id = Database_Config::normalize_hex_id( $page_id );
		self::$current_blocks  = array_flip( array_map( array( Database_Config::class, 'normalize_hex_id' ), $block_ids ) );
	}

	/** @param array<int, array<string, mixed>> $rich_text */
	public static function get_text_from_rich_text( array $rich_text ): string {
		return implode( '', array_map( static fn( array $part ): string => (string) ( $part['plain_text'] ?? $part['text']['content'] ?? '' ), $rich_text ) );
	}

	/** @param array<int, array<string, mixed>> $rich_text */
	public static function extract_rich_text_complete( array $rich_text ): string {
		$html = '';
		foreach ( $rich_text as $part ) {
			$annotations = $part['annotations'] ?? array();
			$emoji       = $part['mention']['custom_emoji'] ?? array();
			$website     = $part['mention']['link_mention'] ?? array();
			$date        = $part['mention']['date'] ?? array();
			if ( 'equation' === ( $part['type'] ?? '' ) ) {
				$content = self::process_math_expression( (string) ( $part['equation']['expression'] ?? '' ), 'inline' );
			} elseif ( ! empty( $emoji['url'] ) ) {
				$content = '<img class="notion-emoji" src="' . esc_url( Attachment_Processor::resolve_url( $emoji['url'], '', (string) ( $emoji['name'] ?? '' ), 'image' ) ) . '" alt="' . esc_attr( (string) ( $emoji['name'] ?? '' ) ) . '">';
			} else {
				// The text of a mentioned website is its address; its title says more.
				$content = self::escape( $date ? Property_Formatter::date_in_text( $date ) : (string) ( $website['title'] ?? $part['plain_text'] ?? '' ) );
				if ( ! empty( $annotations['code'] ) ) {
					// Code is shown, not run: keep WordPress from expanding shortcodes in it.
					$content = str_replace( '[', '&#91;', $content );
				}
				$content = str_replace( "\n", '<br>', $content );
			}
			if ( '' === $content ) {
				continue;
			}

			foreach ( self::TAGS as $annotation => $tag ) {
				if ( ! empty( $annotations[ $annotation ] ) ) {
					$content = "<{$tag}>{$content}</{$tag}>";
				}
			}
			$color = (string) ( $annotations['color'] ?? 'default' );
			if ( 'default' !== $color ) {
				$content = '<span class="' . esc_attr( 'notion-color-' . $color ) . '">' . $content . '</span>';
			}
			$href  = (string) ( $part['href'] ?? $website['href'] ?? '' );
			$html .= '' === $href ? $content : self::link( $href, $content );
		}
		return $html;
	}

	/** $content is HTML. */
	public static function link( string $href, string $content ): string {
		$url      = self::resolve_href( $href );
		$host     = wp_parse_url( $url, PHP_URL_HOST );
		$external = is_string( $host ) && wp_parse_url( home_url(), PHP_URL_HOST ) !== $host;
		return '<a href="' . esc_url( $url ) . '"' . ( $external ? ' target="_blank" rel="noopener noreferrer"' : '' ) . '>' . $content . '</a>';
	}

	/**
	 * Local address of a Notion link: the imported post, a block in it, or an anchor in this page.
	 * Links to pages that are not published here point to Notion; other links are returned as they are.
	 */
	public static function resolve_href( string $href ): string {
		$target = self::parse_notion_link( $href );
		if ( null === $target ) {
			return $href;
		}
		list( $page_id, $block_id ) = $target;
		// Whatever page a link names, for example the original of a synced block: a block shown here is here.
		foreach ( array( $block_id, $page_id ) as $id ) {
			if ( isset( self::$current_blocks[ $id ] ) ) {
				return '#notion-block-' . Database_Config::format_uuid( $id );
			}
		}
		if ( '' === $page_id ) {
			return $href;
		}
		$anchor = '' === $block_id ? '' : '#notion-block-' . Database_Config::format_uuid( $block_id );
		if ( '' !== $anchor && $page_id === self::$current_page_id ) {
			return $anchor;
		}
		$post_id   = Integrator::get_post_by_notion_id( $page_id );
		$permalink = $post_id > 0 && 'publish' === get_post_status( $post_id ) ? get_permalink( $post_id ) : false;
		if ( $permalink ) {
			return $permalink . $anchor;
		}
		return 'https://www.notion.so/' . $page_id . ( '' === $block_id ? '' : '#' . $block_id );
	}

	/** ID of the Notion page a link leads to, or an empty string for other websites. */
	public static function linked_page( string $href ): string {
		return self::parse_notion_link( $href )[0] ?? '';
	}

	/** Whether only members of the workspace can open a Notion link. Published pages have addresses on notion.site. */
	public static function is_workspace_link( string $href ): bool {
		return '' !== self::linked_page( $href ) && ! str_ends_with( strtolower( (string) wp_parse_url( $href, PHP_URL_HOST ) ), '.notion.site' );
	}

	/** @return array{0: string, 1: string}|null Page ID and block ID, either may be empty. */
	private static function parse_notion_link( string $href ): ?array {
		$parts = wp_parse_url( $href );
		if ( ! is_array( $parts ) ) {
			return null;
		}
		$host = strtolower( (string) ( $parts['host'] ?? '' ) );
		// The API returns links inside the workspace without a host, for example "/1f2e...".
		if ( '' !== $host && ! preg_match( '/(?:^|\.)notion\.(?:so|site|com)$/', $host ) ) {
			return null;
		}
		parse_str( (string) ( $parts['query'] ?? '' ), $query );
		$id       = '(?:[a-f0-9]{32}|[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12})';
		$page_id  = '';
		$block_id = preg_match( "/^({$id})$/i", (string) ( $parts['fragment'] ?? '' ), $match ) ? Database_Config::normalize_hex_id( $match[1] ) : '';
		// "?p=" names the row opened on top of a database view.
		if ( is_string( $query['p'] ?? null ) && preg_match( "/^({$id})$/i", $query['p'], $match ) ) {
			$page_id = Database_Config::normalize_hex_id( $match[1] );
		} elseif ( preg_match( "/(?:^|[\/-])({$id})\/?$/i", (string) ( $parts['path'] ?? '' ), $match ) ) {
			$page_id = Database_Config::normalize_hex_id( $match[1] );
		}
		return '' === $page_id && '' === $block_id ? null : array( $page_id, $block_id );
	}

	/** Title of an imported page as plain text, or an empty string. */
	public static function get_linked_title( string $page_id ): string {
		$post_id = Integrator::get_post_by_notion_id( $page_id );
		return $post_id > 0 ? html_entity_decode( wp_strip_all_tags( get_the_title( $post_id ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) : '';
	}

	/** Unlike esc_html(), this keeps "&lt;" in a text about HTML as it was written. */
	public static function escape( string $text ): string {
		return htmlspecialchars( $text, ENT_QUOTES, 'UTF-8' );
	}

	public static function process_math_expression( string $expression, string $type = 'inline' ): string {
		if ( '' === trim( $expression ) ) {
			return '';
		}
		// Notion accepts "ce{H2O}" without the backslash that mhchem requires.
		$expression = preg_replace( '/(?<![\\\\A-Za-z])ce\{/', '\\ce{', $expression ) ?? $expression;
		$is_block   = 'block' === $type;
		$tag        = $is_block ? 'div' : 'span';
		$delimiter  = $is_block ? '$$' : '$';
		return '<' . $tag . ' class="notion-equation notion-equation-' . ( $is_block ? 'block' : 'inline' ) . '" data-expression="' . self::escape( $expression ) . '">'
			. $delimiter . self::escape( $expression ) . $delimiter . '</' . $tag . '>';
	}
}
