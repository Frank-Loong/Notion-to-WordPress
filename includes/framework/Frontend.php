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

	/** The files in assets/vendor, copied by scripts/vendor.js. */
	private const VERSIONS = array(
		'katex'   => '0.19.1',
		'mermaid' => '11.17.2',
	);

	private const CDN_URLS = array(
		'jsdelivr' => 'https://cdn.jsdelivr.net/npm/%s@%s/dist/',
		'unpkg'    => 'https://unpkg.com/%s@%s/dist/',
		'cdnjs'    => 'https://cdnjs.cloudflare.com/ajax/libs/%s/%s/',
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
		$formulas = false !== strpos( $content, 'notion-equation' );
		if ( $formulas ) {
			wp_enqueue_style( 'ntwp-katex', self::library_url( 'katex', 'katex.min.css' ), array(), null ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- Its address names its version.
			self::enqueue_script( 'ntwp-katex', self::library_url( 'katex', 'katex.min.js' ) );
			if ( preg_match( '/\\\\(?:ce|pu)\b/', $content ) ) {
				self::enqueue_script( 'ntwp-mhchem', self::library_url( 'katex', 'contrib/mhchem.min.js' ), array( 'ntwp-katex' ) );
			}
		}
		if ( ( $formulas || preg_match( '/<pre[^>]* class="[^"]*\bmermaid\b/', $content ) ) && ! wp_script_is( 'ntwp-render' ) ) {
			$script = 'assets/dist/js/katex-mermaid.js';
			self::enqueue_script( 'ntwp-render', add_query_arg( 'ver', Helper::asset_version( $script, $version ), Helper::plugin_url( $script ) ) );
			wp_localize_script(
				'ntwp-render',
				'ntwpRender',
				array(
					'mermaid'      => array_values( array_unique( array( self::library_url( 'mermaid', 'mermaid.min.js' ), self::local_url( 'mermaid', 'mermaid.min.js' ) ) ) ),
					'katex'        => self::local_url( 'katex', 'katex.min.js' ),
					'mhchem'       => self::local_url( 'katex', 'mhchem.min.js' ),
					'styles'       => self::local_url( 'katex', 'katex.min.css' ),
					'formulaError' => __( '公式暂时无法渲染，已保留原始表达式', 'notion-to-wordpress' ),
					'diagramError' => __( '图表渲染错误', 'notion-to-wordpress' ),
				)
			);
		}
	}

	/** @param array<int, string> $dependencies */
	private static function enqueue_script( string $handle, string $url, array $dependencies = array() ): void {
		wp_enqueue_script(
			$handle,
			$url,
			$dependencies,
			null, // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- Every address names its version.
			array(
				'strategy'  => 'defer',
				'in_footer' => true,
			)
		);
	}

	private static function local_url( string $library, string $file ): string {
		return add_query_arg( 'ver', self::VERSIONS[ $library ], Helper::plugin_url( 'assets/vendor/' . $library . '/' . basename( $file ) ) );
	}

	/** Address on the chosen CDN, or on this site when none is used. */
	private static function library_url( string $library, string $file ): string {
		$settings = Settings::all();
		if ( ! $settings['enable_cdn'] ) {
			return self::local_url( $library, $file );
		}
		$provider = (string) $settings['cdn_provider'];
		$custom   = untrailingslashit( (string) $settings['custom_cdn_url'] );
		$base     = self::CDN_URLS[ $provider ] ?? self::CDN_URLS['jsdelivr'];
		if ( 'custom' === $provider && '' !== $custom ) {
			// Mirrors of jsDelivr use the same paths.
			$base = str_replace( 'https://cdn.jsdelivr.net', $custom, $base );
		}
		$name = 'cdnjs' === $provider && 'katex' === $library ? 'KaTeX' : $library;
		return sprintf( $base, $name, self::VERSIONS[ $library ] ) . $file;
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
