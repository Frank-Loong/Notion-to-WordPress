<?php
declare(strict_types=1);

namespace Foldship\Handlers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Gives posts the language that Notion names, and connects translations, through Polylang or WPML. */
final class Post_Languages {

	/** Notion IDs of the translations of a post, separated by commas. */
	private const META_TRANSLATIONS = '_notion_translations';

	/** Name of the active plugin, or nothing. */
	public static function plugin(): string {
		if ( function_exists( 'pll_set_post_language' ) && function_exists( 'pll_save_post_translations' ) ) {
			return 'Polylang';
		}
		return defined( 'ICL_SITEPRESS_VERSION' ) ? 'WPML' : '';
	}

	/**
	 * Code of a language of this site by its code, locale or name, such as "fr", "fr_FR", "French" or "Français".
	 */
	public static function find( string $value ): string {
		$value = self::normalize( $value );
		foreach ( '' === $value ? array() : self::languages() as $code => $names ) {
			if ( in_array( $value, array_map( array( self::class, 'normalize' ), $names ), true ) ) {
				return (string) $code;
			}
		}
		return '';
	}

	private static function normalize( string $name ): string {
		return str_replace( '-', '_', mb_strtolower( trim( $name ) ) );
	}

	/** @return array<string, array<int, string>> Names by code. */
	private static function languages(): array {
		$languages = array();
		if ( 'Polylang' === self::plugin() ) {
			foreach ( pll_languages_list( array( 'fields' => '' ) ) as $language ) {
				$languages[ $language->slug ] = array( $language->slug, $language->locale, $language->name );
			}
		} elseif ( 'WPML' === self::plugin() ) {
			foreach ( (array) apply_filters( 'wpml_active_languages', array(), array( 'skip_missing' => 0 ) ) as $code => $language ) {
				$languages[ $code ] = array( (string) $code, $language['default_locale'] ?? '', $language['native_name'] ?? '', $language['translated_name'] ?? '' );
			}
		}
		foreach ( $languages as $code => $names ) {
			// "English" in an English or a Chinese workspace, whatever the language of this site is.
			if ( class_exists( 'Locale' ) ) {
				foreach ( array( 'en', 'zh', $names[1] ) as $reader ) {
					$languages[ $code ][] = (string) \Locale::getDisplayLanguage( $names[1], $reader );
				}
			}
		}
		return $languages;
	}

	/** Code of the language of a post, or nothing. */
	public static function of( int $post_id ): string {
		if ( 'Polylang' === self::plugin() ) {
			return (string) pll_get_post_language( $post_id );
		}
		if ( 'WPML' === self::plugin() ) {
			return (string) ( ( (array) apply_filters( 'wpml_post_language_details', null, $post_id ) )['language_code'] ?? '' );
		}
		return '';
	}

	/**
	 * Without a language in Notion, a subpage gets that of its parent, and others keep theirs.
	 *
	 * @param array<string, mixed> $metadata See Metadata_Extractor.
	 */
	public static function apply( int $post_id, array $metadata, int $parent_id ): void {
		if ( '' === self::plugin() ) {
			return;
		}
		$language = self::find( (string) ( $metadata['language'] ?? '' ) );
		$language = '' === $language && $parent_id > 0 ? self::of( $parent_id ) : $language;
		if ( '' !== $language && self::of( $post_id ) !== $language ) {
			self::connect( array( $language => $post_id ) );
		}
		if ( isset( $metadata['translations'] ) ) {
			$ids = implode( ',', $metadata['translations'] );
			if ( '' === $ids && '' !== get_post_meta( $post_id, self::META_TRANSLATIONS, true ) ) {
				self::connect( array( self::of( $post_id ) => $post_id ) );
			}
			Field_Writer::write_meta( $post_id, self::META_TRANSLATIONS, $ids );
		}
	}

	/**
	 * With Polylang, categories and tags have a language, too. This finds or creates the one in the language of the post.
	 *
	 * @param int $parent_id Term that contains it, or 0 for a term anywhere.
	 * @return int 0 if the name of the term is enough to find it.
	 */
	public static function term_id( string $name, string $taxonomy, int $post_id, int $parent_id = 0 ): int {
		if ( 'Polylang' !== self::plugin() || ! function_exists( 'pll_insert_term' ) || ! pll_is_translated_taxonomy( $taxonomy ) ) {
			return 0;
		}
		$language = self::of( $post_id );
		if ( '' === $language ) {
			return 0;
		}
		$others  = array();
		$parents = $parent_id > 0 ? pll_get_term_translations( $parent_id ) : array();
		$terms   = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'name'       => $name,
				'hide_empty' => false,
				'lang'       => '',
			)
		);
		foreach ( is_array( $terms ) ? $terms : array() as $term ) {
			if ( 0 === $parent_id || in_array( $term->parent, $parents, true ) ) {
				$others += pll_get_term_translations( $term->term_id );
			}
		}
		if ( isset( $others[ $language ] ) ) {
			return (int) $others[ $language ];
		}
		$term = self::with_counts(
			static fn() => pll_insert_term(
				wp_slash( $name ),
				$taxonomy,
				$language,
				array(
					'parent'       => $parent_id,
					'translations' => $others,
				)
			)
		);
		return is_array( $term ) ? (int) $term['term_id'] : 0;
	}

	/** Connect the translations of all posts. Runs after an import, because the last one of them may have just arrived. */
	public static function connect_translations(): void {
		global $wpdb;
		if ( '' === self::plugin() ) {
			return;
		}
		$groups = array();
		$places = array(); // Index of the group by post ID.
		foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s ORDER BY post_id", self::META_TRANSLATIONS ) ) as $index => $row ) {
			$group = array_filter( array_merge( array( (int) $row->post_id ), array_map( array( Integrator::class, 'get_post_by_notion_id' ), explode( ',', $row->meta_value ) ) ) );
			// Posts that share a translation belong together.
			foreach ( array_unique( array_values( array_intersect_key( $places, array_flip( $group ) ) ) ) as $other ) {
				$group = array_merge( $groups[ $other ], $group );
				unset( $groups[ $other ] );
			}
			$groups[ $index ] = array_unique( $group );
			foreach ( $groups[ $index ] as $post_id ) {
				$places[ $post_id ] = $index;
			}
		}
		_prime_post_caches( array_keys( $places ), true, false );
		foreach ( $groups as $group ) {
			$posts = array();
			foreach ( $group as $post_id ) {
				$language = self::of( $post_id );
				// Only one post per language can be connected.
				if ( '' !== $language && 'trash' !== get_post_status( $post_id ) ) {
					$posts += array( $language => $post_id );
				}
			}
			if ( count( $posts ) > 1 && ! self::are_connected( $posts ) ) {
				self::connect( $posts );
			}
		}
	}

	/** @param array<string, int> $posts */
	private static function are_connected( array $posts ): bool {
		if ( 'Polylang' === self::plugin() ) {
			$connected = pll_get_post_translations( (int) reset( $posts ) );
			ksort( $connected );
			ksort( $posts );
			return $connected === $posts;
		}
		return 1 === count( array_unique( array_map( array( self::class, 'wpml_group' ), $posts ) ) );
	}

	/**
	 * Make these posts the translations of each other, and of no others.
	 *
	 * @param array<string, int> $posts Post ID by language.
	 */
	private static function connect( array $posts ): void {
		if ( 'Polylang' === self::plugin() ) {
			foreach ( $posts as $language => $post_id ) {
				pll_set_post_language( $post_id, $language );
			}
			self::with_counts( static fn() => pll_save_post_translations( $posts ) );
			return;
		}
		$original = (string) array_key_first( $posts );
		$group    = count( $posts ) > 1 ? self::wpml_group( $posts[ $original ] ) : false;
		foreach ( $posts as $language => $post_id ) {
			do_action(
				'wpml_set_element_language_details',
				array(
					'element_id'           => $post_id,
					'element_type'         => 'post_' . get_post_type( $post_id ),
					'trid'                 => $group,
					'language_code'        => $language,
					'source_language_code' => $language === $original ? null : $original,
				)
			);
		}
	}

	/**
	 * A sync counts the posts of each category at its end. Polylang needs the numbers at once:
	 * it deletes a group of translations that seems to be empty.
	 *
	 * @return mixed
	 */
	private static function with_counts( callable $save ) {
		$is_deferred = wp_defer_term_counting();
		wp_defer_term_counting( false );
		try {
			return $save();
		} finally {
			wp_defer_term_counting( $is_deferred );
		}
	}

	/** @return int|false Number that WPML gives to posts that are translations of each other. */
	private static function wpml_group( int $post_id ) {
		$group = apply_filters( 'wpml_element_trid', null, $post_id, 'post_' . get_post_type( $post_id ) );
		return $group ? (int) $group : false;
	}
}
