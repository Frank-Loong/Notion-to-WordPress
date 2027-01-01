<?php
declare(strict_types=1);

use Foldship\Framework\I18n;
use PHPUnit\Framework\TestCase;

/** Every language of the settings has a complete translation. */
final class TranslationsTest extends TestCase {

	private const FOLDER = __DIR__ . '/../../languages/';

	/** @return array<string, array{string}> */
	public static function locales(): array {
		$locales = array_diff( array_keys( I18n::LANGUAGES ), array( 'en_US' ) );
		return array_combine( $locales, array_map( static fn( string $locale ): array => array( $locale ), $locales ) );
	}

	/** @dataProvider locales */
	public function test_translation_is_complete( string $locale ): void {
		$texts = self::read( self::FOLDER . "foldship-$locale.mo" );
		unset( $texts[''] );
		// Only the header has an empty msgid without a continuation line.
		$expected = preg_match_all( '/^msgid "/m', (string) file_get_contents( self::FOLDER . 'foldship.pot' ) ) - 1;
		self::assertCount( $expected, $texts, 'Run scripts/i18n.sh, and translate the empty entries.' );
		foreach ( $texts as $text => $translation ) {
			self::assertSame( self::placeholders( (string) $text ), self::placeholders( $translation ), (string) $text );
		}
	}

	public function test_every_translation_can_be_chosen(): void {
		$files = array_map( static fn( string $file ): string => substr( basename( $file, '.po' ), 9 ), (array) glob( self::FOLDER . '*.po' ) );
		self::assertSame( array(), array_diff( $files, array_keys( I18n::LANGUAGES ) ), 'Add the language to I18n::LANGUAGES.' );
	}

	public function test_the_closest_language_is_used(): void {
		$expected = array(
			'es_MX'        => 'es_ES',
			'pt_PT'        => 'pt_BR',
			'de_DE_formal' => 'de_DE',
			'zh_HK'        => 'zh_TW',
			'zh_SG'        => 'zh_CN',
			'vi'           => 'vi',
			'en_GB'        => 'en_US',
			'sv_SE'        => 'en_US',
		);
		foreach ( $expected as $locale => $closest ) {
			self::assertSame( $closest, I18n::closest( $locale ), $locale );
		}
	}

	/** @return list<string> */
	private static function placeholders( string $text ): array {
		preg_match_all( '/%(?:\d\$)?[sd]/', $text, $matches );
		sort( $matches[0] );
		return $matches[0];
	}

	/**
	 * The texts of a compiled translation.
	 *
	 * @return array<string, string>
	 */
	private static function read( string $file ): array {
		$data   = (string) file_get_contents( $file );
		$header = (array) unpack( 'Vmagic/Vrevision/Vcount/Voriginals/Vtranslations', $data );
		$string = static function ( int $table, int $index ) use ( $data ): string {
			$place = (array) unpack( 'Vlength/Voffset', $data, $table + 8 * $index );
			return substr( $data, $place['offset'], $place['length'] );
		};
		$texts  = array();
		for ( $index = 0; $index < $header['count']; $index++ ) {
			$texts[ $string( $header['originals'], $index ) ] = $string( $header['translations'], $index );
		}
		return $texts;
	}
}
