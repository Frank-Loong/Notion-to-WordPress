<?php
declare(strict_types=1);

namespace Foldship\Framework;

use Foldship\Core\Settings;
use Foldship\Utils\Helper;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shows imported content to visitors.
 *
 * Everything is loaded only where the content needs it: styles for imported
 * pages, KaTeX for formulas, Mermaid for diagrams, Prism for source code, and
 * a small script for tabs, calendars and links into folded content.
 */
class Frontend {

	/** The files in assets/vendor, copied by scripts/vendor.js. */
	private const VERSIONS = array(
		'katex'   => '0.19.6',
		'mermaid' => '11.17.2',
	);

	// github:start
	private const CDN_URLS = array(
		'jsdelivr' => 'https://cdn.jsdelivr.net/npm/%s@%s/dist/',
		'unpkg'    => 'https://unpkg.com/%s@%s/dist/',
		'cdnjs'    => 'https://cdnjs.cloudflare.com/ajax/libs/%s/%s/',
	);
	// github:end

	public static function register(): void {
		add_action( 'wp_enqueue_scripts', array( self::class, 'enqueue_for_main_query' ) );
		add_filter( 'the_content', array( self::class, 'prepare_content' ), 1 );
	}

	/** Classic themes print the head before the content, so look at the posts the page is about to show. */
	public static function enqueue_for_main_query(): void {
		global $wp_query;
		foreach ( $wp_query->posts ?? array() as $post ) {
			if ( ! $post instanceof \WP_Post ) {
				continue;
			}
			if ( has_shortcode( $post->post_content, Placed_Databases::SHORTCODE ) ) {
				self::enqueue_styles( 'notion-database' );
			}
			if ( ! self::is_notion_content( $post->post_content ) ) {
				continue;
			}
			if ( is_singular() ) {
				self::enqueue_for_content( $post->post_content );
			} else {
				// Most lists only show excerpts. Scripts follow if this one shows more, see prepare_content().
				self::enqueue_styles( $post->post_content );
			}
		}
	}

	/** Content that a shortcode adds. Loads what it needs. */
	public static function prepare_fragment( string $html ): string {
		self::enqueue_for_content( $html );
		return self::adapt_foreign_images( $html );
	}

	/** @param mixed $content */
	public static function prepare_content( $content ): string {
		$content = (string) $content;
		if ( ! self::is_notion_content( $content ) ) {
			return $content;
		}
		if ( doing_filter( 'get_the_excerpt' ) ) {
			return self::readable_text( $content );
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
		return self::fill_breadcrumbs( self::adapt_foreign_images( $content ) );
	}

	/**
	 * Many websites refuse to show their images elsewhere, unless the browser keeps the referrer to itself.
	 * WordPress only delays images whose size it knows.
	 */
	private static function adapt_foreign_images( string $content ): string {
		$own = explode( '/', wp_get_upload_dir()['baseurl'] )[2] ?? '';
		return preg_replace_callback(
			'/<img\b[^>]* src="(?:https?:)?\/\/([^\/"]+)[^>]*>/',
			static function ( array $image ) use ( $own ): string {
				// Stored images can have an address on a CDN, and OpenStreetMap wants to know who uses its tiles.
				if ( $own === $image[1] || preg_match( '/ class="[^"]*\b(?:wp-image-|notion-map-tile)/', $image[0] ) ) {
					return $image[0];
				}
				$attributes = ( strpos( $image[0], ' loading=' ) ? '' : ' loading="lazy"' ) . ( strpos( $image[0], ' referrerpolicy=' ) ? '' : ' referrerpolicy="no-referrer"' );
				return '<img' . $attributes . substr( $image[0], 4 );
			},
			$content
		) ?? $content;
	}

	/** An automatic excerpt loses all tags, so leave out what makes no sense without them. */
	private static function readable_text( string $content ): string {
		return preg_replace( '#<(nav|pre|table)\b.*?</\1>|<div\b[^>]*\bnotion-equation-block\b[^>]*>[^<]*</div>#s', '', $content ) ?? $content;
	}

	private static function is_notion_content( string $content ): bool {
		return false !== strpos( $content, 'id="notion-block-' ) || false !== strpos( $content, 'class="notion-' );
	}

	private static function enqueue_for_content( string $content ): void {
		self::enqueue_styles( $content );
		if ( ( false !== strpos( $content, 'notion-database' ) || preg_match( '/<details|class="[^"]*notion-(?:tabs|calendar|heading_)|#notion-block-/', $content ) ) && ! wp_script_is( 'foldship-content' ) ) {
			self::enqueue_inline_script(
				'foldship-content',
				'js/content.js',
				'foldshipContent',
				array(
					'previous' => __( 'Previous month', 'foldship' ),
					'next'     => __( 'Next month', 'foldship' ),
					'search'   => __( 'Search', 'foldship' ),
					'more'     => __( 'Show more', 'foldship' ),
					'none'     => __( 'No entries', 'foldship' ),
				)
			);
		}

		/**
		 * Return false to leave source code as plain text, for example because another plugin highlights it.
		 *
		 * @param bool $highlight
		 */
		if ( false !== strpos( $content, '<code class="language-' ) && ! wp_script_is( 'foldship-code' ) && apply_filters( 'foldship_highlight_code', true ) ) {
			$file = 'assets/dist/js/code.js';
			self::enqueue_script( 'foldship-code', add_query_arg( 'ver', Helper::asset_version( $file, FOLDSHIP_VERSION ), Helper::plugin_url( $file ) ) );
			wp_localize_script(
				'foldship-code',
				'foldshipCode',
				array(
					'copy'   => __( 'Copy', 'foldship' ),
					'copied' => __( 'Copied', 'foldship' ),
				)
			);
		}

		/**
		 * Return false to leave formulas and diagrams as text, for example because the theme renders them.
		 *
		 * @param bool $load
		 */
		if ( ! apply_filters( 'foldship_load_math_assets', true ) ) {
			return;
		}
		$formulas = false !== strpos( $content, 'notion-equation' );
		if ( $formulas ) {
			wp_enqueue_style( 'foldship-katex', self::library_url( 'katex', 'katex.min.css' ), array(), null ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- Its address names its version.
			self::enqueue_script( 'foldship-katex', self::library_url( 'katex', 'katex.min.js' ) );
			if ( preg_match( '/\\\\(?:ce|pu)\b/', $content ) ) {
				self::enqueue_script( 'foldship-mhchem', self::library_url( 'katex', 'contrib/mhchem.min.js' ), array( 'foldship-katex' ) );
			}
		}
		if ( ( $formulas || preg_match( '/<pre[^>]* class="[^"]*\bmermaid\b/', $content ) ) && ! wp_script_is( 'foldship-render' ) ) {
			$data = array(
				'mermaid'      => array_values( array_unique( array( self::library_url( 'mermaid', 'mermaid.min.js' ), self::local_url( 'mermaid', 'mermaid.min.js' ) ) ) ),
				'katex'        => self::local_url( 'katex', 'katex.min.js' ),
				'mhchem'       => self::local_url( 'katex', 'mhchem.min.js' ),
				'styles'       => self::local_url( 'katex', 'katex.min.css' ),
				'formulaError' => __( 'This formula could not be rendered. Its source is shown.', 'foldship' ),
				'diagramError' => __( 'This diagram could not be rendered', 'foldship' ),
			);
			self::enqueue_inline_script( 'foldship-render', 'js/katex-mermaid.js', 'foldshipRender', $data );
		}
	}

	/** Loads base frontend styles for standalone shortcodes such as [foldship_nav]. */
	public static function enqueue_base_styles(): void {
		self::enqueue_style( 'foldship-content', 'css/frontend.css' );
	}

	private static function enqueue_styles( string $content ): void {
		self::enqueue_base_styles();
		if ( false !== strpos( $content, 'notion-database' ) ) {
			self::enqueue_style( 'foldship-database', 'css/database.css' );
		}
	}

	private static function enqueue_style( string $handle, string $file ): void {
		if ( ! wp_style_is( $handle ) ) {
			wp_register_style( $handle, false, array(), FOLDSHIP_VERSION );
			wp_enqueue_style( $handle );
			wp_add_inline_style( $handle, Helper::asset( $file ) );
		}
	}

	/**
	 * A small script becomes part of the page.
	 *
	 * @param array<string, mixed> $data What the script finds in window.$name.
	 */
	private static function enqueue_inline_script( string $handle, string $file, string $name, array $data ): void {
		wp_register_script( $handle, false, array(), FOLDSHIP_VERSION, true );
		wp_enqueue_script( $handle );
		wp_add_inline_script( $handle, 'window.' . $name . ' = ' . wp_json_encode( $data ) . ';', 'before' );
		wp_add_inline_script( $handle, Helper::asset( $file ) );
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
		// github:start
		$settings = Settings::all();
		if ( $settings['enable_cdn'] ) {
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
		// github:end
		return self::local_url( $library, $file );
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
