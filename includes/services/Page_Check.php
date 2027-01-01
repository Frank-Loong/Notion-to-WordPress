<?php
declare(strict_types=1);

namespace Foldship\Services;

use Foldship\Core\Security;
use Foldship\Utils\Concurrent_Network_Manager;
use WP_Error;
use WP_Post;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Looks at a published post the way a visitor receives it, and says what is wrong with it.
 * The messages are written for assistants and the command line, so they stay in English.
 */
final class Page_Check {

	private const MAX_PAGE_SIZE = 5 * 1024 * 1024;
	private const MAX_FILES     = 30;
	private const MAX_ITEMS     = 10;
	/** Length of the texts that are compared, without spaces and punctuation. */
	private const SAMPLE = 40;

	/** @var array<int, array{problem: string, details: string, items?: array<int, string>}> */
	private array $problems = array();

	/**
	 * @return array{url: string, status: string, ok: bool, problems: array<int, array{problem: string, details: string, items?: array<int, string>}>}|WP_Error
	 */
	public static function run( int $post_id ) {
		$post = get_post( $post_id );
		if ( ! $post instanceof WP_Post || '' === (string) get_post_meta( $post_id, '_notion_page_id', true ) ) {
			return new WP_Error( 'not_found', 'This post does not come from Notion.', array( 'status' => 404 ) );
		}
		$check = new self();
		$check->look_at( $post );
		return array(
			'url'      => (string) get_permalink( $post ),
			'status'   => $post->post_status,
			'ok'       => ! $check->problems,
			'problems' => $check->problems,
		);
	}

	private function look_at( WP_Post $post ): void {
		if ( 'publish' !== $post->post_status ) {
			$this->add( 'not_public', sprintf( 'Visitors cannot see this post, because its status is "%s".', $post->post_status ) );
		} elseif ( '' !== $post->post_password ) {
			$this->add( 'password', 'Visitors need a password to read this post.' );
		} else {
			$this->check_page( $post );
		}
		$this->check_content( $post->post_content );
	}

	private function check_page( WP_Post $post ): void {
		$response = wp_remote_get(
			(string) get_permalink( $post ),
			array(
				'timeout'             => 20,
				'redirection'         => 3,
				'limit_response_size' => self::MAX_PAGE_SIZE,
				// As WordPress does when it calls itself.
				'sslverify'           => apply_filters( 'https_local_ssl_verify', false ), // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
			)
		);
		if ( is_wp_error( $response ) ) {
			$this->add( 'unreachable', 'The server could not open the page itself: ' . $response->get_error_message() );
			return;
		}
		$status = (int) wp_remote_retrieve_response_code( $response );
		if ( 200 !== $status ) {
			$this->add( 'http_status', sprintf( 'The page answers with status %d.', $status ) );
			return;
		}
		$html = wp_remote_retrieve_body( $response );
		$text = self::normalize( $html );
		$body = self::normalize( $post->post_content );
		if ( '' !== $body && ( false === strpos( $text, mb_substr( $body, 0, self::SAMPLE ) ) || false === strpos( $text, mb_substr( $body, -self::SAMPLE ) ) ) ) {
			$this->add( 'content_missing', 'The page does not contain the whole current text. A cache may still have an older version, or the theme shows only a part.' );
		}
		if ( preg_match( '/<meta[^>]+name=["\']robots["\'][^>]*noindex/i', $html ) || false !== stripos( Concurrent_Network_Manager::header( $response, 'x-robots-tag' ), 'noindex' ) ) {
			$this->add( 'noindex', 'Search engines are told not to list this page.' );
		}
	}

	private function check_content( string $content ): void {
		if ( '' === trim( wp_strip_all_tags( $content ) ) && ! preg_match( '/<(?:img|video|audio|iframe)\b/i', $content ) ) {
			$this->add( 'empty', 'The post has no content.' );
			return;
		}
		if ( preg_match_all( '/data-notion-block-type="([^"]+)"/', $content, $match ) ) {
			$this->add( 'unsupported', 'Notion does not provide the content of these blocks, so visitors do not see them.', $match[1] );
		}
		if ( preg_match_all( '/<a\b[^>]*\bhref="(https?:\/\/(?:www\.|app\.)?notion\.(?:so|com)\/[^"]*)"/i', $content, $match ) ) {
			$this->add( 'notion_links', 'These links lead to Notion, where visitors may have no access. Publish the pages, or remove the links.', $match[1] );
		}

		preg_match_all( '/\bid=["\']([^"\']+)["\']/', $content, $match );
		$anchors = array_flip( $match[1] );
		preg_match_all( '/<a\b[^>]*\bhref="#([^"]+)"/i', $content, $match );
		$this->add_if( 'anchors', 'These links within the page have no target.', array_filter( $match[1], static fn( string $anchor ): bool => ! isset( $anchors[ rawurldecode( $anchor ) ] ) && ! isset( $anchors[ $anchor ] ) ) );

		$files  = array();
		$no_alt = array();
		preg_match_all( '/<(?:img|video|audio|source|iframe)\b[^>]*>/i', $content, $match );
		foreach ( $match[0] as $tag ) {
			if ( ! preg_match( '/\bsrc="([^"]+)"/i', $tag, $source ) ) {
				continue;
			}
			$url = html_entity_decode( $source[1], ENT_QUOTES );
			if ( 0 === stripos( $tag, '<img' ) && ! preg_match( '/\balt="[^"]/i', $tag ) ) {
				$no_alt[] = $url;
			}
			if ( 0 !== stripos( $tag, '<iframe' ) && 0 !== strpos( $url, 'data:' ) ) {
				$files[ $url ] = $url;
			}
		}
		$this->add_if( 'expiring_files', 'These files still load from Notion and will stop working within an hour. Sync the page again.', array_filter( $files, array( Attachment_Processor::class, 'is_notion_temp_url' ) ) );
		$this->add_if( 'broken_files', 'These files cannot be loaded.', self::broken( array_slice( $files, 0, self::MAX_FILES, true ) ) );
		$this->add_if( 'missing_descriptions', 'These images have no description for people who cannot see them. Add a caption or alternative text in Notion.', $no_alt );
	}

	/**
	 * @param array<string, string> $urls
	 * @return array<int, string>
	 */
	private static function broken( array $urls ): array {
		$manager = new Concurrent_Network_Manager();
		$home    = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		foreach ( $urls as $url ) {
			// Files of this site may have an address that only works inside.
			if ( wp_parse_url( $url, PHP_URL_HOST ) === $home || Security::is_public_url( $url ) ) {
				$manager->add_request(
					$url,
					$url,
					array(
						'method'  => 'HEAD',
						'timeout' => 10,
					)
				);
			}
		}
		$broken = array();
		foreach ( $manager->execute() as $url => $response ) {
			// Some servers refuse to answer without sending the file.
			if ( ! is_wp_error( $response ) && in_array( (int) wp_remote_retrieve_response_code( $response ), array( 404, 410 ), true ) ) {
				$broken[] = (string) $url;
			}
		}
		return $broken;
	}

	/** Letters and digits only: themes and plugins change quotes, dashes and spaces. */
	private static function normalize( string $html ): string {
		$text = html_entity_decode( wp_strip_all_tags( strip_shortcodes( $html ) ), ENT_QUOTES, 'UTF-8' );
		return (string) preg_replace( '/[^\p{L}\p{N}]+/u', '', $text );
	}

	/** @param array<int|string, string> $items */
	private function add_if( string $problem, string $details, array $items ): void {
		if ( $items ) {
			$this->add( $problem, $details, $items );
		}
	}

	/** @param array<int|string, string> $items */
	private function add( string $problem, string $details, array $items = array() ): void {
		$entry = array(
			'problem' => $problem,
			'details' => $details,
		);
		if ( $items ) {
			$entry['items'] = array_slice( array_values( array_unique( $items ) ), 0, self::MAX_ITEMS );
		}
		$this->problems[] = $entry;
	}
}
