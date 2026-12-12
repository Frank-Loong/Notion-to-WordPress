<?php
declare(strict_types=1);

namespace NTWP\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Security {

	const DEFAULT_IFRAME_WHITELIST = array(
		'www.youtube.com',
		'www.youtube-nocookie.com',
		'youtu.be',
		'player.vimeo.com',
		'player.bilibili.com',
		'b23.tv',
		'v.qq.com',
	);

	public static function custom_kses( $content ) {
		$allowed_html = wp_kses_allowed_html( 'post' );
		foreach ( $allowed_html as $tag => $attributes ) {
			$allowed_html[ $tag ]['id'] = true;
		}

		$extensions = array(
			'pre'     => array( 'id' => true, 'class' => true, 'data-original-code' => true, 'data-mermaid' => true ),
			'div'     => array( 'id' => true, 'class' => true, 'style' => true, 'data-expression' => true, 'data-latex' => true, 'data-mermaid' => true ),
			'span'    => array( 'id' => true, 'class' => true, 'style' => true, 'data-expression' => true, 'data-latex' => true ),
			'iframe'  => array(
				'src' => true, 'width' => true, 'height' => true, 'frameborder' => true, 'allowfullscreen' => true,
				'allow' => true, 'scrolling' => true, 'border' => true, 'framespacing' => true, 'class' => true,
				'id' => true, 'loading' => true, 'referrerpolicy' => true, 'title' => true, 'type' => true, 'style' => true,
			),
			'input'   => array( 'type' => true, 'checked' => true, 'disabled' => true, 'class' => true ),
			'details' => array( 'class' => true, 'open' => true ),
			'summary' => array( 'class' => true ),
			'video'   => array( 'controls' => true, 'width' => true, 'height' => true, 'src' => true, 'poster' => true, 'preload' => true, 'playsinline' => true, 'class' => true, 'id' => true ),
			'audio'   => array( 'controls' => true, 'preload' => true, 'src' => true, 'class' => true, 'id' => true ),
			'source'  => array( 'src' => true, 'type' => true ),
		);
		foreach ( $extensions as $tag => $attrs ) {
			$allowed_html[ $tag ] = array_merge( $allowed_html[ $tag ] ?? array(), $attrs );
		}

		return self::filter_iframe_src( wp_kses( (string) $content, $allowed_html ) );
	}

	private static function filter_iframe_src( string $html ): string {
		return preg_replace_callback(
			'/<iframe\b[^>]*src=["\']([^"\']+)["\'][^>]*>(.*?)<\/iframe>/i',
			fn( array $matches ): string => self::is_iframe_url_allowed( $matches[1] ) ? $matches[0] : '',
			$html
		) ?? $html;
	}

	private static function get_allowed_iframe_hosts( string $whitelist_string ): array {
		$hosts = array_filter( array_map( 'trim', explode( ',', $whitelist_string ) ) );
		return empty( $hosts ) ? self::DEFAULT_IFRAME_WHITELIST : $hosts;
	}

	public static function is_iframe_url_allowed( string $url ): bool {
		$options          = get_option( 'notion_to_wordpress_options', array() );
		$whitelist_string = (string) ( $options['iframe_whitelist'] ?? '' );
		if ( trim( $whitelist_string ) === '*' ) {
			return true;
		}
		$allowed_hosts = self::get_allowed_iframe_hosts( $whitelist_string );
		$host          = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		$site_host     = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		return $host !== '' && ( $host === $site_host || in_array( $host, $allowed_hosts, true ) );
	}

	public static function is_safe_url( string $url ): bool {
		if ( ! filter_var( $url, FILTER_VALIDATE_URL ) ) {
			return false;
		}
		$parsed = wp_parse_url( $url );
		if ( ! $parsed || ! isset( $parsed['scheme'], $parsed['host'] ) ) {
			return false;
		}
		if ( ! in_array( $parsed['scheme'], array( 'http', 'https' ), true ) ) {
			return false;
		}
		$host = $parsed['host'];
		if ( in_array( $host, array( 'localhost', '127.0.0.1', '::1' ), true ) ) {
			return false;
		}
		if ( filter_var( $host, FILTER_VALIDATE_IP ) !== false && filter_var( $host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) === false ) {
			return false;
		}
		return true;
	}

	private static function translate_message( string $message ): string {
		return ( function_exists( 'did_action' ) && did_action( 'init' ) && function_exists( '__' ) )
			? __( $message, 'notion-to-wordpress' )
			: $message;
	}

	public static function validate_notion_api_key( string $api_key ): array {
		if ( $api_key !== trim( $api_key ) ) {
			return array( 'is_valid' => false, 'error_message' => self::translate_message( 'API Key不能包含首尾空白字符' ) );
		}
		$api_key = trim( $api_key );
		if ( '' === $api_key ) {
			return array( 'is_valid' => false, 'error_message' => self::translate_message( 'API Key不能为空' ) );
		}
		$len = strlen( $api_key );
		if ( $len < Validation_Rules::API_KEY_MIN_LENGTH || $len > Validation_Rules::API_KEY_MAX_LENGTH ) {
			return array(
				'is_valid'      => false,
				'error_message' => sprintf( self::translate_message( 'API Key长度必须在%1$d到%2$d个字符之间' ), Validation_Rules::API_KEY_MIN_LENGTH, Validation_Rules::API_KEY_MAX_LENGTH ),
			);
		}
		if ( ! preg_match( Validation_Rules::API_KEY_PATTERN, $api_key ) ) {
			return array( 'is_valid' => false, 'error_message' => self::translate_message( 'API Key只能包含字母、数字、下划线和连字符' ) );
		}
		return array( 'is_valid' => true, 'error_message' => '' );
	}

	private static function validate_uuid32( string $id, int $length, string $pattern, string $empty_msg, string $len_msg, string $format_msg ): array {
		$id = trim( $id );
		if ( '' === $id ) {
			return array( 'is_valid' => false, 'error_message' => $empty_msg );
		}
		$clean = str_replace( '-', '', $id );
		if ( strlen( $clean ) !== $length ) {
			return array( 'is_valid' => false, 'error_message' => sprintf( $len_msg, $length ) );
		}
		if ( ! preg_match( $pattern, $clean ) ) {
			return array( 'is_valid' => false, 'error_message' => $format_msg );
		}
		return array( 'is_valid' => true, 'error_message' => '' );
	}

	public static function validate_database_id( string $database_id ): array {
		return self::validate_uuid32(
			$database_id,
			Validation_Rules::DATABASE_ID_LENGTH,
			Validation_Rules::DATABASE_ID_PATTERN,
			__( 'Database ID不能为空', 'notion-to-wordpress' ),
			__( 'Database ID必须是%d位十六进制字符串', 'notion-to-wordpress' ),
			__( 'Database ID格式不正确，应为32位十六进制字符串', 'notion-to-wordpress' )
		);
	}

	public static function validate_notion_page_id( string $page_id ): array {
		return self::validate_uuid32(
			$page_id,
			Validation_Rules::PAGE_ID_LENGTH,
			Validation_Rules::PAGE_ID_PATTERN,
			__( 'Page ID不能为空', 'notion-to-wordpress' ),
			__( 'Page ID必须是%d位十六进制字符串', 'notion-to-wordpress' ),
			__( 'Page ID格式不正确，应为32位十六进制字符串', 'notion-to-wordpress' )
		);
	}

	public static function validate_batch( array $data, array $rules ): array {
		$errors   = array();
		$warnings = array();

		foreach ( $rules as $field => $rule_config ) {
			$value     = $data[ $field ] ?? '';
			$rule_type = $rule_config['type'] ?? '';
			$required  = filter_var( $rule_config['required'] ?? false, FILTER_VALIDATE_BOOL );
			if ( empty( $value ) ) {
				if ( $required ) {
					$errors[] = sprintf( __( '字段 %s 是必填的', 'notion-to-wordpress' ), $field );
				}
				continue;
			}

			switch ( $rule_type ) {
				case 'api_key':
				case 'database_id':
				case 'page_id':
					$method = 'api_key' === $rule_type ? 'validate_notion_api_key' : ( 'database_id' === $rule_type ? 'validate_database_id' : 'validate_notion_page_id' );
					$result = self::$method( (string) $value );
					if ( ! $result['is_valid'] ) {
						$errors[] = sprintf( __( '%1$s: %2$s', 'notion-to-wordpress' ), $field, $result['error_message'] );
					}
					break;
				case 'debug_level':
					if ( ! in_array( (int) $value, Validation_Rules::DEBUG_LEVELS, true ) ) {
						$errors[] = sprintf( __( '%s: 调试级别无效，必须在0-4之间', 'notion-to-wordpress' ), $field );
					}
					break;
				case 'sync_schedule':
					if ( ! in_array( $value, Validation_Rules::SYNC_SCHEDULES, true ) ) {
						$errors[] = sprintf( __( '%s: 同步计划选项无效', 'notion-to-wordpress' ), $field );
					}
					break;
				case 'iframe_whitelist':
					if ( '*' !== $value ) {
						foreach ( array_filter( array_map( 'trim', explode( ',', (string) $value ) ) ) as $domain ) {
							if ( ! filter_var( 'http://' . $domain, FILTER_VALIDATE_URL ) ) {
								$warnings[] = sprintf( __( '%1$s: 域名格式可能不正确: %2$s', 'notion-to-wordpress' ), $field, $domain );
							}
						}
					}
					break;
				case 'image_types':
					foreach ( array_filter( array_map( 'trim', explode( ',', (string) $value ) ) ) as $type ) {
						if ( ! in_array( $type, Validation_Rules::ALLOWED_IMAGE_TYPES, true ) ) {
							$warnings[] = sprintf( __( '%1$s: 图片类型可能不支持: %2$s', 'notion-to-wordpress' ), $field, $type );
						}
					}
					break;
				case 'database_id_list':
					if ( ! is_array( $value ) ) {
						$errors[] = sprintf( __( '%s: 附加数据库列表格式不正确', 'notion-to-wordpress' ), $field );
						break;
					}
					$line = 0;
					foreach ( $value as $entry ) {
						++$line;
						$entry_id = is_array( $entry ) ? (string) ( $entry['id'] ?? '' ) : (string) $entry;
						$result   = self::validate_database_id( $entry_id );
						if ( ! $result['is_valid'] ) {
							$errors[] = sprintf( __( '%1$s: 第%2$d行（%3$s）%4$s', 'notion-to-wordpress' ), $field, $line, $entry_id, $result['error_message'] );
						}
					}
					break;
				case 'url':
					if ( ! self::is_safe_url( (string) $value ) ) {
						$errors[] = sprintf( __( '%s: URL格式不正确或不安全', 'notion-to-wordpress' ), $field );
					}
					break;
				default:
					if ( sanitize_text_field( (string) $value ) !== $value ) {
						$warnings[] = sprintf( __( '%s: 输入内容已被清理', 'notion-to-wordpress' ), $field );
					}
					break;
			}
		}

		return array( 'is_valid' => empty( $errors ), 'errors' => $errors, 'warnings' => $warnings );
	}

	public static function validate_plugin_options( array $options ): array {
		return self::validate_batch(
			$options,
			array(
				'notion_api_key'      => array( 'type' => 'api_key', 'required' => false ),
				'notion_database_id'  => array( 'type' => 'database_id', 'required' => false ),
				'notion_databases'    => array( 'type' => 'database_id_list', 'required' => false ),
				'debug_level'         => array( 'type' => 'debug_level', 'required' => false ),
				'sync_schedule'       => array( 'type' => 'sync_schedule', 'required' => false ),
				'iframe_whitelist'    => array( 'type' => 'iframe_whitelist', 'required' => false ),
				'allowed_image_types' => array( 'type' => 'image_types', 'required' => false ),
			)
		);
	}
}
