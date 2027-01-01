<?php
declare(strict_types=1);

namespace Foldship\Services;

use Foldship\Core\Logger;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The fonts for cover images: Noto Sans, under the SIL Open Font License.
 *
 * The fonts for Chinese alone have 10 MB. So a font is downloaded when it is needed, and then kept.
 */
final class Cover_Font {

	private const SOURCE  = 'https://fonts.gstatic.com/s/';
	private const TIMEOUT = 120;

	/** File, its address at Google Fonts, and its SHA-256. */
	private const FONTS = array(
		'latin'  => array( 'NotoSans-Bold.ttf', 'notosans/v42/o-0mIpQlx3QUlC5A4PNB6Ryti20_6n1iPHjcz6L1SoM-jCpoiyAaBN9d.ttf', '9f0ce911354e554bbac00c399dcea71c785962cebfd86e965656f0bd011dfca9' ),
		'zh'     => array( 'NotoSansSC-Bold.ttf', 'notosanssc/v41/k3kCo84MPvpLmixcA63oeAL7Iqp5IZJF9bmaGzjCnYw.ttf', '0066a522a1ac007c1d72bc4fccb114f80ff7294641c78cead9715bd14d43b9ea' ),
		'zh_TW'  => array( 'NotoSansTC-Bold.ttf', 'notosanstc/v40/-nFuOG829Oofr2wohFbTp9ifNAn722rq0MXz70e1_Co.ttf', '33e8464f3432fd9eba5fa6ff74f5fb9ee612cad703877bd71c36e6f167c0a7e3' ),
		'ja'     => array( 'NotoSansJP-Bold.ttf', 'notosansjp/v57/-F6jfjtqLzI2JPCgQBnw7HFyzSD-AsregP8VFPYk75s.ttf', '59bb5d2915bba3a256950116e7a48a810bd8cde63793d5111b9e5726eec1e799' ),
		'ko'     => array( 'NotoSansKR-Bold.ttf', 'notosanskr/v40/PbyxFmXiEBPT4ITbgNA5Cgms3VYcOA-vvnIzzg01eLQ.ttf', '7c81aeacbc15d1a18de6928dddf66cf272fa1dcc401715cfd8325def9390533f' ),
		'arabic' => array( 'NotoSansArabic-Bold.ttf', 'notosansarabic/v33/nwpxtLGrOAZMl5nJ_wfgRg3DrWFZWsnVBJ_sS6tlqHHFlhQ5l3sQWIHPqzCfL2uvuw.ttf', '195e8d8e1e723630e46c1d19fe7ec118a73e5825baa198737d6a96df8c4063b1' ),
		'hebrew' => array( 'NotoSansHebrew-Bold.ttf', 'notosanshebrew/v50/or3HQ7v33eiDljA1IufXTtVf7V6RvEEdhQlk0LlGxCyaeNKYZC0sqk3xXGiXkI2tog.ttf', '8a65248544dde06765c38908b768b243bfefc0b06e07f88852eb4a2842593a33' ),
		'thai'   => array( 'NotoSansThai-Bold.ttf', 'notosansthai/v29/iJWnBXeUZi_OHPqn4wq6hQ2_hbJ1xyN9wd43SofNWcd1MKVQt_So_9CdU3NqpzE.ttf', 'fd475b89dca5b9b2ad5f294944c6c82a1641c29b0a30bc1b771227250fb826a8' ),
	);

	private const LANGUAGES = array(
		'zh'  => 'zh',
		'ja'  => 'ja',
		'ko'  => 'ko',
		'ar'  => 'arabic',
		'ary' => 'arabic',
		'azb' => 'arabic',
		'fa'  => 'arabic',
		'ur'  => 'arabic',
		'ps'  => 'arabic',
		'he'  => 'hebrew',
		'th'  => 'thai',
	);

	/** Fonts that could not be downloaded in this request. @var array<string, bool> */
	private static array $missing = array();

	/** Name of the font for the language of the site. */
	public static function of_site(): string {
		$locale = get_locale();
		return in_array( $locale, array( 'zh_TW', 'zh_HK' ), true ) ? 'zh_TW' : ( self::LANGUAGES[ explode( '_', $locale )[0] ] ?? 'latin' );
	}

	/** Name of a font that has all letters of a text, or an empty string. */
	public static function of_text( string $text ): string {
		$scripts = array(
			'ja'     => '\p{Hiragana}\p{Katakana}',
			'ko'     => '\p{Hangul}',
			'zh'     => '\p{Han}',
			'arabic' => '\p{Arabic}',
			'hebrew' => '\p{Hebrew}',
			'thai'   => '\p{Thai}',
		);
		foreach ( $scripts as $font => $script ) {
			if ( ! preg_match( "/[$script]/u", $text ) ) {
				continue;
			}
			$also = in_array( $font, array( 'ja', 'ko' ), true ) ? '\p{Han}ー' : '';
			if ( preg_match( "/(?![\p{Latin}{$script}{$also}])\p{L}/u", $text ) ) {
				return '';
			}
			// Chinese and Japanese write some characters in a different way.
			return 'zh' === $font && in_array( self::of_site(), array( 'zh_TW', 'ja' ), true ) ? self::of_site() : $font;
		}
		return preg_match( '/(?![\p{Latin}\p{Cyrillic}\p{Greek}])\p{L}/u', $text ) ? '' : 'latin';
	}

	/** Path of a font, which is downloaded if necessary; empty if that fails. */
	public static function path( string $name ): string {
		if ( ! isset( self::FONTS[ $name ] ) || isset( self::$missing[ $name ] ) ) {
			return '';
		}
		list( $file, $address, $hash ) = self::FONTS[ $name ];
		$path                          = self::folder() . '/' . $file;
		if ( is_file( $path ) ) {
			return $path;
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		$temporary = wp_tempnam( $file );
		$response  = wp_safe_remote_get(
			self::SOURCE . $address,
			array(
				'timeout'  => self::TIMEOUT,
				'stream'   => true,
				'filename' => $temporary,
			)
		);
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- The reason is in the log already.
		$is_stored = ! is_wp_error( $response ) && hash_file( 'sha256', $temporary ) === $hash && wp_mkdir_p( self::folder() ) && @copy( $temporary, $path );
		wp_delete_file( $temporary );
		if ( ! $is_stored ) {
			self::$missing[ $name ] = true;
			Logger::warning_log( sprintf( 'The font for cover images could not be downloaded: %s (%s)', $file, is_wp_error( $response ) ? $response->get_error_message() : wp_remote_retrieve_response_code( $response ) ), 'Media' );
			return '';
		}
		return $path;
	}

	public static function folder(): string {
		return wp_upload_dir( null, false )['basedir'] . '/foldship-fonts';
	}

	public static function delete_all(): void {
		foreach ( self::FONTS as list( $file ) ) {
			if ( is_file( self::folder() . '/' . $file ) ) {
				wp_delete_file( self::folder() . '/' . $file );
			}
		}
		if ( is_dir( self::folder() ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions, WordPress.PHP.NoSilencedErrors.Discouraged -- Stays if something else is in there.
			@rmdir( self::folder() );
		}
	}
}
