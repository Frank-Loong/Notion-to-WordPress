<?php
declare(strict_types=1);

namespace Foldship\Services;

use Foldship\Core\Logger;
use Foldship\Core\Security;
use Foldship\Core\Settings;
use Foldship\Utils\Concurrent_Network_Manager;
use Foldship\Utils\Svg_Cleaner;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Stores the images and files of a page in the media library.
 *
 * Links to files uploaded to Notion expire after about an hour, so a page is only
 * complete once these are local. Pictures from other websites stay where they are,
 * unless the settings say otherwise. Each file is stored once, however often it is used.
 */
class Attachment_Processor {

	public const MAX_ATTACHMENT_SIZE = 50 * 1024 * 1024;
	private const MAX_SVG_SIZE       = 5 * 1024 * 1024;
	private const MAX_IMAGE_WIDTH    = 1920;
	private const MAX_HTML_SIZE      = 512 * 1024;
	private const REQUEST_TIMEOUT    = 60;

	/** Address of the icons that Notion offers for pages and callouts. */
	public const ICONS = 'https://www.notion.so/icons/';

	/** Beginning of the MIME types each kind of block may contain. */
	private const KINDS = array(
		'image' => 'image/',
		'video' => 'video/',
		'audio' => 'audio/',
		'pdf'   => 'application/pdf',
		'file'  => '',
	);

	/** Never stored, even if the site allows uploading them: they run in the site's origin. SVG images are cleaned instead. */
	private const ACTIVE_CONTENT = array( 'text/html', 'image/svg+xml', 'application/javascript', 'text/javascript', 'application/x-shockwave-flash', 'application/x-msdownload', 'application/java' );

	/** @var array<string, int> Attachment IDs by file hash; 0 marks a failed download. */
	private static array $attachments = array();
	private static int $failures      = 0;

	/** Forget results of earlier pages, so failed downloads get another chance. */
	public static function reset(): void {
		self::$attachments = array();
		self::$failures    = 0;
	}

	/** Number of expiring files that could not be stored since reset(). */
	public static function failure_count(): int {
		return self::$failures;
	}

	/**
	 * Download several files at the same time, so resolve_url() finds them in the library.
	 *
	 * @param array<int, array{url: string, name: string, alt: string, kind: string}> $files
	 */
	public static function prefetch( array $files, int $concurrency ): void {
		$candidates = array();
		foreach ( $files as $file ) {
			$hash = self::hash( $file['url'], $file['kind'] );
			if ( ! isset( $candidates[ $hash ] ) && ! isset( self::$attachments[ $hash ] ) && self::is_storable( $file['url'], $file['kind'] ) ) {
				$candidates[ $hash ] = $file;
			}
		}
		if ( ! $candidates ) {
			return;
		}
		self::prime_existing( $candidates );

		$pending = array();
		foreach ( $candidates as $hash => $file ) {
			if ( ! isset( self::$attachments[ $hash ] ) && self::is_safe_download_url( $file['url'] ) ) {
				$pending[ $hash ] = $file;
			}
		}
		if ( count( $pending ) < 2 ) {
			return;
		}

		$manager = new Concurrent_Network_Manager( $concurrency );
		$paths   = array();
		foreach ( $pending as $hash => $file ) {
			$paths[ $hash ] = self::temporary_file();
			$manager->add_request( $hash, $file['url'], self::request_args( $paths[ $hash ] ) );
		}
		$responses = $manager->execute();
		foreach ( $pending as $hash => $file ) {
			$response = $responses[ $hash ];
			$status   = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
			if ( $status >= 300 && $status < 400 ) {
				// Redirects are followed one by one, because every hop has to pass the address check.
				wp_delete_file( $paths[ $hash ] );
				continue;
			}
			self::remember( (string) $hash, $file['url'], self::store( $response, $paths[ $hash ], $file['url'], $file['name'], $file['alt'], $file['kind'] ) );
		}
	}

	/** Local address of a file, or the original one when it stays external. */
	public static function resolve_url( string $url, string $name, string $alt, string $kind ): string {
		$attachment_id = self::resolve_attachment( $url, $name, $alt, $kind );
		$local_url     = $attachment_id > 0 ? wp_get_attachment_url( $attachment_id ) : false;
		return is_string( $local_url ) && '' !== $local_url ? $local_url : $url;
	}

	/**
	 * Attachment ID of a file, downloading it when necessary; 0 when it stays external.
	 *
	 * @param bool $is_required Whether WordPress needs a file of its own here, as for a featured image.
	 */
	public static function resolve_attachment( string $url, string $name, string $alt, string $kind, bool $is_required = false ): int {
		if ( ! isset( self::KINDS[ $kind ] ) || ! self::is_storable( $url, $kind, $is_required ) ) {
			return 0;
		}
		$hash = self::hash( $url, $kind );
		if ( isset( self::$attachments[ $hash ] ) ) {
			return self::$attachments[ $hash ];
		}
		$attachment_id = self::find( $url, $kind );
		if ( $attachment_id > 0 ) {
			self::$attachments[ $hash ] = $attachment_id;
			return $attachment_id;
		}
		if ( ! self::is_safe_download_url( $url ) ) {
			return self::remember( $hash, $url, 0 );
		}

		$path     = self::temporary_file();
		$response = wp_remote_get( $url, self::request_args( $path ) );
		return self::remember( $hash, $url, self::store( $response, $path, $url, $name, $alt, $kind ) );
	}

	/** Whether Notion hosts the file, so that its address expires. */
	public static function is_notion_temp_url( string $url ): bool {
		if ( Security::is_integration_test() && false !== strpos( $url, 'X-Amz-Algorithm' ) ) {
			return true;
		}
		return 1 === preg_match( '#^https://(?:[\w.-]+\.(?:notion-static|notionusercontent)\.com|file\.notion\.(?:so|com)|prod-files-secure\.s3[\w.-]*\.amazonaws\.com|s3[\w.-]*\.amazonaws\.com/secure\.notion-static\.com)/#i', $url );
	}

	/** The HTML of a file uploaded to Notion, or an empty string. */
	public static function read_html( string $url ): string {
		$response = self::is_safe_download_url( $url ) ? wp_remote_get( $url, self::request_args( '', self::MAX_HTML_SIZE ) ) : array();
		$html     = 200 === wp_remote_retrieve_response_code( $response ) ? wp_remote_retrieve_body( $response ) : '';
		if ( '' === $html || strlen( $html ) > self::MAX_HTML_SIZE ) {
			Logger::warning_log( sprintf( 'The HTML file cannot be read, or is larger than %d KB: %s', self::MAX_HTML_SIZE / 1024, self::stable_url( $url ) ), 'Media' );
			self::$failures += '' === $html ? 1 : 0;
			return '';
		}
		return $html;
	}

	/** SVG images of other websites are mostly badges, which change. */
	private static function is_storable( string $url, string $kind, bool $is_required = false ): bool {
		if ( self::is_notion_temp_url( $url ) || str_starts_with( $url, self::ICONS ) ) {
			return true;
		}
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		return '' !== $url && 'image' === $kind && 'svg' !== strtolower( pathinfo( $path, PATHINFO_EXTENSION ) ) && ( $is_required || Settings::get( 'store_external_images' ) );
	}

	public static function is_safe_download_url( string $url ): bool {
		return ( Security::is_integration_test() || str_starts_with( strtolower( $url ), 'https:' ) ) && Security::is_public_url( $url );
	}

	/** Notion signs links anew each time; everything before the query identifies the file. */
	private static function stable_url( string $url ): string {
		return explode( '?', $url, 2 )[0];
	}

	private static function hash( string $url, string $kind ): string {
		// External addresses may select the image through their query (image proxies, CDNs).
		return md5( $kind . ':' . ( self::is_notion_temp_url( $url ) ? self::stable_url( $url ) : $url ) );
	}

	private static function legacy_hash( string $url, string $kind ): string {
		return 'image' === $kind && self::is_notion_temp_url( $url ) ? md5( self::stable_url( $url ) ) : '';
	}

	/**
	 * Look up all already-stored candidate files in one query.
	 *
	 * @param array<string, array{url: string, name: string, alt: string, kind: string}> $candidates Keyed by hash.
	 */
	private static function prime_existing( array $candidates ): void {
		global $wpdb;
		$hashes = array_keys( $candidates );
		$legacy = array();
		foreach ( $candidates as $hash => $file ) {
			$old = self::legacy_hash( $file['url'], $file['kind'] );
			if ( '' !== $old ) {
				$legacy[ $old ] = (string) $hash;
			}
		}
		if ( $legacy ) {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT post_id, meta_key, meta_value FROM {$wpdb->postmeta}
					WHERE ( meta_key = '_notion_attachment_hash' AND meta_value IN (" . implode( ',', array_fill( 0, count( $hashes ), '%s' ) ) . ") )
						OR ( meta_key = '_notion_image_hash' AND meta_value IN (" . implode( ',', array_fill( 0, count( $legacy ), '%s' ) ) . ') )
					ORDER BY post_id',
					...array_merge( $hashes, array_keys( $legacy ) )
				)
			);
		} else {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT post_id, meta_key, meta_value FROM {$wpdb->postmeta}
					WHERE meta_key = '_notion_attachment_hash' AND meta_value IN (" . implode( ',', array_fill( 0, count( $hashes ), '%s' ) ) . ')
					ORDER BY post_id',
					...$hashes
				)
			);
		}
		foreach ( $rows as $row ) {
			$hash = '_notion_image_hash' === $row->meta_key ? ( $legacy[ $row->meta_value ] ?? '' ) : (string) $row->meta_value;
			if ( '' !== $hash && ! isset( self::$attachments[ $hash ] ) ) {
				self::$attachments[ $hash ] = (int) $row->post_id;
			}
		}
	}

	private static function find( string $url, string $kind ): int {
		global $wpdb;
		$hash   = self::hash( $url, $kind );
		$legacy = self::legacy_hash( $url, $kind );
		if ( '' !== $legacy ) {
			return (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT post_id FROM {$wpdb->postmeta}
					WHERE ( meta_key = '_notion_attachment_hash' AND meta_value = %s ) OR ( meta_key = '_notion_image_hash' AND meta_value = %s )
					ORDER BY post_id LIMIT 1",
					$hash,
					$legacy
				)
			);
		}
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT post_id FROM {$wpdb->postmeta}
				WHERE meta_key = '_notion_attachment_hash' AND meta_value = %s
				ORDER BY post_id LIMIT 1",
				$hash
			)
		);
	}

	private static function remember( string $hash, string $url, int $attachment_id ): int {
		if ( 0 === $attachment_id && self::is_notion_temp_url( $url ) ) {
			++self::$failures;
		}
		self::$attachments[ $hash ] = $attachment_id;
		return $attachment_id;
	}

	/**
	 * @param string $path File that receives the answer; without one, it is kept in memory.
	 * @return array<string, mixed>
	 */
	private static function request_args( string $path, int $max_size = self::MAX_ATTACHMENT_SIZE ): array {
		return array(
			'timeout'             => self::REQUEST_TIMEOUT,
			'redirection'         => 3,
			'limit_response_size' => $max_size + 1,
			// Checks every redirect, too. Only the test suite may read files from this machine.
			'reject_unsafe_urls'  => ! Security::is_integration_test(),
			'user-agent'          => 'Foldship/' . FOLDSHIP_VERSION,
			'stream'              => '' !== $path,
			'filename'            => '' !== $path ? $path : null,
		);
	}

	private static function temporary_file(): string {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		return wp_tempnam( 'notion' );
	}

	/** @param array<string, mixed>|\WP_Error $response */
	private static function store( $response, string $path, string $url, string $name, string $alt, string $kind ): int {
		try {
			$status = is_wp_error( $response ) ? $response->get_error_message() : (int) wp_remote_retrieve_response_code( $response );
			$size   = is_file( $path ) ? (int) filesize( $path ) : 0;
			if ( 200 !== $status || 0 === $size || $size > self::MAX_ATTACHMENT_SIZE ) {
				Logger::warning_log( sprintf( 'The file could not be downloaded: %s (%s, %d bytes)', self::stable_url( $url ), $status, $size ), 'Media' );
				return 0;
			}

			$mimes = array_filter(
				get_allowed_mime_types(),
				static fn( string $mime ): bool => str_starts_with( $mime, self::KINDS[ $kind ] ) && ! in_array( $mime, self::ACTIVE_CONTENT, true )
			);
			// Only used to name a file whose address has no extension; WordPress checks the real type below.
			$content_type = strtolower( trim( explode( ';', Concurrent_Network_Manager::header( $response, 'content-type' ) )[0] ) );
			if ( ( '' === $content_type || 'application/octet-stream' === $content_type ) && 'image' === $kind ) {
				$content_type = (string) wp_get_image_mime( $path );
			}
			if ( ( 'image' === $kind || 'file' === $kind ) && ( 'image/svg+xml' === $content_type || str_ends_with( strtolower( self::stable_url( $url ) ), '.svg' ) ) ) {
				// phpcs:disable WordPress.WP.AlternativeFunctions -- A temporary file on this machine.
				$svg = $size <= self::MAX_SVG_SIZE ? Svg_Cleaner::clean( (string) file_get_contents( $path ) ) : '';
				if ( '' === $svg || false === file_put_contents( $path, $svg ) ) {
					Logger::warning_log( sprintf( 'The SVG image is not valid, or too large: %s', self::stable_url( $url ) ), 'Media' );
					return 0;
				}
				// phpcs:enable
				$size  = strlen( $svg );
				$mimes = array( 'svg' => 'image/svg+xml' );
			}
			// WordPress refuses SVG images because it does not clean them.
			$allow    = static fn( array $allowed ): array => $allowed + $mimes;
			add_filter( 'upload_mimes', $allow );
			$filename = self::build_filename( $name, $url, $content_type, $mimes );
			$file     = array(
				'name'     => $filename,
				'tmp_name' => $path,
				'size'     => $size,
				'error'    => 0,
			);
			$upload   = wp_handle_sideload(
				$file,
				array(
					'test_form' => false,
					'mimes'     => $mimes,
				)
			);
			remove_filter( 'upload_mimes', $allow );
			if ( isset( $upload['error'] ) ) {
				Logger::warning_log( sprintf( 'The file could not be stored in the media library: %s (%s)', self::stable_url( $url ), $upload['error'] ), 'Media' );
				return 0;
			}

			$title         = pathinfo( '' !== $name ? $name : $filename, PATHINFO_FILENAME );
			$title         = '' === $name && '' !== $alt ? $alt : $title;
			$attachment_id = wp_insert_attachment(
				array(
					'post_mime_type' => $upload['type'],
					'post_title'     => wp_slash( sanitize_text_field( $title ) ),
					'post_content'   => '',
					'post_status'    => 'inherit',
				),
				$upload['file'],
				0,
				true
			);
			if ( is_wp_error( $attachment_id ) ) {
				wp_delete_file( $upload['file'] );
				return 0;
			}

			// Recorded before thumbnails are made: if that step runs out of memory, the next attempt reuses the file.
			update_post_meta( $attachment_id, '_notion_attachment_hash', self::hash( $url, $kind ) );
			update_post_meta( $attachment_id, '_notion_base_url', wp_slash( esc_url_raw( self::stable_url( $url ) ) ) );
			if ( 'image' === $kind && '' !== $alt ) {
				update_post_meta( $attachment_id, '_wp_attachment_image_alt', wp_slash( $alt ) );
			}
			require_once ABSPATH . 'wp-admin/includes/image.php';
			require_once ABSPATH . 'wp-admin/includes/media.php';
			$stored = 'image' === $kind && Settings::get( 'compress_images' ) ? self::compress( $attachment_id, $upload['file'] ) : $upload['file'];
			if ( ! File_Store::move( $attachment_id, $stored ) ) {
				wp_update_attachment_metadata( $attachment_id, wp_generate_attachment_metadata( $attachment_id, $stored ) );
			}
			return $attachment_id;
		} finally {
			if ( is_file( $path ) ) {
				wp_delete_file( $path );
			}
		}
	}

	/**
	 * Replace a JPEG or PNG by a smaller WebP image.
	 *
	 * @return string Path of the image to use. It is the same one if the result would not be smaller, or the server cannot make it.
	 */
	private static function compress( int $attachment_id, string $path ): string {
		if ( ! in_array( wp_get_image_mime( $path ), array( 'image/jpeg', 'image/png' ), true ) || ! wp_image_editor_supports( array( 'mime_type' => 'image/webp' ) ) ) {
			return $path;
		}
		wp_raise_memory_limit( 'image' );
		$editor = wp_get_image_editor( $path );
		if ( is_wp_error( $editor ) ) {
			return $path;
		}
		$editor->maybe_exif_rotate();
		/**
		 * Largest width of the images that are made smaller.
		 *
		 * @param int $width         Pixels.
		 * @param int $attachment_id
		 */
		$width = (int) apply_filters( 'foldship_image_width', self::MAX_IMAGE_WIDTH, $attachment_id );
		if ( $width > 0 && $editor->get_size()['width'] > $width ) {
			$editor->resize( $width, null );
		}
		$directory = dirname( $path );
		$smaller   = $editor->save( $directory . '/' . wp_unique_filename( $directory, pathinfo( $path, PATHINFO_FILENAME ) . '.webp' ), 'image/webp' );
		if ( is_wp_error( $smaller ) ) {
			Logger::warning_log( sprintf( 'The image was not made smaller: %s (%s)', basename( $path ), $smaller->get_error_message() ), 'Media' );
			return $path;
		}
		clearstatcache();
		if ( 'image/webp' !== wp_get_image_mime( $smaller['path'] ) || filesize( $smaller['path'] ) >= filesize( $path ) ) {
			wp_delete_file( $smaller['path'] );
			return $path;
		}
		update_attached_file( $attachment_id, $smaller['path'] );
		wp_update_post(
			array(
				'ID'             => $attachment_id,
				'post_mime_type' => 'image/webp',
			)
		);
		wp_delete_file( $path );
		return $smaller['path'];
	}

	/** @param array<string, string> $mimes */
	private static function build_filename( string $name, string $url, string $content_type, array $mimes ): string {
		$path      = rawurldecode( basename( (string) wp_parse_url( $url, PHP_URL_PATH ) ) );
		$source    = '' !== $name ? $name : $path;
		$stem      = sanitize_file_name( pathinfo( $source, PATHINFO_FILENAME ) );
		$extension = '';
		foreach ( array( $source, $path ) as $candidate ) {
			$candidate = strtolower( pathinfo( $candidate, PATHINFO_EXTENSION ) );
			if ( '' === $extension && '' !== $candidate && preg_grep( '/^(?:' . preg_quote( $candidate, '/' ) . ')$/', explode( '|', implode( '|', array_keys( $mimes ) ) ) ) ) {
				$extension = $candidate;
			}
		}
		if ( '' === $extension ) {
			$extension = explode( '|', (string) array_search( $content_type, $mimes, true ) )[0];
		}
		// Some files are called "photo.jpg.jpg".
		$stem = str_ends_with( strtolower( $stem ), '.' . $extension ) ? substr( $stem, 0, -strlen( '.' . $extension ) ) : $stem;
		return ( '' !== $stem ? $stem : 'notion-' . substr( md5( $url ), 0, 12 ) ) . ( '' !== $extension ? '.' . $extension : '' );
	}
}
