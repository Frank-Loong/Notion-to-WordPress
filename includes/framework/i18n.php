<?php
declare(strict_types=1);

namespace NTWP\Framework;

use NTWP\Utils\Helper;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Loads translations in the language chosen in the settings, independently of the site language. */
class i18n {

	public static function load(): void {
		$locale = self::locale();
		unload_textdomain( 'notion-to-wordpress' );
		load_textdomain( 'notion-to-wordpress', Helper::plugin_path( "languages/notion-to-wordpress-{$locale}.mo" ), $locale );
	}

	/** The source texts are Chinese, so languages without a translation get the English one. */
	public static function locale(): string {
		$options = get_option( 'notion_to_wordpress_options', array() );
		$locale  = (string) ( $options['plugin_language'] ?? 'auto' );
		$locale  = 'auto' === $locale || '' === $locale ? determine_locale() : $locale;
		if ( is_readable( Helper::plugin_path( "languages/notion-to-wordpress-{$locale}.mo" ) ) ) {
			return $locale;
		}
		return 0 === strpos( $locale, 'zh' ) ? 'zh_CN' : 'en_US';
	}
}
