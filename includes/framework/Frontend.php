<?php
declare(strict_types=1);

namespace NTWP\Framework;

use NTWP\Core\Settings;
use NTWP\Utils\Helper;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shows imported content to visitors.
 *
 * Every file is loaded only where the content needs it: styles for imported
 * pages, KaTeX for formulas, Mermaid for diagrams.
 */
class Frontend {

	private const KATEX_VERSION   = '0.16.22';
	private const MERMAID_VERSION = '11.8.0';

	private const CDN_URLS = array(
		'jsdelivr' => array(
			'katex'   => 'https://cdn.jsdelivr.net/npm/katex@' . self::KATEX_VERSION . '/dist/',
			'mermaid' => 'https://cdn.jsdelivr.net/npm/mermaid@' . self::MERMAID_VERSION . '/dist/',
		),
		'unpkg'    => array(
			'katex'   => 'https://unpkg.com/katex@' . self::KATEX_VERSION . '/dist/',
			'mermaid' => 'https://unpkg.com/mermaid@' . self::MERMAID_VERSION . '/dist/',
		),
		'cdnjs'    => array(
			'katex'   => 'https://cdnjs.cloudflare.com/ajax/libs/KaTeX/' . self::KATEX_VERSION . '/',
			'mermaid' => 'https://cdnjs.cloudflare.com/ajax/libs/mermaid/' . self::MERMAID_VERSION . '/',
		),
	);

	public static function register(): void {
		add_action( 'wp_enqueue_scripts', array( self::class, 'enqueue_for_main_query' ) );
		add_filter( 'the_content', array( self::class, 'prepare_content' ), 1 );
	}

	/** Classic themes print the head before the content, so look at the posts the page is about to show. */
	public static function enqueue_for_main_query(): void {
		global $wp_query;
		foreach ( $wp_query->posts ?? array() as $post ) {
			if ( $post instanceof \WP_Post ) {
				self::enqueue_for_content( $post->post_content );
			}
		}
	}

	/** @param mixed $content */
	public static function prepare_content( $content ): string {
		$content = (string) $content;
		if ( ! self::is_notion_content( $content ) ) {
			return $content;
		}
		self::enqueue_for_content( $content );

		// The markup is complete. wpautop() would add paragraphs around inline formulas and media.
		$priority = has_filter( 'the_content', 'wpautop' );
		if ( is_int( $priority ) ) {
			remove_filter( 'the_content', 'wpautop', $priority );
			$restore = static function ( $value ) use ( &$restore, $priority ) {
				remove_filter( 'the_content', $restore, PHP_INT_MAX );
				add_filter( 'the_content', 'wpautop', $priority );
				return $value;
			};
			add_filter( 'the_content', $restore, PHP_INT_MAX );
		}
		return self::fill_breadcrumbs( $content );
	}

	private static function is_notion_content( string $content ): bool {
		return false !== strpos( $content, 'id="notion-block-' ) || false !== strpos( $content, 'class="notion-' );
	}

	private static function enqueue_for_content( string $content ): void {
		if ( ! self::is_notion_content( $content ) ) {
			return;
		}
		$version = NOTION_TO_WORDPRESS_VERSION;
		wp_enqueue_style( 'ntwp-content', Helper::plugin_url( 'assets/dist/css/frontend.css' ), array(), Helper::asset_version( 'assets/dist/css/frontend.css', $version ) );

		/**
		 * Return false to leave formulas and diagrams as text, for example because the theme renders them.
		 *
		 * @param bool $load
		 */
		if ( ! apply_filters( 'notion_to_wordpress_load_math_assets', true ) ) {
			return;
		}
		$libraries = array();
		if ( false !== strpos( $content, 'notion-equation' ) ) {
			wp_enqueue_style( 'ntwp-katex', self::library_url( 'katex', 'katex.min.css' ), array(), self::KATEX_VERSION );
			self::register_library( 'ntwp-katex', 'katex', 'katex.min.js', array(), self::KATEX_VERSION );
			$libraries[] = 'ntwp-katex';
			if ( preg_match( '/\\\\(?:ce|pu)\b/', $content ) ) {
				self::register_library( 'ntwp-mhchem', 'katex', 'contrib/mhchem.min.js', array( 'ntwp-katex' ), self::KATEX_VERSION );
				$libraries[] = 'ntwp-mhchem';
			}
		}
		if ( preg_match( '/<pre[^>]* class="[^"]*\bmermaid\b/', $content ) ) {
			self::register_library( 'ntwp-mermaid', 'mermaid', 'mermaid.min.js', array(), self::MERMAID_VERSION );
			$libraries[] = 'ntwp-mermaid';
		}
		if ( $libraries ) {
			array_map( 'wp_enqueue_script', $libraries );
			wp_enqueue_script(
				'ntwp-render',
				Helper::plugin_url( 'assets/dist/js/katex-mermaid.js' ),
				array(),
				Helper::asset_version( 'assets/dist/js/katex-mermaid.js', $version ),
				array(
					'strategy'  => 'defer',
					'in_footer' => true,
				)
			);
		}
	}

	/** @param array<int, string> $dependencies */
	private static function register_library( string $handle, string $library, string $file, array $dependencies, string $version ): void {
		$url = self::library_url( $library, $file );
		if ( wp_script_is( $handle, 'registered' ) || ! wp_register_script(
			$handle,
			$url,
			$dependencies,
			$version,
			array(
				'strategy'  => 'defer',
				'in_footer' => true,
			)
		) ) {
			return;
		}
		$local = self::local_url( $library, $file );
		if ( $url !== $local ) {
			// When the CDN is blocked, the renderer loads the copy that ships with the plugin.
			wp_localize_script( $handle, str_replace( '-', '_', $handle ) . '_fallback', array( 'url' => $local ) );
		}
	}

	private static function local_url( string $library, string $file ): string {
		return Helper::plugin_url( 'assets/vendor/' . $library . '/' . basename( $file ) );
	}

	private static function library_url( string $library, string $file ): string {
		$settings = Settings::all();
		if ( ! $settings['enable_cdn'] ) {
			return self::local_url( $library, $file );
		}
		$provider = (string) $settings['cdn_provider'];
		$custom   = untrailingslashit( (string) $settings['custom_cdn_url'] );
		if ( 'custom' === $provider && '' !== $custom ) {
			// Mirrors of jsDelivr use the same paths.
			return str_replace( 'https://cdn.jsdelivr.net', $custom, self::CDN_URLS['jsdelivr'][ $library ] ) . $file;
		}
		return ( self::CDN_URLS[ $provider ] ?? self::CDN_URLS['jsdelivr'] )[ $library ] . $file;
	}

	/** Breadcrumb blocks show the parent pages as they are now, not as they were when imported. */
	private static function fill_breadcrumbs( string $content ): string {
		if ( false === strpos( $content, 'notion-breadcrumb' ) ) {
			return $content;
		}
		$items   = array();
		$post_id = (int) get_the_ID();
		while ( $post_id > 0 && ! isset( $items[ $post_id ] ) ) {
			$title             = esc_html( wp_strip_all_tags( get_the_title( $post_id ) ) );
			$items[ $post_id ] = $items ? '<a href="' . esc_url( (string) get_permalink( $post_id ) ) . '">' . $title . '</a>' : '<span aria-current="page">' . $title . '</span>';
			$post_id           = (int) get_post_meta( $post_id, '_notion_parent_post_id', true );
		}
		$trail = implode( '<span class="notion-breadcrumb-separator" aria-hidden="true">/</span>', array_reverse( $items ) );
		return preg_replace_callback( '#(<nav[^>]*\bnotion-breadcrumb\b[^>]*>)\s*</nav>#', static fn( array $matches ): string => $matches[1] . $trail . '</nav>', $content ) ?? $content;
	}
}
