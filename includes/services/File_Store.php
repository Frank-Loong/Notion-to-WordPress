<?php
declare(strict_types=1);

namespace Foldship\Services;

use Foldship\Core\Logger;
use Foldship\Core\Security;
use Foldship\Core\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keeps the files of the media library somewhere else, such as Cloudflare R2. The library still lists them.
 */
final class File_Store {

	private const META_ADDRESS = '_notion_file_url';
	private const TIMEOUT      = 60;

	public static function register(): void {
		add_filter( 'wp_get_attachment_url', array( self::class, 'address' ), 10, 2 );
		add_action( 'delete_attachment', array( self::class, 'remove' ) );
	}

	/**
	 * @param string|false $url
	 * @param int          $attachment_id
	 * @return string|false
	 */
	public static function address( $url, $attachment_id ) {
		$address = (string) get_post_meta( (int) $attachment_id, self::META_ADDRESS, true );
		return '' !== $address ? $address : $url;
	}

	/**
	 * Move a new file out of the uploads folder, if the settings or other code ask for it.
	 *
	 * @return bool Whether the file is somewhere else now. If that fails, it stays in the uploads folder.
	 */
	public static function move( int $attachment_id, string $path ): bool {
		/**
		 * Stores a new file somewhere else, for example in S3.
		 *
		 * @param string $url           Return the public address of the stored file, which starts with https://. Empty to leave this to the settings.
		 * @param string $path          The file. It is deleted after it has been stored.
		 * @param int    $attachment_id
		 */
		$url = (string) apply_filters( 'foldship_store_file', '', $path, $attachment_id );
		if ( '' === $url && '' !== (string) Settings::get( 'file_store' ) ) {
			$url = self::upload( $path, (string) get_post_mime_type( $attachment_id ) );
		}
		if ( '' === $url ) {
			return false;
		}
		$metadata = array( 'filesize' => (int) filesize( $path ) );
		$size     = wp_getimagesize( $path );
		if ( $size ) {
			// WordPress compares the name with the address before it tells browsers the size.
			$metadata += array(
				'width'  => $size[0],
				'height' => $size[1],
				'file'   => wp_basename( $url ),
			);
		}
		update_post_meta( $attachment_id, self::META_ADDRESS, wp_slash( esc_url_raw( $url ) ) );
		wp_update_attachment_metadata( $attachment_id, $metadata );
		wp_delete_file( $path );
		return true;
	}

	/** @param int $attachment_id An attachment that is about to be deleted. */
	public static function remove( $attachment_id ): void {
		$url = (string) get_post_meta( (int) $attachment_id, self::META_ADDRESS, true );
		if ( '' === $url ) {
			return;
		}
		/**
		 * A file outside of the uploads folder is no longer needed.
		 *
		 * @param string $url           What "foldship_store_file" returned.
		 * @param int    $attachment_id
		 */
		do_action( 'foldship_file_removed', $url, (int) $attachment_id );
		$store = (string) Settings::get( 'file_store' );
		if ( '' !== $store && preg_match( '#/([0-9a-f-]{36}/[^/?]+)$#', $url, $match ) ) {
			self::request( 'DELETE', $store . '/' . $match[1] );
		}
	}

	/** @return string Public address, or nothing if the store did not take the file. */
	private static function upload( string $path, string $type ): string {
		wp_raise_memory_limit( 'image' );
		$response = self::request(
			'PUT',
			Settings::get( 'file_store' ) . '/' . rawurlencode( basename( $path ) ),
			array(
				'headers' => array( 'Content-Type' => $type ),
				'body'    => (string) file_get_contents( $path ), // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A file of this site.
			)
		);
		$answer   = json_decode( wp_remote_retrieve_body( $response ), true );
		$url      = is_array( $answer ) && is_string( $answer['url'] ?? null ) ? $answer['url'] : '';
		if ( '' === $url || ! Security::is_public_url( $url ) ) {
			$reason = is_wp_error( $response ) ? $response->get_error_message() : 'status ' . (int) wp_remote_retrieve_response_code( $response );
			// Without the address, because whoever knows it can store files.
			Logger::error_log( sprintf( 'The file was not accepted by the file store and stays in the uploads folder: %s (%s)', basename( $path ), $reason ), 'Media' );
			return '';
		}
		return $url;
	}

	/**
	 * @param array<string, mixed> $args
	 * @return array<string, mixed>|\WP_Error
	 */
	private static function request( string $method, string $url, array $args = array() ) {
		return wp_remote_request(
			$url,
			$args + array(
				'method'             => $method,
				'timeout'            => self::TIMEOUT,
				'redirection'        => 0,
				'reject_unsafe_urls' => ! Security::is_integration_test(),
			)
		);
	}
}
