<?php
declare(strict_types=1);

namespace NTWP\Framework;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class i18n {

	private static bool $textdomain_loaded = false;

	public function load_plugin_textdomain(): void {
		if ( self::$textdomain_loaded ) {
			return;
		}
		load_plugin_textdomain(
			'notion-to-wordpress',
			false,
			dirname( dirname( dirname( plugin_basename( __FILE__ ) ) ) ) . '/languages/'
		);
		self::$textdomain_loaded = true;
	}

	public function maybe_override_locale( $locale, $domain ) {
		if ( 'notion-to-wordpress' === $domain ) {
			$target = $this->resolve_locale();
			if ( 'auto' !== $target ) {
				\NTWP\Core\Logger::debug_log( 'Overriding locale to: ' . $target . ' for domain: ' . $domain, 'Notion i18n' );
				return $target;
			}
		}
		return $locale;
	}

	public function force_reload_translations(): void {
		$target = $this->resolve_locale();
		if ( 'auto' === $target ) {
			return;
		}
		unload_textdomain( 'notion-to-wordpress' );
		$plugin_dir  = dirname( dirname( dirname( plugin_basename( __FILE__ ) ) ) );
		$plugin_base = defined( 'WP_PLUGIN_DIR' ) ? (string) constant( 'WP_PLUGIN_DIR' ) . '/' . $plugin_dir : dirname( __DIR__, 2 );
		$mo_file     = $plugin_base . '/languages/notion-to-wordpress-' . $target . '.mo';
		if ( file_exists( $mo_file ) ) {
			load_textdomain( 'notion-to-wordpress', $mo_file );
			\NTWP\Core\Logger::debug_log( 'Force loaded ' . $target . ' translations from: ' . $mo_file, 'Notion i18n' );
		} else {
			\NTWP\Core\Logger::error_log( 'Translation file not found: ' . $mo_file, 'Notion i18n' );
		}
	}

	private function resolve_locale(): string {
		$opts = get_option( 'notion_to_wordpress_options', array() );
		$lang = $opts['plugin_language'] ?? 'auto';
		if ( 'auto' === $lang && ! empty( $opts['force_english_ui'] ) ) {
			return 'en_US';
		}
		return (string) $lang;
	}
}
