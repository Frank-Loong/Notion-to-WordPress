<?php
declare(strict_types=1);

namespace Foldship\Services;

use Foldship\Core\Settings;
use Foldship\Utils\Rtl_Text;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Draws a cover with the title for posts that have none, in the size that social networks show. */
final class Cover_Image {

	private const WIDTH      = 1200;
	private const HEIGHT     = 630;
	private const MARGIN     = 88;
	private const MAX_LINES  = 4;
	private const MAX_HEIGHT = 320;
	private const COLOR      = '#3651d4';

	/** Changes when the covers look different, so that they are made again. */
	private const VERSION = 1;

	/** What these images have instead of an address in Notion. */
	private const SOURCE = 'foldship:cover';

	/** Whether this server can draw text. */
	public static function is_possible(): bool {
		return function_exists( 'imagettftext' ) && function_exists( 'imagepng' );
	}

	public static function is_cover( int $attachment_id ): bool {
		return $attachment_id > 0 && self::SOURCE === get_post_meta( $attachment_id, '_notion_base_url', true );
	}

	/**
	 * Cover for a post.
	 *
	 * @param string $title    Plain text.
	 * @param string $category Name of a category, or an empty string.
	 * @param int    $current  The cover that the post has now, or 0. It is used again if it would look the same.
	 * @return int Attachment ID, 0 if there is none.
	 */
	public static function make( int $post_id, string $title, string $category, int $current ): int {
		$type = (string) get_post_type( $post_id );
		$make = Settings::get( 'cover_images' ) && ! in_array( $type, array( 'page', 'product' ), true ) && post_type_supports( $type, 'thumbnail' );
		/**
		 * Whether a post without an image gets a cover with its title.
		 *
		 * @param bool $make
		 * @param int  $post_id
		 */
		if ( ! apply_filters( 'foldship_cover_image', $make, $post_id ) || ! self::is_possible() ) {
			return 0;
		}
		/**
		 * Color of the covers. By default, it comes from the theme.
		 *
		 * @param string $color   Such as "#3651d4".
		 * @param int    $post_id
		 */
		$color = sanitize_hex_color( (string) apply_filters( 'foldship_cover_color', self::theme_color(), $post_id ) );
		$color = $color ? $color : self::COLOR;
		$texts = array_map( array( self::class, 'plain' ), array( $title, $category, get_bloginfo( 'name', 'display' ) ) );
		if ( '' === $texts[0] ) {
			return 0;
		}
		$hash = md5( (string) wp_json_encode( array( self::SOURCE, self::VERSION, $post_id, $color, $texts, Cover_Font::of_site() ) ) );
		if ( $current > 0 && get_post_meta( $current, '_notion_attachment_hash', true ) === $hash ) {
			return $current;
		}
		$png = self::draw( $texts[0], $texts[1], $texts[2], $color );
		return '' !== $png ? self::store( $png, $post_id, $texts[0], $hash ) : 0;
	}

	/** The text without characters that fonts do not have, such as emojis. */
	private static function plain( string $text ): string {
		$text = html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES, 'UTF-8' );
		$text = (string) preg_replace( '/(?![©®°™№\x{200C}])[\p{So}\p{Sk}\p{Cn}\p{Co}\p{Cf}\x{FE00}-\x{FE0F}\x{2190}-\x{21FF}\x{2460}-\x{2BFF}]/u', '', $text );
		return trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
	}

	/** The main color of a block theme, or a blue. */
	private static function theme_color(): string {
		$colors = array_column( (array) wp_get_global_settings( array( 'color', 'palette', 'theme' ) ), 'color', 'slug' );
		foreach ( array( 'primary', 'accent', 'accent-1', 'brand' ) as $slug ) {
			$color = sanitize_hex_color( (string) ( $colors[ $slug ] ?? '' ) );
			// A white or nearly white image would look like a mistake.
			if ( $color && self::luminance( self::rgb( $color ) ) < 0.8 ) {
				return $color;
			}
		}
		return self::COLOR;
	}

	/** @return string The PNG image, or an empty string. */
	private static function draw( string $title, string $category, string $site, string $color ): string {
		$font = Cover_Font::path( Cover_Font::of_text( $title ) );
		if ( '' === $font ) {
			return '';
		}
		wp_raise_memory_limit( 'image' );
		$image = self::background( $color );
		$ink   = self::luminance( self::rgb( $color ) ) > 0.4 ? array( 20, 22, 28 ) : array( 255, 255, 255 );
		$solid = (int) imagecolorallocate( $image, ...$ink );
		$soft  = (int) imagecolorallocatealpha( $image, $ink[0], $ink[1], $ink[2], 32 );
		$width = self::WIDTH - 2 * self::MARGIN;

		// Arabic and Thai need room above and below the letters. GD counts in points, which are 4/3 pixels.
		$spacing = 4 / 3 * ( preg_match( '/[\p{Arabic}\p{Thai}]/u', $title ) ? 1.5 : 1.28 );
		for ( $size = 62; $size > 38; $size -= 4 ) {
			$lines = self::wrap( $title, $font, $size, $width );
			if ( count( $lines ) * $size * $spacing < self::MAX_HEIGHT ) {
				break;
			}
		}
		if ( count( $lines ) > self::MAX_LINES ) {
			$lines   = array_slice( $lines, 0, self::MAX_LINES );
			$lines[] = self::shorten( (string) array_pop( $lines ) . '…', $font, $size, $width );
		}
		$line_height = (int) ( $size * $spacing );
		$top         = (int) ( ( self::HEIGHT - $line_height * count( $lines ) ) / 2 + $size * 4 / 3 * 0.92 );
		foreach ( $lines as $i => $line ) {
			self::write( $image, $line, $font, $size, $top + $i * $line_height, $solid, Rtl_Text::is_rtl( $title ) );
		}
		foreach ( array(
			array( $category, self::MARGIN + 24 ),
			array( $site, self::HEIGHT - self::MARGIN ),
		) as list( $text, $baseline ) ) {
			$font = '' !== $text ? Cover_Font::path( Cover_Font::of_text( $text ) ) : '';
			if ( '' !== $font ) {
				self::write( $image, self::shorten( $text, $font, 22, $width ), $font, 22, $baseline, $soft, Rtl_Text::is_rtl( $title ) );
			}
		}

		ob_start();
		imagepng( $image, null, 9 );
		return (string) ob_get_clean();
	}

	/** A plane that gets a little darker to the bottom, with two large circles. Drawn in double size for smooth edges. */
	private static function background( string $color ): \GdImage {
		$rgb    = self::rgb( $color );
		$height = 2 * self::HEIGHT;
		$large  = imagecreatetruecolor( 2 * self::WIDTH, $height );
		$image  = imagecreatetruecolor( self::WIDTH, self::HEIGHT );
		imagefill( $large, 0, 0, (int) imagecolorallocate( $large, ...$rgb ) );
		// Laid over the plane in steps that nobody sees.
		for ( $y = 0; $y < $height; $y += 2 ) {
			imagefilledrectangle( $large, 0, $y, 2 * self::WIDTH, $y + 1, (int) imagecolorallocatealpha( $large, 0, 0, 0, 127 - (int) ( 28 * $y / $height ) ) );
		}
		$light = (int) imagecolorallocatealpha( $large, 255, 255, 255, 117 );
		imagefilledellipse( $large, 2180, 120, 1300, 1300, $light );
		imagefilledellipse( $large, 2420, 1080, 820, 820, $light );
		imagecopyresampled( $image, $large, 0, 0, 0, 0, self::WIDTH, self::HEIGHT, 2 * self::WIDTH, $height );
		return $image;
	}

	private static function write( \GdImage $image, string $line, string $font, int $size, int $baseline, int $color, bool $is_rtl ): void {
		$left = $is_rtl ? self::WIDTH - self::MARGIN - self::width( $line, $font, $size ) : self::MARGIN;
		imagettftext( $image, $size, 0, $left, $baseline, $color, $font, Rtl_Text::visual( $line, $is_rtl, self::is_shaping( $font ) ) );
	}

	private static function width( string $line, string $font, int $size ): int {
		$box = imagettfbbox( $size, 0, $font, Rtl_Text::visual( $line, false, self::is_shaping( $font ) ) );
		return $box ? max( $box[2], $box[4] ) : 0;
	}

	/** Some builds of GD join Arabic letters on their own. Then these two become one, which is narrower. */
	private static function is_shaping( string $font ): bool {
		static $results = array();
		if ( ! isset( $results[ $font ] ) ) {
			list( $letters, $joined ) = array( imagettfbbox( 60, 0, $font, 'لا' ), imagettfbbox( 60, 0, $font, 'ﻻ' ) );
			$results[ $font ]         = $letters && $joined && $letters[2] < 1.2 * $joined[2];
		}
		return $results[ $font ];
	}

	/** @return array<int, string> */
	private static function wrap( string $text, string $font, int $size, int $width ): array {
		$lines = array( '' );
		foreach ( self::pieces( $text ) as $piece ) {
			$last = count( $lines ) - 1;
			if ( '' !== $lines[ $last ] && self::width( rtrim( $lines[ $last ] . $piece ), $font, $size ) > $width ) {
				$lines[] = $piece;
			} else {
				$lines[ $last ] .= $piece;
			}
		}
		return array_map( static fn( string $line ): string => self::shorten( rtrim( $line ), $font, $size, $width ), $lines );
	}

	/** Cut a line that is too long. */
	private static function shorten( string $line, string $font, int $size, int $width ): string {
		while ( mb_strlen( $line ) > 2 && self::width( $line, $font, $size ) > $width ) {
			$line = rtrim( mb_substr( $line, 0, -2 ) ) . '…';
		}
		return $line;
	}

	/**
	 * Parts between which a line can end.
	 *
	 * @return array<int, string>
	 */
	private static function pieces( string $text ): array {
		// Korean has spaces between words, but the rules of Unicode allow a break after each syllable.
		if ( class_exists( \IntlBreakIterator::class ) && ! preg_match( '/\p{Hangul}/u', $text ) ) {
			$breaks = \IntlBreakIterator::createLineInstance( get_locale() );
			if ( $breaks ) {
				$breaks->setText( $text );
				return array_values( iterator_to_array( $breaks->getPartsIterator(), false ) );
			}
		}
		// Chinese and Japanese lines do not begin with a closing mark, nor end with an opening one.
		preg_match_all( '/[「『（《〈【“‘]*[\p{Han}\p{Hiragana}\p{Katakana}\p{Thai}]\p{M}*[」』）》〉】”’、。，．！？：；ーっゃゅょッャュョ…]*|(?:(?![\p{Han}\p{Hiragana}\p{Katakana}\p{Thai}「『（《〈【])\S)+\s*|\S|\s+/u', $text, $matches );
		return $matches[0];
	}

	private static function store( string $png, int $post_id, string $title, string $hash ): int {
		$name   = sanitize_file_name( get_post( $post_id )->post_name ?? '' );
		$upload = wp_upload_bits( ( '' !== $name ? substr( $name, 0, 60 ) : (string) $post_id ) . '-cover.png', null, $png );
		if ( ! empty( $upload['error'] ) ) {
			return 0;
		}
		$attachment_id = wp_insert_attachment(
			array(
				'post_mime_type' => 'image/png',
				'post_title'     => wp_slash( $title ),
				'post_content'   => '',
				'post_status'    => 'inherit',
				'meta_input'     => array(
					'_notion_attachment_hash'  => $hash,
					'_notion_base_url'         => self::SOURCE,
					'_wp_attachment_image_alt' => wp_slash( $title ),
				),
			),
			$upload['file']
		);
		if ( 0 === $attachment_id ) {
			wp_delete_file( $upload['file'] );
			return 0;
		}
		require_once ABSPATH . 'wp-admin/includes/image.php';
		if ( ! File_Store::move( $attachment_id, $upload['file'] ) ) {
			wp_update_attachment_metadata( $attachment_id, wp_generate_attachment_metadata( $attachment_id, $upload['file'] ) );
		}
		return $attachment_id;
	}

	/** @return array{0: int<0, 255>, 1: int<0, 255>, 2: int<0, 255>} */
	private static function rgb( string $color ): array {
		$hex   = ltrim( $color, '#' );
		$hex   = 3 === strlen( $hex ) ? $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2] : $hex;
		$value = (int) hexdec( $hex );
		return array( $value >> 16 & 255, $value >> 8 & 255, $value & 255 );
	}

	/** @param array{0: int<0, 255>, 1: int<0, 255>, 2: int<0, 255>} $rgb */
	private static function luminance( array $rgb ): float {
		list( $red, $green, $blue ) = array_map( static fn( int $part ): float => ( $part / 255 ) ** 2.2, $rgb );
		return 0.2126 * $red + 0.7152 * $green + 0.0722 * $blue;
	}
}
