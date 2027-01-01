<?php
declare(strict_types=1);

namespace Foldship\Utils;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Puts Arabic and Hebrew text into the order and the shapes in which GD draws it: one character after the other, from the left. */
final class Rtl_Text {

	private const RTL = '(?:(?![۰-۹])[\p{Arabic}\p{Hebrew}])';
	private const LTR = '(?:(?![\p{Arabic}\p{Hebrew}])[\p{L}\p{N}]|[۰-۹])';

	/** Letters that join the next one: Unicode has their isolated, final, initial and medial shape in this order, starting here. */
	private const JOINING = array(
		'ئ' => 0xFE89,
		'ب' => 0xFE8F,
		'ت' => 0xFE95,
		'ث' => 0xFE99,
		'ج' => 0xFE9D,
		'ح' => 0xFEA1,
		'خ' => 0xFEA5,
		'س' => 0xFEB1,
		'ش' => 0xFEB5,
		'ص' => 0xFEB9,
		'ض' => 0xFEBD,
		'ط' => 0xFEC1,
		'ظ' => 0xFEC5,
		'ع' => 0xFEC9,
		'غ' => 0xFECD,
		'ف' => 0xFED1,
		'ق' => 0xFED5,
		'ك' => 0xFED9,
		'ل' => 0xFEDD,
		'م' => 0xFEE1,
		'ن' => 0xFEE5,
		'ه' => 0xFEE9,
		'ي' => 0xFEF1,
		'پ' => 0xFB56,
		'ٹ' => 0xFB66,
		'چ' => 0xFB7A,
		'ک' => 0xFB8E,
		'گ' => 0xFB92,
		'ہ' => 0xFBA6,
		'ھ' => 0xFBAA,
		'ی' => 0xFBFC,
	);

	/** Letters that only join the one before: isolated and final shape. */
	private const ENDING = array(
		'آ' => 0xFE81,
		'أ' => 0xFE83,
		'ؤ' => 0xFE85,
		'إ' => 0xFE87,
		'ا' => 0xFE8D,
		'ة' => 0xFE93,
		'د' => 0xFEA9,
		'ذ' => 0xFEAB,
		'ر' => 0xFEAD,
		'ز' => 0xFEAF,
		'و' => 0xFEED,
		'ى' => 0xFEEF,
		'ڈ' => 0xFB88,
		'ژ' => 0xFB8A,
		'ڑ' => 0xFB8C,
		'ں' => 0xFB9E,
		'ۀ' => 0xFBA4,
		'ے' => 0xFBAE,
		'ۓ' => 0xFBB0,
	);

	/** Lam and one of these letters are written as one. */
	private const LAM_ALEF = array(
		'آ' => 0xFEF5,
		'أ' => 0xFEF7,
		'إ' => 0xFEF9,
		'ا' => 0xFEFB,
	);

	/** Whether a text begins with such a script, so that it is aligned to the right. */
	public static function is_rtl( string $text ): bool {
		return 1 === preg_match( '/^[^\p{L}]*' . self::RTL . '/u', $text );
	}

	/**
	 * One line of text as it has to be drawn.
	 *
	 * @param bool $is_rtl    Whether the whole text is written from the right. A line of it can still begin with an English word.
	 * @param bool $is_shaped Whether the program that draws it joins and orders the letters of a word itself.
	 */
	public static function visual( string $line, bool $is_rtl, bool $is_shaped = false ): string {
		if ( ! preg_match( '/' . self::RTL . '/u', $line ) ) {
			return $line;
		}
		// Marks for vowels are left out, as in most printed text.
		$line                  = (string) preg_replace( '/[\x{0591}-\x{05C7}\x{0610}-\x{061A}\x{064B}-\x{065F}\x{0670}\x{0640}]/u', '', $line );
		list( $inner, $outer ) = $is_rtl ? array( self::LTR, self::RTL ) : array( self::RTL, self::LTR );
		// What lies between two words of the other direction belongs to them, everything else to the line.
		preg_match_all( "/{$inner}(?:(?:(?!{$outer}).)*{$inner})?|(?:(?!{$inner}).)+/us", $line, $runs );
		$runs = array_map(
			static function ( string $run ) use ( $is_shaped ): string {
				return preg_match( '/' . self::LTR . '/u', $run ) || $is_shaped ? $run : self::reverse( self::join( $run ) );
			},
			$runs[0]
		);
		return implode( '', $is_rtl ? array_reverse( $runs ) : $runs );
	}

	private static function reverse( string $text ): string {
		return strtr(
			implode( '', array_reverse( self::letters( $text ) ) ),
			array(
				'(' => ')',
				')' => '(',
				'[' => ']',
				']' => '[',
				'«' => '»',
				'»' => '«',
			)
		);
	}

	/** Give Arabic letters the shape they have next to their neighbours. */
	private static function join( string $text ): string {
		$letters = self::letters( $text );
		$result  = '';
		$joined  = false;
		$count   = count( $letters );
		for ( $i = 0; $i < $count; $i++ ) {
			$letter = $letters[ $i ];
			$next   = $letters[ $i + 1 ] ?? '';
			if ( 'ل' === $letter && isset( self::LAM_ALEF[ $next ] ) ) {
				$result .= self::letter( self::LAM_ALEF[ $next ] + ( $joined ? 1 : 0 ) );
				$joined  = false;
				++$i;
			} elseif ( isset( self::JOINING[ $letter ] ) ) {
				$continues = isset( self::JOINING[ $next ] ) || isset( self::ENDING[ $next ] );
				$result   .= self::letter( self::JOINING[ $letter ] + ( $continues ? 2 : 0 ) + ( $joined ? 1 : 0 ) );
				$joined    = $continues;
			} elseif ( isset( self::ENDING[ $letter ] ) ) {
				$result .= self::letter( self::ENDING[ $letter ] + ( $joined ? 1 : 0 ) );
				$joined  = false;
			} else {
				$result .= "\u{200C}" === $letter ? '' : $letter;
				$joined  = false;
			}
		}
		return $result;
	}

	/** @return array<int, string> */
	private static function letters( string $text ): array {
		$letters = preg_split( '//u', $text, -1, PREG_SPLIT_NO_EMPTY );
		return $letters ? $letters : array();
	}

	/** A character from U+0800 on. */
	private static function letter( int $code ): string {
		return chr( 0xE0 | $code >> 12 ) . chr( 0x80 | $code >> 6 & 0x3F ) . chr( 0x80 | $code & 0x3F );
	}
}
