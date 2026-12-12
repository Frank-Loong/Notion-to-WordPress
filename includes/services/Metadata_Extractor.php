<?php
declare(strict_types=1);

namespace NTWP\Services;

use NTWP\Core\Logger;
use NTWP\Core\Text_Processor;
use NTWP\Utils\Helper;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Metadata_Extractor {

	private static array $default_field_mapping = array(
		'title'          => 'Title,标题',
		'status'         => 'Status,状态',
		'post_type'      => 'Type,类型',
		'date'           => 'Date,日期',
		'excerpt'        => 'Summary,摘要,Excerpt',
		'featured_image' => 'Featured Image,特色图片',
		'categories'     => 'Categories,分类,Category',
		'tags'           => 'Tags,标签,Tag',
		'password'       => 'Password,密码',
	);

	public static function extract_page_metadata( array $page, array $field_mapping = array(), array $custom_field_mappings = array() ): array {
		$props = $page['properties'] ?? array();

		if ( ( $page['object'] ?? '' ) === 'page' ) {
			Logger::debug_log( '检测到page类型页面，使用专门的处理逻辑', 'Metadata Extraction' );
			return self::extract_page_type_metadata( $page, $field_mapping, $custom_field_mappings );
		}

		$field_mapping = self::resolve_field_mapping( $field_mapping, true );
		$metadata      = self::extract_basic_fields( $props, $field_mapping );

		if ( isset( $field_mapping['categories'] ) || isset( $field_mapping['tags'] ) ) {
			$metadata = self::extract_taxonomies( $props, $field_mapping, $metadata );
		}
		if ( ! empty( $custom_field_mappings ) ) {
			$metadata['custom_fields'] = self::extract_custom_fields( $props, $custom_field_mappings );
		}

		return $metadata;
	}

	private static function resolve_field_mapping( array $field_mapping, bool $merge_defaults ): array {
		if ( empty( $field_mapping ) ) {
			$options       = get_option( 'notion_to_wordpress_options', array() );
			$field_mapping = array_merge( self::$default_field_mapping, $options['field_mapping'] ?? array() );
		} elseif ( $merge_defaults ) {
			$field_mapping = array_merge( self::$default_field_mapping, $field_mapping );
		}

		foreach ( $field_mapping as $key => $value ) {
			if ( is_string( $value ) ) {
				$field_mapping[ $key ] = array_map( 'trim', explode( ',', $value ) );
			} elseif ( ! is_array( $value ) ) {
				$field_mapping[ $key ] = array( $value );
			}
		}
		return $field_mapping;
	}

	private static function extract_basic_fields( array $props, array $field_mapping ): array {
		$get = static fn( string $key, string $type, ?string $sub = null, $default = '' ) => isset( $field_mapping[ $key ] ) && is_array( $field_mapping[ $key ] )
			? self::get_property_value( $props, $field_mapping[ $key ], $type, $sub, $default )
			: $default;

		$post_type_val = $get( 'post_type', 'select', 'name', 'post' );

		$metadata = array(
			'title'          => $get( 'title', 'title', 'plain_text', '' ),
			'status'         => 'draft',
			'post_type'      => Helper::normalize_post_type( is_string( $post_type_val ) ? $post_type_val : 'post' ),
			'date'           => $get( 'date', 'date', 'start', '' ),
			'excerpt'        => $get( 'excerpt', 'rich_text', 'plain_text', '' ),
			'featured_image' => $get( 'featured_image', 'files', 'url', '' ),
		);

		$status_val = $get( 'status', 'select', 'name', '' ) ?: $get( 'status', 'status', 'name', '' );
		if ( $status_val ) {
			$metadata['status'] = Helper::normalize_post_status( trim( $status_val ) );
		}

		$password_val = $get( 'password', 'rich_text', 'plain_text', '' ) ?: $get( 'password', 'title', 'plain_text', '' );
		if ( ! empty( $password_val ) ) {
			$metadata['password'] = trim( $password_val );
			if ( 'draft' === $metadata['status'] ) {
				$metadata['status'] = 'publish';
			}
		}

		Logger::debug_log(
			sprintf(
				'Notion页面状态: %s, 密码: %s, 转换为WordPress状态: %s, 密码保护: %s',
				$status_val ?: 'null',
				! empty( $password_val ) ? '***' : 'null',
				$metadata['status'],
				! empty( $metadata['password'] ) ? '是' : '否'
			),
			'Status Processing'
		);

		return $metadata;
	}

	private static function extract_taxonomies( array $props, array $field_mapping, array $metadata ): array {
		if ( isset( $field_mapping['categories'] ) && is_array( $field_mapping['categories'] ) ) {
			$categories_prop = self::get_property_value( $props, $field_mapping['categories'], 'multi_select' );
			if ( $categories_prop ) {
				$categories = array();
				foreach ( $categories_prop as $category ) {
					if ( ! function_exists( 'get_term_by' ) || ! function_exists( 'wp_create_term' ) ) {
						$categories[] = $category['name'];
						continue;
					}
					$term = get_term_by( 'name', $category['name'], 'category' );
					if ( ! $term ) {
						$term_data = wp_create_term( $category['name'], 'category' );
						if ( ! is_wp_error( $term_data ) ) {
							$categories[] = $term_data['term_id'];
						}
					} else {
						$categories[] = $term->term_id;
					}
				}
				$metadata['categories'] = array_filter( $categories );
			}
		}

		if ( isset( $field_mapping['tags'] ) && is_array( $field_mapping['tags'] ) ) {
			$tags_prop = self::get_property_value( $props, $field_mapping['tags'], 'multi_select' );
			if ( $tags_prop ) {
				$metadata['tags'] = array_column( $tags_prop, 'name' );
			}
		}

		return $metadata;
	}

	private static function extract_custom_fields( array $props, array $custom_field_mappings ): array {
		$custom_fields = array();
		foreach ( $custom_field_mappings as $mapping ) {
			$notion_property = $mapping['notion_property'] ?? '';
			$wp_field        = $mapping['wp_field'] ?? '';
			$field_type      = $mapping['field_type'] ?? 'text';
			if ( empty( $notion_property ) || empty( $wp_field ) ) {
				continue;
			}
			$value = self::extract_custom_field_value( $props, array_map( 'trim', explode( ',', $notion_property ) ), $field_type );
			if ( null !== $value ) {
				$custom_fields[ $wp_field ] = $value;
			}
		}
		return $custom_fields;
	}

	private static function extract_custom_field_value( array $props, array $property_names, string $field_type ) {
		switch ( $field_type ) {
			case 'text':
				return self::get_property_value( $props, $property_names, 'rich_text', 'plain_text' );
			case 'number':
				return self::get_property_value( $props, $property_names, 'number' );
			case 'date':
				return self::get_property_value( $props, $property_names, 'date', 'start' );
			case 'checkbox':
				return self::get_property_value( $props, $property_names, 'checkbox' );
			case 'select':
				return self::get_property_value( $props, $property_names, 'select', 'name' );
			case 'multi_select':
				$values = self::get_property_value( $props, $property_names, 'multi_select' );
				return $values ? implode( ',', array_column( $values, 'name' ) ) : null;
			case 'url':
				return self::get_property_value( $props, $property_names, 'url' );
			case 'email':
				return self::get_property_value( $props, $property_names, 'email' );
			case 'phone':
				return self::get_property_value( $props, $property_names, 'phone_number' );
			case 'rich_text':
				$rich_text = self::get_property_value( $props, $property_names, 'rich_text' );
				return $rich_text ? Text_Processor::extract_rich_text_complete( $rich_text ) : null;
			default:
				return null;
		}
	}

	private static function get_property_value( array $props, array $names, string $type, ?string $key = null, $default = null ) {
		foreach ( $names as $name ) {
			if ( isset( $props[ $name ][ $type ] ) ) {
				return self::extract_property_value( $props[ $name ][ $type ], $type, $key, $default );
			}
			foreach ( $props as $prop_name => $prop_data ) {
				if ( 0 === strcasecmp( $prop_name, $name ) && isset( $prop_data[ $type ] ) ) {
					return self::extract_property_value( $prop_data[ $type ], $type, $key, $default );
				}
			}
		}
		return $default;
	}

	private static function extract_property_value( $prop, string $type, ?string $key = null, $default = null ) {
		if ( 'url' === $key && 'files' === $type ) {
			return $prop[0]['file']['url'] ?? $prop[0]['external']['url'] ?? $default;
		}
		if ( ! $key ) {
			return $prop;
		}
		if ( is_array( $prop ) && isset( $prop[ $key ] ) ) {
			return $prop[ $key ];
		}
		if ( is_array( $prop ) && isset( $prop[0][ $key ] ) ) {
			return $prop[0][ $key ];
		}
		return $default;
	}

	private static function extract_page_type_metadata( array $page, array $field_mapping = array(), array $custom_field_mappings = array() ): array {
		$metadata = array(
			'title'          => self::extract_page_title( $page ),
			'status'         => 'publish',
			'post_type'      => 'post',
			'date'           => $page['created_time'] ?? '',
			'excerpt'        => '',
			'featured_image' => '',
			'categories'     => array(),
			'tags'           => array(),
		);

		$props = $page['properties'] ?? array();
		if ( ! empty( $props ) ) {
			$normalized          = self::resolve_field_mapping( $field_mapping, false );
			$additional_metadata = self::extract_basic_fields( $props, $normalized );
			$page_title          = $metadata['title'];
			$metadata            = array_merge( $metadata, $additional_metadata );
			if ( empty( $additional_metadata['title'] ) ) {
				$metadata['title'] = $page_title;
			}

			// Notion database 里的页面 object 恒为 'page'，该分支此前直接返回，
			// 从未调用 extract_taxonomies()，导致分类/标签全部丢失。
			// 这里单独用「合并默认值」的映射解析分类/标签：显式留空的映射保持留空，
			// 完全缺失的键回落到默认属性名，与非 page 分支行为一致，且不改变基础字段的现有取值。
			$taxonomy_mapping = self::resolve_field_mapping( $field_mapping, true );
			if ( isset( $taxonomy_mapping['categories'] ) || isset( $taxonomy_mapping['tags'] ) ) {
				$metadata = self::extract_taxonomies( $props, $taxonomy_mapping, $metadata );
			}
		}
		if ( ! empty( $custom_field_mappings ) && ! empty( $props ) ) {
			$metadata['custom_fields'] = self::extract_custom_fields( $props, $custom_field_mappings );
		}

		Logger::debug_log( sprintf( 'Page类型元数据提取完成，标题: %s', $metadata['title'] ), 'Metadata Extraction' );
		return $metadata;
	}

	private static function extract_page_title( array $page ): string {
		$candidates = array(
			$page['properties']['title']['title'][0]['plain_text'] ?? null,
			$page['properties']['Name']['title'][0]['plain_text'] ?? null,
			is_string( $page['title'] ?? null ) ? $page['title'] : null,
		);
		foreach ( $candidates as $candidate ) {
			if ( is_string( $candidate ) && '' !== trim( $candidate ) ) {
				return trim( $candidate );
			}
		}

		if ( isset( $page['url'] ) ) {
			$title = basename( (string) ( parse_url( $page['url'], PHP_URL_PATH ) ?? '' ) );
			if ( ! empty( $title ) && '/' !== $title ) {
				return ucfirst( str_replace( array( '-', '_' ), ' ', $title ) );
			}
		}

		return sprintf( 'Page %s', substr( $page['id'] ?? 'unknown', -8 ) );
	}
}
