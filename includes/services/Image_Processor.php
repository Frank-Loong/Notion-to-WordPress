<?php
declare(strict_types=1);

namespace NTWP\Services;

use NTWP\Core\Logger;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Image_Processor {

	const DEFAULT_MAX_CONCURRENT = 5;
	const MAX_CONCURRENT_LIMIT   = 10;
	const REQUEST_TIMEOUT        = 30;
	const MAX_IMAGE_SIZE         = 10 * 1024 * 1024;
	const ALLOWED_IMAGE_MIMES    = array(
		'image/jpeg' => 'jpg',
		'image/png'  => 'png',
		'image/gif'  => 'gif',
		'image/webp' => 'webp',
		'image/avif' => 'avif',
	);

	private static array $state_managers    = array();
	private static string $default_state_id = 'default';
	private static array $performance_stats = array(
		'total_images'         => 0,
		'concurrent_downloads' => 0,
		'download_time'        => 0,
		'processing_time'      => 0,
		'success_count'        => 0,
		'error_count'          => 0,
	);

	private static function empty_state_array(): array {
		return array(
			'pending_images'     => array(),
			'image_placeholders' => array(),
			'async_image_mode'   => false,
			'performance_stats'  => array(
				'total_images'         => 0,
				'concurrent_downloads' => 0,
				'download_time'        => 0,
				'processing_time'      => 0,
				'success_count'        => 0,
				'error_count'          => 0,
			),
			'created_at'         => time(),
			'last_used'          => time(),
		);
	}

	private static function get_state_manager( ?string $state_id = null ): array {
		$id = $state_id ?? self::$default_state_id;
		if ( ! isset( self::$state_managers[ $id ] ) ) {
			self::$state_managers[ $id ] = self::empty_state_array();
		}
		self::$state_managers[ $id ]['last_used'] = time();
		return self::$state_managers[ $id ];
	}

	private static function update_state_manager( array $state, ?string $state_id = null ): void {
		$id                          = $state_id ?? self::$default_state_id;
		$state['last_used']          = time();
		self::$state_managers[ $id ] = $state;
	}

	public static function enable_async_image_mode( ?string $state_id = null ): void {
		$state                       = self::get_state_manager( $state_id );
		$state['async_image_mode']   = true;
		$state['pending_images']     = array();
		$state['image_placeholders'] = array();
		self::update_state_manager( $state, $state_id );
		Logger::debug_log( '异步图片模式已启用' . ( $state_id ? " (状态ID: {$state_id})" : '' ), 'Async Image' );
	}

	public static function disable_async_image_mode( ?string $state_id = null ): void {
		$state                     = self::get_state_manager( $state_id );
		$state['async_image_mode'] = false;
		self::update_state_manager( $state, $state_id );
		Logger::debug_log( '异步图片模式已禁用' . ( $state_id ? " (状态ID: {$state_id})" : '' ), 'Async Image' );
	}

	public static function is_async_image_mode_enabled( ?string $state_id = null ): bool {
		return self::get_state_manager( $state_id )['async_image_mode'];
	}

	public static function collect_image_for_download( string $url, string $caption = '', ?string $state_id = null ): string {
		$state            = self::get_state_manager( $state_id );
		$options          = get_option( 'notion_to_wordpress_options', array() );
		$performance_mode = (bool) ( $options['enable_performance_mode'] ?? true );

		if ( ! $state['async_image_mode'] ) {
			return self::generate_direct_image_html( $url, $caption );
		}

		if ( ! self::is_notion_temp_url( $url ) ) {
			$url = Attachment_Processor::resolve_url( $url, '', $caption, 'image' );
			return self::generate_direct_image_html( $url, $caption );
		}

		$placeholder = 'pending_image_' . md5( uniqid( $url, true ) );

		if ( $performance_mode ) {
			$existing_attachment = self::get_existing_attachment_by_hash( self::get_stable_image_hash( $url ) );
			if ( $existing_attachment ) {
				$state['image_placeholders'][ $placeholder ] = array(
					'url'           => $url,
					'caption'       => $caption,
					'status'        => 'completed',
					'attachment_id' => $existing_attachment,
				);
				++$state['performance_stats']['total_images'];
				++$state['performance_stats']['success_count'];
				self::update_state_manager( $state, $state_id );
				return $placeholder;
			}
		}

		$state['pending_images'][] = array(
			'url'         => $url,
			'base_url'    => self::get_stable_image_url( $url ),
			'caption'     => $caption,
			'placeholder' => $placeholder,
			'timestamp'   => time(),
		);
		++$state['performance_stats']['total_images'];
		$state['image_placeholders'][ $placeholder ] = array(
			'url'     => $url,
			'caption' => $caption,
			'status'  => 'pending',
		);
		self::update_state_manager( $state, $state_id );

		return $placeholder;
	}

	public static function batch_download_images( ?string $state_id = null, int $max_concurrent = self::DEFAULT_MAX_CONCURRENT ): void {
		$state = self::get_state_manager( $state_id );
		if ( empty( $state['pending_images'] ) ) {
			return;
		}

		$start_time         = microtime( true );
		$unique_images      = array();
		$url_to_placeholder = array();
		foreach ( $state['pending_images'] as $image_info ) {
			$base_url = $image_info['base_url'];
			if ( ! isset( $unique_images[ $base_url ] ) ) {
				$unique_images[ $base_url ] = $image_info;
			}
			$url_to_placeholder[ $base_url ][] = $image_info['placeholder'];
		}

		$requests = array();
		foreach ( $unique_images as $image_info ) {
			$requests[] = array(
				'url'        => $image_info['url'],
				'args'       => array( 'timeout' => self::REQUEST_TIMEOUT, 'user-agent' => 'Notion-to-WordPress/2.0.0' ),
				'image_info' => $image_info,
			);
		}

		$responses      = array();
		$concurrent_cap = max( 1, min( $max_concurrent, self::MAX_CONCURRENT_LIMIT ) );
		foreach ( array_chunk( $requests, $concurrent_cap, true ) as $request_chunk ) {
			$responses += self::execute_concurrent_requests( $request_chunk );
		}
		ksort( $responses );

		$success_count = 0;
		$error_count   = 0;
		foreach ( $responses as $index => $response ) {
			$image_info    = $requests[ $index ]['image_info'];
			$base_url      = $image_info['base_url'];
			$attachment_id = null;

			if ( is_wp_error( $response ) ) {
				Logger::error_log( '图片下载失败: ' . self::get_stable_image_url( $image_info['url'] ) . ' - ' . $response->get_error_message(), 'Async Image' );
			} else {
				$attachment_id = self::process_downloaded_image_response( $image_info, $response );
			}

			$status = $attachment_id ? 'completed' : 'failed';
			foreach ( $url_to_placeholder[ $base_url ] as $placeholder ) {
				$state['image_placeholders'][ $placeholder ]['status']        = $status;
				$state['image_placeholders'][ $placeholder ]['attachment_id'] = $attachment_id;
			}
			$attachment_id ? ++$success_count : ++$error_count;
		}

		$state['performance_stats']['concurrent_downloads'] = count( $responses );
		$state['performance_stats']['parallel_processing']  = count( $requests ) >= 5;
		$state['performance_stats']['download_time']        = microtime( true ) - $start_time;
		$state['performance_stats']['success_count']        = $success_count;
		$state['performance_stats']['error_count']          = $error_count;
		self::update_state_manager( $state, $state_id );

		Logger::info_log(
			sprintf( '批量下载完成: 成功 %d, 失败 %d, 耗时 %.2f 秒', $success_count, $error_count, $state['performance_stats']['download_time'] ),
			'Async Image'
		);
	}

	private static function execute_concurrent_requests( array $requests ): array {
		if ( empty( $requests ) ) {
			return array();
		}

		$responses = array();
		if ( ! function_exists( 'curl_multi_init' ) ) {
			foreach ( $requests as $index => $request ) {
				if ( ! self::is_safe_download_url( $request['url'] ) ) {
					$responses[ $index ] = new WP_Error( 'unsafe_image_url', '图片下载地址未通过安全检查' );
					continue;
				}
				$args                = array_merge( $request['args'], array( 'reject_unsafe_urls' => true ) );
				$responses[ $index ] = function_exists( 'wp_safe_remote_get' )
					? wp_safe_remote_get( $request['url'], $args )
					: wp_remote_get( $request['url'], $args );
			}
			return $responses;
		}

		$multi_handle = curl_multi_init();
		$curl_handles = array();
		$ca_bundle    = ( defined( 'ABSPATH' ) && defined( 'WPINC' ) ) ? ABSPATH . WPINC . '/certificates/ca-bundle.crt' : '';

		foreach ( $requests as $index => $request ) {
			if ( ! self::is_safe_download_url( $request['url'] ) ) {
				$responses[ $index ] = new WP_Error( 'unsafe_image_url', '图片下载地址未通过安全检查' );
				continue;
			}
			$ch      = curl_init();
			$options = array(
				CURLOPT_URL            => $request['url'],
				CURLOPT_RETURNTRANSFER => true,
				CURLOPT_FOLLOWLOCATION => false,
				CURLOPT_TIMEOUT        => self::REQUEST_TIMEOUT,
				CURLOPT_CONNECTTIMEOUT => 10,
				CURLOPT_USERAGENT      => 'Notion-to-WordPress/2.0.0',
				CURLOPT_SSL_VERIFYPEER => true,
				CURLOPT_SSL_VERIFYHOST => 2,
				CURLOPT_MAXFILESIZE    => self::MAX_IMAGE_SIZE,
			);
			if ( defined( 'CURLOPT_PROTOCOLS' ) ) {
				$options[ CURLOPT_PROTOCOLS ] = ( defined( 'NTWP_INTEGRATION_TEST' ) && NTWP_INTEGRATION_TEST )
					? CURLPROTO_HTTP | CURLPROTO_HTTPS
					: CURLPROTO_HTTPS;
			}
			if ( '' !== $ca_bundle && file_exists( $ca_bundle ) ) {
				$options[ CURLOPT_CAINFO ] = $ca_bundle;
			}
			curl_setopt_array( $ch, $options );
			curl_multi_add_handle( $multi_handle, $ch );
			$curl_handles[ $index ] = $ch;
		}

		$running = null;
		do {
			curl_multi_exec( $multi_handle, $running );
			curl_multi_select( $multi_handle );
		} while ( $running > 0 );

		foreach ( $curl_handles as $index => $ch ) {
			$content      = curl_multi_getcontent( $ch );
			$http_code    = curl_getinfo( $ch, CURLINFO_HTTP_CODE );
			$content_type = curl_getinfo( $ch, CURLINFO_CONTENT_TYPE );
			$error        = curl_error( $ch );

			if ( ! empty( $error ) || 0 === (int) $http_code ) {
				$responses[ $index ] = new WP_Error( 'curl_error', ! empty( $error ) ? $error : 'HTTP status code 0 (connection or TLS handshake failed)' );
			} else {
				$responses[ $index ] = array(
					'body'     => $content,
					'response' => array( 'code' => $http_code, 'message' => '' ),
					'headers'  => array( 'content-type' => is_string( $content_type ) ? $content_type : '' ),
				);
			}
			curl_multi_remove_handle( $multi_handle, $ch );
			curl_close( $ch );
		}

		curl_multi_close( $multi_handle );
		ksort( $responses );
		return $responses;
	}

	private static function process_downloaded_image_response( array $image_info, array|WP_Error $response ): ?int {
		if ( is_wp_error( $response ) || 200 !== wp_remote_retrieve_response_code( $response ) ) {
			return null;
		}

		$image_data = wp_remote_retrieve_body( $response );
		if ( empty( $image_data ) || strlen( $image_data ) > self::MAX_IMAGE_SIZE ) {
			return null;
		}

		$content_type = strtolower( trim( (string) wp_remote_retrieve_header( $response, 'content-type' ) ) );
		$extension    = self::get_extension_from_content_type( $content_type );
		if ( '' === $extension && ( '' === $content_type || str_starts_with( $content_type, 'application/octet-stream' ) ) ) {
			$detected  = function_exists( 'getimagesizefromstring' ) ? getimagesizefromstring( $image_data ) : false;
			$extension = self::get_extension_from_content_type( is_array( $detected ) ? (string) $detected['mime'] : '' );
		}
		if ( '' === $extension ) {
			return null;
		}

		$stable_hash = self::get_stable_image_hash( $image_info['url'] );
		$filename    = 'notion-image-' . $stable_hash . '.' . $extension;
		$upload      = wp_upload_bits( $filename, null, $image_data );
		if ( ! empty( $upload['error'] ) ) {
			Logger::error_log( '图片上传失败: ' . self::get_stable_image_url( $image_info['url'] ) . ' - ' . $upload['error'], 'Async Image' );
			return null;
		}

		$attachment_id = wp_insert_attachment(
			array(
				'post_mime_type' => wp_check_filetype( $filename )['type'],
				'post_title'     => ! empty( $image_info['caption'] ) ? $image_info['caption'] : 'Notion Image',
				'post_content'   => '',
				'post_excerpt'   => $image_info['caption'] ?? '',
				'post_status'    => 'inherit',
			),
			$upload['file'],
			0,
			true
		);
		if ( is_wp_error( $attachment_id ) ) {
			return null;
		}

		$image_functions = trailingslashit( ABSPATH ) . 'wp-admin/includes/image.php';
		if ( ! is_readable( $image_functions ) ) {
			wp_delete_attachment( $attachment_id, true );
			Logger::error_log( 'WordPress image metadata component is unavailable.', 'Async Image' );
			return null;
		}
		require_once $image_functions;
		wp_update_attachment_metadata( $attachment_id, wp_generate_attachment_metadata( $attachment_id, $upload['file'] ) );
		update_post_meta( $attachment_id, '_notion_image_hash', $stable_hash );
		update_post_meta( $attachment_id, '_notion_original_url', esc_url_raw( $image_info['url'] ) );
		update_post_meta( $attachment_id, '_notion_base_url', esc_url_raw( self::get_stable_image_url( $image_info['url'] ) ) );
		if ( ! empty( $image_info['caption'] ) ) {
			update_post_meta( $attachment_id, '_wp_attachment_image_alt', sanitize_text_field( $image_info['caption'] ) );
		}

		return $attachment_id;
	}

	public static function process_async_images( string $html, ?string $state_id = null, int $max_concurrent = self::DEFAULT_MAX_CONCURRENT ): string {
		$state = self::get_state_manager( $state_id );
		if ( ! $state['async_image_mode'] || ( empty( $state['pending_images'] ) && empty( $state['image_placeholders'] ) ) ) {
			return $html;
		}

		$start_time = microtime( true );
		if ( ! empty( $state['pending_images'] ) ) {
			self::batch_download_images( $state_id, $max_concurrent );
		}
		$processed_html = self::replace_image_placeholders( $html, $state_id );

		$state                       = self::get_state_manager( $state_id );
		$state['pending_images']     = array();
		$state['image_placeholders'] = array();
		$state['performance_stats']  = array_merge( self::empty_state_array()['performance_stats'], array( 'processing_time' => microtime( true ) - $start_time ) );
		self::update_state_manager( $state, $state_id );

		if ( function_exists( 'gc_collect_cycles' ) ) {
			gc_collect_cycles();
		}
		return $processed_html;
	}

	public static function replace_image_placeholders( string $html, ?string $state_id = null ): string {
		$state = self::get_state_manager( $state_id );
		if ( empty( $state['image_placeholders'] ) ) {
			return $html;
		}

		foreach ( $state['image_placeholders'] as $placeholder => $data ) {
			$replacement = ! empty( $data['attachment_id'] )
				? self::generate_wordpress_image_html( (int) $data['attachment_id'], $data['caption'] ?? '' )
				: self::generate_direct_image_html( $data['url'] ?? '', $data['caption'] ?? '' );
			$html        = str_replace( $placeholder, $replacement, $html );
		}
		return $html;
	}

	private static function generate_direct_image_html( string $url, string $caption = '' ): string {
		$html = '<figure class="notion-image"><img src="' . esc_url( $url ) . '" alt="' . ( '' !== $caption ? esc_attr( $caption ) : '' ) . '" loading="lazy">';
		if ( '' !== $caption ) {
			$html .= '<figcaption>' . esc_html( $caption ) . '</figcaption>';
		}
		return $html . '</figure>';
	}

	private static function generate_wordpress_image_html( int $attachment_id, string $fallback_caption ): string {
		$image_src = wp_get_attachment_image_src( $attachment_id, 'large' );
		if ( ! $image_src ) {
			return '<!-- 无法获取图片信息: 附件ID ' . $attachment_id . ' -->';
		}
		$image_alt     = get_post_meta( $attachment_id, '_wp_attachment_image_alt', true ) ?: $fallback_caption;
		$image_caption = wp_get_attachment_caption( $attachment_id ) ?: $fallback_caption;

		$html = '<figure class="wp-block-image size-large"><img src="' . esc_url( $image_src[0] ) . '" alt="' . esc_attr( $image_alt ) . '" class="wp-image-' . $attachment_id . '" width="' . $image_src[1] . '" height="' . $image_src[2] . '" loading="lazy">';
		if ( '' !== $image_caption ) {
			$html .= '<figcaption>' . esc_html( $image_caption ) . '</figcaption>';
		}
		return $html . '</figure>';
	}

	private static function is_notion_temp_url( string $url ): bool {
		$host = strtolower( (string) parse_url( $url, PHP_URL_HOST ) );
		if ( '' === $host ) {
			return false;
		}
		if ( defined( 'NTWP_INTEGRATION_TEST' ) && NTWP_INTEGRATION_TEST && false !== strpos( $url, 'X-Amz-Algorithm' ) ) {
			return true;
		}
		return 'secure.notion-static.com' === $host ||
			str_ends_with( $host, '.notion-static.com' ) ||
			'notion.so' === $host ||
			str_ends_with( $host, '.notion.so' ) ||
			( str_ends_with( $host, '.amazonaws.com' ) && false !== strpos( $host, 'prod-files-secure' ) );
	}

	private static function is_safe_download_url( string $url ): bool {
		return Attachment_Processor::is_safe_download_url( $url );
	}

	private static function get_stable_image_url( string $url ): string {
		$base_url = strtok( $url, '?' );
		return false !== $base_url ? $base_url : $url;
	}

	private static function get_stable_image_hash( string $url ): string {
		return md5( self::get_stable_image_url( $url ) );
	}

	private static function get_extension_from_content_type( string $content_type ): string {
		$normalized = trim( explode( ';', strtolower( trim( $content_type ) ) )[0] );
		return self::ALLOWED_IMAGE_MIMES[ $normalized ] ?? '';
	}

	public static function get_performance_stats(): array {
		return self::$performance_stats;
	}

	public static function get_queue_status( ?string $state_id = null ): array {
		$state = self::get_state_manager( $state_id );
		return array(
			'async_mode'     => $state['async_image_mode'],
			'pending_images' => count( $state['pending_images'] ),
			'placeholders'   => count( $state['image_placeholders'] ),
			'queue_details'  => $state['pending_images'],
		);
	}

	public static function reset( ?string $state_id = null ): void {
		if ( null === $state_id ) {
			self::$state_managers = array();
		} else {
			unset( self::$state_managers[ $state_id ] );
		}
		$now = time();
		foreach ( self::$state_managers as $id => $state ) {
			if ( $id !== self::$default_state_id && ( $now - $state['last_used'] ) > 3600 ) {
				unset( self::$state_managers[ $id ] );
			}
		}
	}

	public static function create_state( ?string $state_id = null ): string {
		$id                          = $state_id ?? 'state_' . uniqid();
		self::$state_managers[ $id ] = self::empty_state_array();
		return $id;
	}

	private static function get_existing_attachment_by_hash( string $hash ) {
		global $wpdb;
		$attachment_id = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_notion_image_hash' AND meta_value = %s LIMIT 1",
				$hash
			)
		);
		return $attachment_id ? intval( $attachment_id ) : false;
	}
}
