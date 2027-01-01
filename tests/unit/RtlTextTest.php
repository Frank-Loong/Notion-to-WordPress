<?php
declare(strict_types=1);

use Foldship\Utils\Rtl_Text;
use PHPUnit\Framework\TestCase;

/** The expected texts are in the order in which they are drawn, from the left to the right. */
final class RtlTextTest extends TestCase {

	/** @dataProvider lines */
	public function test_lines_are_drawn_in_reading_order( string $line, bool $is_rtl, string $expected ): void {
		$this->assertSame( $expected, Rtl_Text::visual( $line, $is_rtl ) );
	}

	/** @return array<string, array{0: string, 1: bool, 2: string}> */
	public static function lines(): array {
		$hebrew = implode( '', array_reverse( mb_str_split( 'שלום' ) ) );
		return array(
			'other scripts'         => array( 'Hello (world)', false, 'Hello (world)' ),
			'letters join'          => array( 'ببب', true, "\u{FE90}\u{FE92}\u{FE91}" ),
			'some do not'           => array( 'باب', true, "\u{FE8F}\u{FE8E}\u{FE91}" ),
			'lam and alef'          => array( 'سلام', true, "\u{FEE1}\u{FEFC}\u{FEB3}" ),
			'a non-joiner parts'    => array( "می\u{200C}خ", true, "\u{FEA5}\u{FBFD}\u{FEE3}" ),
			'vowels are left out'   => array( "ب\u{064E}ب", true, "\u{FE90}\u{FE91}" ),
			'brackets are mirrored' => array( '(שלום)', true, "($hebrew)" ),
			'English inside'        => array( 'שלום Word Press 10 שלום', true, "$hebrew Word Press 10 $hebrew" ),
			'English first'         => array( 'Notion שלום', true, "$hebrew Notion" ),
			'an English text'       => array( 'Say שלום twice', false, "Say $hebrew twice" ),
		);
	}

	public function test_the_first_letter_decides_the_direction(): void {
		$this->assertTrue( Rtl_Text::is_rtl( '10 شهر' ) );
		$this->assertFalse( Rtl_Text::is_rtl( 'Notion שלום' ) );
		$this->assertFalse( Rtl_Text::is_rtl( '2026' ) );
	}

	public function test_a_program_that_shapes_text_itself_gets_the_words_as_they_are(): void {
		$this->assertSame( ' شهرNotion', Rtl_Text::visual( 'Notion شهر', true, true ) );
	}
}
