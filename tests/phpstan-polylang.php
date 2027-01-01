<?php
// The functions of Polylang that the plugin calls, for PHPStan.

/**
 * @param array<string, mixed> $args
 * @return array<int, object{slug: string, locale: string, name: string}>
 */
function pll_languages_list( $args = array() ) {}

/**
 * @param int    $id
 * @param string $lang
 * @return bool
 */
function pll_set_post_language( $id, $lang ) {}

/**
 * @param int $post_id
 * @return string|false
 */
function pll_get_post_language( $post_id ) {}

/**
 * @param array<string, int> $arr
 * @return array<string, int>
 */
function pll_save_post_translations( $arr ) {}

/**
 * @param int $post_id
 * @return array<string, int>
 */
function pll_get_post_translations( $post_id ) {}

/**
 * @param string $tax
 * @return bool
 */
function pll_is_translated_taxonomy( $tax ) {}

/**
 * @param int $term_id
 * @return array<string, int>
 */
function pll_get_term_translations( $term_id ) {}

/**
 * @param string               $language
 * @param array<string, mixed> $args
 * @return array<string, int|string>|WP_Error
 */
function pll_insert_term( string $term, string $taxonomy, $language, array $args = array() ) {}
