<?php
declare(strict_types=1);

namespace NTWP\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Text_Processor {

	private static array $format_tags = array(
		'bold'          => array( '<strong>', '</strong>' ),
		'italic'        => array( '<em>', '</em>' ),
		'strikethrough' => array( '<del>', '</del>' ),
		'underline'     => array( '<u>', '</u>' ),
		'code'          => array( '<code>', '</code>' ),
	);

	private static array $link_cache = array();

	public static function get_text_from_rich_text( array $rich_text ): string {
		return implode( '', array_map( fn( $part ) => $part['plain_text'] ?? '', $rich_text ) );
	}

	public static function extract_rich_text_complete( array $rich_text ): string {
		if ( empty( $rich_text ) ) {
			return '';
		}
		$start_time = microtime( true );
		$html_parts = array();

		foreach ( $rich_text as $text ) {
			if ( ( $text['type'] ?? '' ) === 'equation' ) {
				$content = self::process_math_expression( (string) ( $text['equation']['expression'] ?? '' ), 'inline' );
			} else {
				$content = isset( $text['plain_text'] ) ? esc_html( (string) $text['plain_text'] ) : '';
			}
			if ( '' === $content ) {
				continue;
			}

			$annotations = $text['annotations'] ?? array();
			if ( ! empty( $annotations ) ) {
				$format_stack = array();
				foreach ( self::$format_tags as $format => $tags ) {
					if ( ! empty( $annotations[ $format ] ) ) {
						$format_stack[] = $tags;
					}
				}
				if ( isset( $annotations['color'] ) && 'default' !== $annotations['color'] ) {
					$format_stack[] = array( '<span class="notion-color-' . esc_attr( $annotations['color'] ) . '">', '</span>' );
				}
				foreach ( $format_stack as $tags ) {
					$content = $tags[0] . $content . $tags[1];
				}
			}

			if ( ! empty( $text['href'] ) ) {
				$content = self::process_link_optimized( $content, (string) $text['href'] );
			}
			$html_parts[] = $content;
		}

		Performance_Monitor::record_custom_metric( 'rich_text_processing_time', microtime( true ) - $start_time );
		Performance_Monitor::record_custom_metric( 'rich_text_items_processed', count( $rich_text ) );
		return implode( '', $html_parts );
	}

	public static function is_notion_anchor_link( string $href ): bool {
		return (bool) preg_match( '/(?:notion\.so.*)?#[a-f0-9-]{8,}/', $href );
	}

	public static function is_notion_page_link( string $href ): bool {
		$matched = (bool) preg_match( '/^https?:\/\/(?:www\.)?notion\.so\/(?:.*-)?([a-f0-9]{32}|[a-f0-9-]{36})(?:[?#].*)?$/i', $href );
		if ( $matched ) {
			Logger::debug_log( "检测到 Notion 页面链接: $href", 'Page Link Detection' );
		}
		return $matched;
	}

	public static function extract_notion_page_id( string $href ): string {
		if ( preg_match( '/^https?:\/\/(?:www\.)?notion\.so\/(?:.*-)?([a-f0-9]{32}|[a-f0-9-]{36})(?:[?#].*)?$/i', $href, $matches ) ) {
			Logger::debug_log( "从链接中提取页面 ID: {$matches[1]}", 'Page Link' );
			$normalized = str_replace( '-', '', $matches[1] );
			if ( 32 === strlen( $normalized ) ) {
				return $normalized;
			}
			Logger::warning_log( "页面 ID 长度不正确: $normalized (长度: " . strlen( $normalized ) . ')', 'Page Link' );
			return '';
		}
		Logger::warning_log( "无法从链接中提取页面 ID: $href", 'Page Link' );
		return '';
	}

	public static function convert_notion_page_to_wordpress( string $href ): string {
		$page_id = self::extract_notion_page_id( $href );
		if ( '' === $page_id ) {
			return $href;
		}

		$post_id = \NTWP\Handlers\Integrator::get_post_by_notion_id( $page_id );
		if ( 0 === $post_id && 32 === strlen( $page_id ) && ctype_xdigit( $page_id ) ) {
			$formatted = sprintf(
				'%s-%s-%s-%s-%s',
				substr( $page_id, 0, 8 ),
				substr( $page_id, 8, 4 ),
				substr( $page_id, 12, 4 ),
				substr( $page_id, 16, 4 ),
				substr( $page_id, 20, 12 )
			);
			$post_id   = \NTWP\Handlers\Integrator::get_post_by_notion_id( $formatted );
		}

		if ( 0 === $post_id && 32 === strlen( $page_id ) ) {
			global $wpdb;
			$like    = '%' . substr( $page_id, 0, 8 ) . '%' . substr( $page_id, 8, 4 ) . '%' . substr( $page_id, 12, 4 ) . '%';
			$results = $wpdb->get_results(
				$wpdb->prepare( "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = '_notion_page_id' AND meta_value LIKE %s LIMIT 5", $like )
			);
			if ( ! empty( $results ) ) {
				foreach ( $results as $row ) {
					if ( str_replace( '-', '', (string) $row->meta_value ) === $page_id ) {
						$post_id = (int) $row->post_id;
						break;
					}
				}
			}
		}

		if ( 0 === $post_id ) {
			return $href;
		}
		$wordpress_url = get_permalink( $post_id );
		return $wordpress_url ?: $href;
	}

	public static function convert_notion_anchor_to_local( string $href ): string {
		if ( preg_match( '/#([a-f0-9-]{8,})/', $href, $matches ) ) {
			$block_id = $matches[1];
			Logger::debug_log( "锚点链接原始 ID: $block_id", 'Anchor Link' );
			if ( 32 === strlen( $block_id ) && false === strpos( $block_id, '-' ) ) {
				$block_id = sprintf(
					'%s-%s-%s-%s-%s',
					substr( $block_id, 0, 8 ),
					substr( $block_id, 8, 4 ),
					substr( $block_id, 12, 4 ),
					substr( $block_id, 16, 4 ),
					substr( $block_id, 20, 12 )
				);
				Logger::debug_log( "锚点链接转换后 ID: $block_id", 'Anchor Link' );
			}
			return '#notion-block-' . $block_id;
		}
		Logger::warning_log( '无法从锚点链接中提取有效的区块 ID: ' . $href );
		return $href;
	}

	public static function process_math_expression( string $expression, string $type = 'inline' ): string {
		if ( '' === $expression ) {
			return '';
		}
		$expression = html_entity_decode( $expression, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		if ( false !== strpos( $expression, 'ce{' ) && false === strpos( $expression, '\\ce{' ) ) {
			$expression = preg_replace( '/(?<!\\\\)ce\{/', '\\ce{', $expression ) ?? $expression;
		}
		$expr_escaped = str_replace( '\\', '\\\\', $expression );
		$expr_attr    = esc_attr( $expression );

		return 'block' === $type
			? '<div class="notion-equation notion-equation-block" data-expression="' . $expr_attr . '">$$' . $expr_escaped . '$$</div>'
			: '<span class="notion-equation notion-equation-inline" data-expression="' . $expr_attr . '">$' . $expr_escaped . '$</span>';
	}

	private static function process_link_optimized( string $content, string $href ): string {
		$cache_key = md5( $href );
		if ( ! isset( self::$link_cache[ $cache_key ] ) ) {
			if ( self::is_notion_anchor_link( $href ) ) {
				self::$link_cache[ $cache_key ] = array( 'type' => 'anchor', 'href' => self::convert_notion_anchor_to_local( $href ) );
			} elseif ( self::is_notion_page_link( $href ) ) {
				self::$link_cache[ $cache_key ] = array( 'type' => 'page', 'href' => self::convert_notion_page_to_wordpress( $href ) );
			} else {
				self::$link_cache[ $cache_key ] = array( 'type' => 'external', 'href' => esc_url( $href ) );
			}
		}

		$info = self::$link_cache[ $cache_key ];
		if ( 'anchor' === $info['type'] ) {
			return '<a href="' . esc_attr( $info['href'] ) . '">' . $content . '</a>';
		}
		if ( 'page' === $info['type'] ) {
			return '<a href="' . esc_url( $info['href'] ) . '">' . $content . '</a>';
		}
		return '<a href="' . $info['href'] . '" target="_blank">' . $content . '</a>';
	}
}
