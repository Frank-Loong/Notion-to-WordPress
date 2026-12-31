<?php
declare(strict_types=1);

namespace NTWP\Framework;

use NTWP\Core\Settings;
use NTWP\Utils\Helper;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Loads translations in the language chosen in the settings, independently of the site language. */
class I18n {

	public static function load(): void {
		$locale = self::locale();
		if ( 'en_US' !== $locale || 'auto' !== Settings::get( 'plugin_language' ) ) {
			unload_textdomain( 'notion-to-wordpress' );
			load_textdomain( 'notion-to-wordpress', self::file( $locale ), $locale );
		}
	}

	/** The language of the texts in this plugin: Chinese, or the English of the source. */
	public static function locale(): string {
		$locale = (string) Settings::get( 'plugin_language' );
		$locale = 'auto' === $locale ? determine_locale() : $locale;
		if ( is_readable( self::file( $locale ) ) ) {
			return $locale;
		}
		return 0 === strpos( $locale, 'zh' ) ? 'zh_CN' : 'en_US';
	}

	private static function file( string $locale ): string {
		return Helper::plugin_path( "languages/notion-to-wordpress-{$locale}.mo" );
	}
}
