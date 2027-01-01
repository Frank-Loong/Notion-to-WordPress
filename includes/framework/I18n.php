<?php
declare(strict_types=1);

namespace Foldship\Framework;

use Foldship\Core\Settings;
use Foldship\Utils\Helper;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Loads translations in the language chosen in the settings, independently of the site language. */
class I18n {

	/** Every language of the plugin by its own name. The others have a file in the folder "languages". */
	public const LANGUAGES = array(
		'id_ID' => 'Bahasa Indonesia',
		'jv_ID' => 'Basa Jawa',
		'de_DE' => 'Deutsch',
		'en_US' => 'English',
		'es_ES' => 'Español',
		'fr_FR' => 'Français',
		'it_IT' => 'Italiano',
		'nl_NL' => 'Nederlands',
		'pl_PL' => 'Polski',
		'pt_BR' => 'Português',
		'vi'    => 'Tiếng Việt',
		'tr_TR' => 'Türkçe',
		'ru_RU' => 'Русский',
		'he_IL' => 'עברית',
		'ar'    => 'العربية',
		'ur'    => 'اردو',
		'fa_IR' => 'فارسی',
		'hi_IN' => 'हिन्दी',
		'bn_BD' => 'বাংলা',
		'th'    => 'ไทย',
		'ja'    => '日本語',
		'zh_CN' => '简体中文',
		'zh_TW' => '繁體中文',
		'ko_KR' => '한국어',
	);

	private const RIGHT_TO_LEFT = array( 'ar', 'fa_IR', 'he_IL', 'ur' );

	/**
	 * WordPress looks for texts only in its current language, and every plugin that loads its own texts sets that.
	 * So the chosen file is loaded in place of the one for the current language.
	 */
	public static function load(): void {
		$locale = self::locale();
		if ( 'en_US' === $locale && 'auto' === Settings::get( 'plugin_language' ) ) {
			return;
		}
		unload_textdomain( 'foldship' );
		if ( 'en_US' === $locale ) {
			// Otherwise WordPress loads the texts in the language of the site.
			$GLOBALS['l10n']['foldship'] = new \NOOP_Translations(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Only the entry of this plugin.
			return;
		}
		load_textdomain( 'foldship', Helper::plugin_path( "languages/foldship-{$locale}.mo" ), determine_locale() );
	}

	/** The language of the texts in this plugin. */
	public static function locale(): string {
		$locale = (string) Settings::get( 'plugin_language' );
		return self::closest( 'auto' === $locale ? determine_locale() : $locale );
	}

	/** A regional variant gets the language that is there, for example es_MX gets es_ES. */
	public static function closest( string $locale ): string {
		if ( isset( self::LANGUAGES[ $locale ] ) ) {
			return $locale;
		}
		if ( in_array( $locale, array( 'zh_HK', 'zh_MO' ), true ) ) {
			return 'zh_TW';
		}
		foreach ( array_keys( self::LANGUAGES ) as $known ) {
			if ( strtok( $known, '_' ) === strtok( $locale, '_' ) ) {
				return $known;
			}
		}
		return 'en_US';
	}

	/** Direction of the texts, as in the HTML attribute "dir". */
	public static function direction(): string {
		return in_array( self::locale(), self::RIGHT_TO_LEFT, true ) ? 'rtl' : 'ltr';
	}
}
