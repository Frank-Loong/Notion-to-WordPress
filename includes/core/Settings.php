<?php
declare(strict_types=1);

namespace Foldship\Core;

use Foldship\Framework\I18n;
use Foldship\Services\Database_Config;
use Foldship\Utils\Helper;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The settings: their defaults, the values they allow, and the only place that stores them. */
class Settings {

	public const OPTION = 'foldship_options';

	/** Fields of a post, and the names their Notion properties usually have. */
	public const FIELD_NAMES = array(
		'title'           => 'Title,标题',
		'status'          => 'Status,状态',
		'post_type'       => 'Type,类型',
		'date'            => 'Date,日期',
		'slug'            => 'Slug,别名',
		'author'          => 'Author,作者',
		'excerpt'         => 'Summary,摘要,Excerpt',
		'featured_image'  => 'Featured Image,特色图片',
		'categories'      => 'Categories,分类,Category',
		'tags'            => 'Tags,标签,Tag',
		'password'        => 'Password,密码',
		'sticky'          => 'Sticky,置顶,Pinned',
		'comments'        => 'Comments,评论',
		'language'        => 'Language,语言',
		'translations'    => 'Translations,译文',
		'seo_title'       => 'SEO Title,SEO 标题',
		'seo_description' => 'SEO Description,SEO 描述',
		'seo_keyword'     => 'Focus Keyword,焦点关键词',
		'price'           => 'Price,价格',
		'sale_price'      => 'Sale Price,促销价',
		'sku'             => 'SKU,货号',
		'stock'           => 'Stock,库存',
		'gallery'         => 'Gallery,图集',
	);

	/** Those of them that only products of WooCommerce have. */
	public const PRODUCT_FIELDS = array( 'price', 'sale_price', 'sku', 'stock', 'gallery' );

	/** Values of the status property by the status of the post. All others save a draft. */
	public const STATUS_NAMES = array(
		'publish' => 'Published,Publish,Public,Live,已发布,公开,上线',
		'pending' => 'Pending,Pending Review,待审,待审核',
		'private' => 'Private,私密',
	);

	/** How a Notion property is stored in a custom field. */
	public const FIELD_TYPES = array( 'text', 'number', 'date', 'checkbox', 'multi_select', 'rich_text', 'file', 'taxonomy' );

	public const DATABASE_VIEWS = array( 'table', 'board', 'gallery', 'list', 'calendar', 'timeline' );

	private const SWITCHES = array(
		'cron_incremental_sync',
		'cron_check_deletions',
		'webhook_enabled',
		'webhook_incremental_sync',
		'webhook_check_deletions',
		'webhook_signature_verification',
		'adopt_posts',
		'store_external_images',
		'compress_images',
		'cover_images',
		'embedded_database_tabs',
		// github:start
		'enable_cdn',
		// github:end
		'failure_mail',
		'notify_published',
		'notify_failed',
		'delete_on_uninstall',
	);

	private const CHOICES = array(
		'sync_schedule'          => array( 'foldship_ten_minutes', 'hourly', 'twicedaily', 'daily', 'weekly', 'biweekly', 'monthly', 'manual' ),
		'deletion_action'        => array( 'trash', 'draft' ),
		'unpublished_pages'      => array( 'draft', 'skip' ),
		'output_format'          => array( 'classic', 'gutenberg' ),
		'embedded_database_view' => array( 'auto', 'table', 'board', 'gallery', 'list', 'calendar', 'timeline' ),
		// github:start
		'cdn_provider'           => array( 'jsdelivr', 'unpkg', 'cdnjs', 'custom' ),
		// github:end
		'debug_level'            => array( 0, 1, 2, 3, 4 ),
		'log_retention_days'     => array( 7, 14, 30, 60, 0 ),
	);

	/** @return array<string, mixed> */
	public static function defaults(): array {
		return array(
			'notion_api_key'                 => '',
			'databases'                      => array(),
			'sync_schedule'                  => 'foldship_ten_minutes',
			'cron_incremental_sync'          => 1,
			'cron_check_deletions'           => 1,
			'deletion_action'                => 'trash',
			'failure_mail'                   => 1,
			'notify_url'                     => '',
			'notify_published'               => 1,
			'notify_failed'                  => 1,
			'webhook_enabled'                => 0,
			'webhook_token'                  => '',
			'webhook_verify_token'           => '',
			'webhook_incremental_sync'       => 1,
			'webhook_check_deletions'        => 1,
			'webhook_signature_verification' => 1,
			'webhook_ip_whitelist'           => '',
			'field_mapping'                  => self::FIELD_NAMES,
			'status_names'                   => self::STATUS_NAMES,
			'unpublished_pages'              => 'draft',
			'adopt_posts'                    => 0,
			'address_property'               => '',
			'custom_field_mappings'          => array(),
			'output_format'                  => 'classic',
			'store_external_images'          => 0,
			'compress_images'                => 0,
			'cover_images'                   => 0,
			'file_store'                     => '',
			'embedded_database_view'         => 'auto',
			'embedded_database_tabs'         => 0,
			'embedded_database_views'        => array(),
			'embedded_database_view_ids'     => array(),
			'placed_databases'               => array(),
			'iframe_whitelist'               => implode( ', ', Security::DEFAULT_IFRAME_WHITELIST ),
			// github:start
			'enable_cdn'                     => 0,
			'cdn_provider'                   => 'jsdelivr',
			'custom_cdn_url'                 => '',
			// github:end
			'concurrent_requests'            => 5,
			'debug_level'                    => Logger::DEBUG_LEVEL_ERROR,
			'log_retention_days'             => 30,
			'plugin_language'                => 'auto',
			'delete_on_uninstall'            => 0,
		);
	}

	/** @return array<string, mixed> */
	public static function all(): array {
		$stored   = get_option( self::OPTION, array() );
		$settings = array_merge( self::defaults(), is_array( $stored ) ? $stored : array() );
		// Settings saved by an earlier version lack the newer entries.
		$settings['status_names']  = (array) $settings['status_names'] + self::STATUS_NAMES;
		$settings['field_mapping'] = (array) $settings['field_mapping'] + self::FIELD_NAMES;
		if ( self::has_fixed_key() ) {
			$settings['notion_api_key'] = trim( (string) constant( 'FOLDSHIP_API_KEY' ) );
		}
		return $settings;
	}

	/** Whether wp-config.php contains the key, so that it is not in the database. */
	public static function has_fixed_key(): bool {
		return defined( 'FOLDSHIP_API_KEY' ) && '' !== trim( (string) constant( 'FOLDSHIP_API_KEY' ) );
	}

	/** @return mixed */
	public static function get( string $name ) {
		return self::all()[ $name ] ?? null;
	}

	/** @param array<string, mixed> $changes Settings to change; the others stay as another request may just have saved them. */
	public static function update( array $changes ): void {
		wp_cache_delete( self::OPTION, 'options' );
		wp_cache_delete( 'alloptions', 'options' );
		$stored = get_option( self::OPTION, array() );
		update_option( self::OPTION, array_merge( is_array( $stored ) ? $stored : array(), $changes ) );
	}

	/** Whether the plugin knows what to sync, and how to read it. */
	public static function is_configured(): bool {
		return '' !== self::get( 'notion_api_key' ) && array() !== Database_Config::all();
	}

	public static function is_api_key( string $value ): bool {
		return 1 === preg_match( '/^[A-Za-z0-9_-]{30,80}$/', $value );
	}

	// ==================== Form ====================

	/**
	 * Turn a submitted form into settings.
	 *
	 * @param array<string, mixed> $form Unslashed input.
	 * @return array<string, mixed>|WP_Error Settings to store. The error data is the ID of the field to correct.
	 */
	public static function from_form( array $form ) {
		$settings = array();
		$api_key  = self::has_fixed_key() ? '' : self::text( $form, 'notion_api_key' );
		if ( ! empty( $form['clear_api_key'] ) ) {
			$settings['notion_api_key'] = '';
		} elseif ( '' !== $api_key ) {
			// The page never shows the key, so an empty field means "unchanged".
			if ( ! self::is_api_key( $api_key ) ) {
				return new WP_Error( 'invalid', __( 'This does not look like a key. Copy the complete API token from your connection in Notion.', 'foldship' ), 'notion_api_key' );
			}
			$settings['notion_api_key'] = $api_key;
		}

		$settings['databases'] = self::databases( self::rows( $form, 'databases' ) );
		if ( is_wp_error( $settings['databases'] ) ) {
			return $settings['databases'];
		}
		$views = self::embedded_views( self::rows( $form, 'embedded_views' ) );
		if ( is_wp_error( $views ) ) {
			return $views;
		}
		$settings += $views;

		$settings['placed_databases'] = array();
		foreach ( self::rows( $form, 'placed_databases' ) as $index => $row ) {
			$link    = self::text( $row, 'link' );
			$address = self::view_address( $link );
			if ( '' !== $address ) {
				$settings['placed_databases'][] = $address;
			} elseif ( '' !== $link ) {
				return new WP_Error( 'invalid', __( 'This is not a Notion link. Paste the link of a database or page, or its 32-character ID.', 'foldship' ), 'placed_databases_' . sanitize_key( (string) $index ) . '_link' );
			}
		}
		$settings['placed_databases'] = array_values( array_unique( $settings['placed_databases'] ) );

		foreach ( self::SWITCHES as $name ) {
			$settings[ $name ] = empty( $form[ $name ] ) ? 0 : 1;
		}
		foreach ( self::CHOICES as $name => $allowed ) {
			$by_text           = array_combine( array_map( 'strval', $allowed ), $allowed );
			$settings[ $name ] = $by_text[ self::text( $form, $name ) ] ?? self::defaults()[ $name ];
		}

		$settings['notify_url'] = esc_url_raw( self::text( $form, 'notify_url' ), array( 'https' ) );
		if ( '' === $settings['notify_url'] && '' !== self::text( $form, 'notify_url' ) ) {
			return new WP_Error( 'invalid', __( 'Enter an address that starts with https://.', 'foldship' ), 'notify_url' );
		}
		$settings['file_store'] = rtrim( esc_url_raw( self::text( $form, 'file_store' ), array( 'https' ) ), '/' );
		if ( '' === $settings['file_store'] && '' !== self::text( $form, 'file_store' ) ) {
			return new WP_Error( 'invalid', __( 'Enter an address that starts with https://.', 'foldship' ), 'file_store' );
		}
		$settings['concurrent_requests']   = max( 1, min( 10, (int) self::text( $form, 'concurrent_requests' ) ) );
		$language                          = self::text( $form, 'plugin_language' );
		$settings['plugin_language']       = isset( I18n::LANGUAGES[ $language ] ) ? $language : 'auto';
		$settings['address_property']      = self::text( $form, 'address_property' );
		$settings['iframe_whitelist']      = sanitize_textarea_field( is_scalar( $form['iframe_whitelist'] ?? null ) ? (string) $form['iframe_whitelist'] : '' );
		$settings['webhook_ip_whitelist']  = self::text( $form, 'webhook_ip_whitelist' );
		$settings['custom_field_mappings'] = self::custom_fields( self::rows( $form, 'custom_field_mappings' ) );
		$settings['field_mapping']         = array();
		$names                             = is_array( $form['field_mapping'] ?? null ) ? $form['field_mapping'] : array();
		// Names of fields that the page did not show, because WooCommerce is off, stay as they are.
		$stored = array_intersect_key( (array) self::get( 'field_mapping' ), array_flip( self::PRODUCT_FIELDS ) );
		foreach ( self::FIELD_NAMES as $field => $default ) {
			$settings['field_mapping'][ $field ] = isset( $names[ $field ] ) ? self::text( $names, $field ) : ( $stored[ $field ] ?? $default );
		}
		$names = is_array( $form['status_names'] ?? null ) ? $form['status_names'] : array();
		foreach ( self::STATUS_NAMES as $status => $default ) {
			$settings['status_names'][ $status ] = isset( $names[ $status ] ) ? self::text( $names, $status ) : $default;
		}
		// github:start
		$settings['custom_cdn_url'] = esc_url_raw( self::text( $form, 'custom_cdn_url' ), array( 'https' ) );
		if ( 'custom' === $settings['cdn_provider'] && $settings['enable_cdn'] && '' === $settings['custom_cdn_url'] ) {
			return new WP_Error( 'invalid', __( 'Enter a custom CDN address that starts with https://.', 'foldship' ), 'custom_cdn_url' );
		}
		// github:end
		return $settings;
	}

	/**
	 * @param array<int|string, array<string, mixed>> $rows
	 * @return array<int, array<string, mixed>>|WP_Error
	 */
	private static function databases( array $rows ) {
		$databases = array();
		foreach ( $rows as $index => $row ) {
			$value = self::text( $row, 'id' );
			$id    = Database_Config::parse_id( $value );
			if ( '' === $value ) {
				continue;
			}
			if ( '' === $id ) {
				return new WP_Error( 'invalid', __( 'This is not a Notion link. Paste the link of a database or page, or its 32-character ID.', 'foldship' ), 'databases_' . sanitize_key( (string) $index ) . '_id' );
			}
			$databases[ $id ] = array(
				'id'            => $id,
				'name'          => self::text( $row, 'name' ),
				'post_type'     => Helper::normalize_post_type( self::text( $row, 'post_type' ) ),
				'post_status'   => 'publish' === self::text( $row, 'post_status' ) ? 'publish' : 'draft',
				'filters'       => array(),
				'field_mapping' => array(),
			);
			foreach ( self::rows( $row, 'filters' ) as $filter ) {
				if ( '' !== self::text( $filter, 'property' ) ) {
					$databases[ $id ]['filters'][] = array(
						'property' => self::text( $filter, 'property' ),
						'value'    => self::text( $filter, 'value' ),
						'not'      => '1' === self::text( $filter, 'not' ),
					);
				}
			}
			$names = is_array( $row['field_mapping'] ?? null ) ? $row['field_mapping'] : array();
			foreach ( array_keys( self::FIELD_NAMES ) as $field ) {
				if ( '' !== self::text( $names, $field ) ) {
					$databases[ $id ]['field_mapping'][ $field ] = self::text( $names, $field );
				}
			}
		}
		return array_values( $databases );
	}

	/** The part of a link to a Notion database that matters: its ID, and that of the view, if there is one. Empty for other links. */
	public static function view_address( string $link ): string {
		// The editor writes "&" as an entity.
		$link = html_entity_decode( $link, ENT_QUOTES );
		$id   = Database_Config::parse_id( $link );
		return '' !== $id && preg_match( '/[?&]v=([a-f0-9-]{32,36})/i', $link, $match ) ? $id . '?v=' . Database_Config::normalize_hex_id( $match[1] ) : $id;
	}

	/**
	 * The link of a Notion view names both the database and the view.
	 *
	 * @param array<int|string, array<string, mixed>> $rows
	 * @return array{embedded_database_views: array<string, string>, embedded_database_view_ids: array<string, string>}|WP_Error
	 */
	private static function embedded_views( array $rows ) {
		$layouts = array();
		$views   = array();
		foreach ( $rows as $index => $row ) {
			$link = self::text( $row, 'link' );
			$id   = Database_Config::parse_id( $link );
			if ( '' === $link ) {
				continue;
			}
			if ( '' === $id ) {
				return new WP_Error( 'invalid', __( 'The link of an inline database is not valid.', 'foldship' ), 'embedded_views_' . sanitize_key( (string) $index ) . '_link' );
			}
			if ( in_array( $row['view'] ?? '', self::DATABASE_VIEWS, true ) ) {
				$layouts[ $id ] = $row['view'];
			}
			if ( preg_match( '/[?&]v=([a-f0-9-]{32,36})/i', $link, $match ) ) {
				$views[ $id ] = Database_Config::normalize_hex_id( $match[1] );
			}
		}
		return array(
			'embedded_database_views'    => $layouts,
			'embedded_database_view_ids' => $views,
		);
	}

	/**
	 * @param array<int|string, array<string, mixed>> $rows
	 * @return array<int, array{notion_property: string, wp_field: string, field_type: string}>
	 */
	private static function custom_fields( array $rows ): array {
		$fields = array();
		foreach ( $rows as $row ) {
			$property = self::text( $row, 'notion_property' );
			$field    = self::text( $row, 'wp_field' );
			$type     = self::text( $row, 'field_type' );
			if ( '' !== $property && '' !== $field ) {
				$fields[] = array(
					'notion_property' => $property,
					'wp_field'        => $field,
					'field_type'      => in_array( $type, self::FIELD_TYPES, true ) ? $type : 'text',
				);
			}
		}
		return $fields;
	}

	/**
	 * @param array<string, mixed> $form
	 * @return array<int|string, array<string, mixed>>
	 */
	private static function rows( array $form, string $name ): array {
		return array_filter( is_array( $form[ $name ] ?? null ) ? $form[ $name ] : array(), 'is_array' );
	}

	/** @param array<string, mixed> $form */
	private static function text( array $form, string $name ): string {
		return isset( $form[ $name ] ) && is_scalar( $form[ $name ] ) ? trim( sanitize_text_field( (string) $form[ $name ] ) ) : '';
	}
}
