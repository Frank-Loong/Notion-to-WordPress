<?php
declare(strict_types=1);

namespace Foldship\Framework;

use Foldship\Handlers\Integrator;
use Foldship\Services\Database_Config;
use WP_Post;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders a collapsible hierarchy tree for synced Notion pages via the [foldship_nav] shortcode.
 *
 * Designed for documentation, handbooks, and knowledge bases synced from a Notion page
 * and its subpages. Works without JavaScript using native <details> elements.
 */
final class Navigation {

	public const SHORTCODE = 'foldship_nav';

	public static function register(): void {
		add_shortcode( self::SHORTCODE, array( self::class, 'shortcode' ) );
	}

	/**
	 * @param array<string, mixed>|string $atts
	 */
	public static function shortcode( $atts = array() ): string {
		$atts = shortcode_atts(
			array(
				'root'      => '',
				'depth'     => '0',
				'show_root' => 'yes',
			),
			is_array( $atts ) ? $atts : array(),
			self::SHORTCODE
		);

		$current_id = (int) get_the_ID();
		$root_id    = self::resolve_root( (string) $atts['root'], $current_id );
		if ( $root_id <= 0 ) {
			return '';
		}
		$root = get_post( $root_id );
		if ( ! $root instanceof WP_Post || 'publish' !== $root->post_status ) {
			return '';
		}

		$nodes = self::load_tree( $root_id );
		$depth = max( 0, (int) $atts['depth'] );
		$show  = ! in_array( strtolower( trim( (string) $atts['show_root'] ) ), array( '0', 'false', 'no', 'off' ), true );
		$html  = self::render_tree( $root_id, $current_id, $nodes, $depth, $show );

		if ( '' !== $html ) {
			Frontend::enqueue_base_styles();
		}

		/**
		 * Filters the HTML output of the [foldship_nav] shortcode.
		 *
		 * @param string                $html
		 * @param int                   $root_id
		 * @param int                   $current_id
		 * @param array<string, string> $atts
		 */
		return (string) apply_filters( 'foldship_nav_html', $html, $root_id, $current_id, $atts );
	}

	/**
	 * Renders a navigation tree from preloaded nodes. Pure with respect to queries so unit tests can verify rendering directly.
	 *
	 * @param array<int, array{id: int, title: string, url: string, parent: int}> $nodes Keyed by post ID.
	 */
	public static function render_tree( int $root_id, int $current_id, array $nodes, int $max_depth = 0, bool $show_root = true ): string {
		if ( ! isset( $nodes[ $root_id ] ) ) {
			return '';
		}
		$children = array();
		foreach ( $nodes as $id => $node ) {
			if ( $id !== $root_id && $node['parent'] > 0 && isset( $nodes[ $node['parent'] ] ) ) {
				$children[ $node['parent'] ][] = $id;
			}
		}
		if ( empty( $children[ $root_id ] ) ) {
			return '';
		}

		$ancestors = array();
		$cursor    = $current_id;
		while ( $cursor > 0 && isset( $nodes[ $cursor ] ) && ! isset( $ancestors[ $cursor ] ) ) {
			$ancestors[ $cursor ] = true;
			$cursor               = $nodes[ $cursor ]['parent'];
		}

		$items = self::render_branch( $root_id, $current_id, $nodes, $children, $ancestors, 1, $max_depth );
		if ( '' === $items ) {
			return '';
		}

		$root_title = $nodes[ $root_id ]['title'];
		$header     = '';
		if ( $show_root ) {
			$current = $root_id === $current_id ? ' aria-current="page"' : '';
			$header  = '<div class="notion-kb-nav-root"><a href="' . esc_url( $nodes[ $root_id ]['url'] ) . '"' . $current . '>' . esc_html( $root_title ) . '</a></div>';
		}

		return '<nav class="notion-kb-nav" aria-label="' . esc_attr( $root_title ) . '">' . $header . '<ul class="notion-kb-nav-list">' . $items . '</ul></nav>';
	}

	/**
	 * @param array<int, array{id: int, title: string, url: string, parent: int}> $nodes
	 * @param array<int, array<int, int>>                                         $children
	 * @param array<int, true>                                                    $ancestors
	 */
	private static function render_branch( int $parent_id, int $current_id, array $nodes, array $children, array $ancestors, int $level, int $max_depth ): string {
		if ( $max_depth > 0 && $level > $max_depth ) {
			return '';
		}
		$html = '';
		foreach ( $children[ $parent_id ] ?? array() as $id ) {
			$node       = $nodes[ $id ];
			$is_current = $id === $current_id;
			$link       = '<a href="' . esc_url( $node['url'] ) . '"' . ( $is_current ? ' aria-current="page"' : '' ) . '>' . esc_html( $node['title'] ) . '</a>';
			$sub        = self::render_branch( $id, $current_id, $nodes, $children, $ancestors, $level + 1, $max_depth );
			if ( '' !== $sub ) {
				$open  = isset( $ancestors[ $id ] ) ? ' open' : '';
				$html .= '<li><details class="notion-kb-nav-group"' . $open . '><summary>' . $link . '</summary><ul>' . $sub . '</ul></details></li>';
			} else {
				$html .= '<li>' . $link . '</li>';
			}
		}
		return $html;
	}

	private static function resolve_root( string $root_attr, int $current_id ): int {
		$root_attr = trim( $root_attr );
		if ( '' !== $root_attr ) {
			if ( ctype_digit( $root_attr ) ) {
				return (int) $root_attr;
			}
			$notion_id = Database_Config::parse_id( $root_attr );
			return '' !== $notion_id ? Integrator::get_post_by_notion_id( $notion_id ) : 0;
		}
		if ( $current_id <= 0 || '' === (string) get_post_meta( $current_id, '_notion_page_id', true ) ) {
			return 0;
		}
		$seen   = array();
		$cursor = $current_id;
		while ( ! isset( $seen[ $cursor ] ) ) {
			$seen[ $cursor ] = true;
			$parent          = (int) get_post_meta( $cursor, '_notion_parent_post_id', true );
			if ( $parent <= 0 ) {
				return $cursor;
			}
			$cursor = $parent;
		}
		return $current_id;
	}

	/**
	 * Loads all published posts belonging to the root page's source in one query.
	 *
	 * @return array<int, array{id: int, title: string, url: string, parent: int}>
	 */
	private static function load_tree( int $root_id ): array {
		global $wpdb;
		$source_id = (string) get_post_meta( $root_id, Database_Config::META_DATABASE_ID, true );
		$variants  = Database_Config::id_variants( $source_id );
		if ( $variants ) {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT p.ID, p.post_title, COALESCE(parent.meta_value, 0) AS parent_id
					FROM {$wpdb->posts} p
					INNER JOIN {$wpdb->postmeta} src ON src.post_id = p.ID AND src.meta_key = %s AND src.meta_value IN (" . implode( ',', array_fill( 0, count( $variants ), '%s' ) ) . ")
					LEFT JOIN {$wpdb->postmeta} parent ON parent.post_id = p.ID AND parent.meta_key = '_notion_parent_post_id'
					WHERE p.post_status = 'publish' AND p.post_type NOT IN ('attachment', 'revision', 'nav_menu_item')
					ORDER BY p.menu_order ASC, p.ID ASC",
					...array_merge( array( Database_Config::META_DATABASE_ID ), $variants )
				)
			);
		} else {
			$rows = $wpdb->get_results(
				"SELECT p.ID, p.post_title, CAST(parent.meta_value AS UNSIGNED) AS parent_id
				FROM {$wpdb->posts} p
				INNER JOIN {$wpdb->postmeta} parent ON parent.post_id = p.ID AND parent.meta_key = '_notion_parent_post_id'
				WHERE p.post_status = 'publish' AND p.post_type NOT IN ('attachment', 'revision', 'nav_menu_item')
				ORDER BY p.menu_order ASC, p.ID ASC"
			);
		}

		// The addresses below need the posts, and the categories if they are part of the address.
		_prime_post_caches( array_map( 'intval', array_column( $rows, 'ID' ) ), true, false );

		$nodes = array(
			$root_id => array(
				'id'     => $root_id,
				'title'  => wp_strip_all_tags( get_the_title( $root_id ) ),
				'url'    => (string) get_permalink( $root_id ),
				'parent' => 0,
			),
		);
		foreach ( $rows as $row ) {
			$id           = (int) $row->ID;
			$nodes[ $id ] = array(
				'id'     => $id,
				'title'  => wp_strip_all_tags( (string) $row->post_title ),
				'url'    => (string) get_permalink( $id ),
				'parent' => $id === $root_id ? 0 : (int) $row->parent_id,
			);
		}
		return $nodes;
	}
}
