<?php
declare(strict_types=1);

namespace Foldship\Handlers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Stores custom fields the way Advanced Custom Fields, Meta Box or Pods expects it, if one of them has the field. */
final class Custom_Fields {

	/** Meta Box fields that hold files of the media library. */
	private const META_BOX_FILES = array( 'single_image', 'image_advanced', 'image_upload', 'plupload_image', 'file_advanced', 'file_upload', 'video', 'image', 'file' );

	/** @param array<string, mixed> $values Keyed by field name. Empty strings clear a field. Files are attachment IDs. */
	public static function write( int $post_id, array $values ): void {
		foreach ( array( 'write_acf', 'write_meta_box', 'write_pods' ) as $plugin ) {
			if ( ! $values ) {
				return;
			}
			$values = self::$plugin( $post_id, $values );
		}
		foreach ( $values as $name => $value ) {
			Field_Writer::write_meta( $post_id, (string) $name, $value );
		}
	}

	/**
	 * @param array<string, mixed> $values
	 * @return array<string, mixed> Fields that do not belong to this plugin.
	 */
	private static function write_acf( int $post_id, array $values ): array {
		if ( ! function_exists( 'acf_get_field_groups' ) || ! function_exists( 'acf_get_fields' ) || ! function_exists( 'update_field' ) ) {
			return $values;
		}
		foreach ( acf_get_field_groups( array( 'post_id' => $post_id ) ) as $group ) {
			foreach ( acf_get_fields( $group ) as $field ) {
				$name = (string) ( $field['name'] ?? '' );
				if ( ! isset( $values[ $name ] ) ) {
					continue;
				}
				$value = $values[ $name ];
				unset( $values[ $name ] );
				if ( 'date_picker' === $field['type'] || 'date_time_picker' === $field['type'] ) {
					$value = self::local_time( $value, 'date_picker' === $field['type'] ? 'Ymd' : 'Y-m-d H:i:s' );
				} elseif ( 'checkbox' === $field['type'] || ! empty( $field['multiple'] ) ) {
					$value = self::to_list( $value );
				}
				update_field( $field['key'], wp_slash( $value ), $post_id );
			}
		}
		return $values;
	}

	/**
	 * @param array<string, mixed> $values
	 * @return array<string, mixed> Fields that do not belong to this plugin.
	 */
	private static function write_meta_box( int $post_id, array $values ): array {
		if ( ! function_exists( 'rwmb_get_field_settings' ) || ! function_exists( 'rwmb_set_meta' ) ) {
			return $values;
		}
		foreach ( $values as $name => $value ) {
			$field = rwmb_get_field_settings( $name, array(), $post_id );
			// The terms of a taxonomy field belong to the post, see "Taxonomy" in the settings.
			if ( ! is_array( $field ) || 'taxonomy' === $field['type'] ) {
				continue;
			}
			unset( $values[ $name ] );
			if ( in_array( $field['type'], self::META_BOX_FILES, true ) && '' !== $value && ! is_numeric( $value ) ) {
				continue;
			}
			if ( 'date' === $field['type'] || 'datetime' === $field['type'] ) {
				// Meta Box makes the timestamp from the local time, as in the editor.
				$is_timestamp = ! empty( $field['timestamp'] );
				$value        = self::local_time( $value, $is_timestamp ? 'Y-m-d H:i:s' : $field['php_format'] );
				$value        = '' === $value && $is_timestamp ? array( 'timestamp' => '' ) : $value;
			} elseif ( 'file_input' === $field['type'] && is_int( $value ) ) {
				$value = (string) wp_get_attachment_url( $value );
			} elseif ( ! empty( $field['multiple'] ) || ! empty( $field['clone'] ) ) {
				$value = self::to_list( $value );
			}
			rwmb_set_meta( $post_id, $name, wp_slash( $value ) );
		}
		return $values;
	}

	/**
	 * @param array<string, mixed> $values
	 * @return array<string, mixed> Fields that do not belong to this plugin.
	 */
	private static function write_pods( int $post_id, array $values ): array {
		if ( ! defined( 'PODS_VERSION' ) || ! function_exists( 'pods' ) || ! function_exists( 'pods_api' ) ) {
			return $values;
		}
		$type = (string) get_post_type( $post_id );
		if ( ! pods_api()->load_pod( array( 'name' => $type ), false ) ) {
			return $values;
		}
		$pod  = pods( $type, $post_id );
		$data = array();
		foreach ( $values as $name => $value ) {
			$field = $pod->fields( $name );
			if ( ! $field ) {
				continue;
			}
			unset( $values[ $name ] );
			if ( 'file' === $field['type'] && '' !== $value && ! is_numeric( $value ) ) {
				continue;
			}
			if ( 'date' === $field['type'] || 'datetime' === $field['type'] ) {
				$value = self::local_time( $value, 'date' === $field['type'] ? 'Y-m-d' : 'Y-m-d H:i:s' );
			} elseif ( 'pick' === $field['type'] && 'multi' === ( $field['pick_format_type'] ?? '' ) ) {
				$value = self::to_list( $value );
			}
			$data[ $name ] = $value;
		}
		if ( $data ) {
			$pod->save( $data );
		}
		return $values;
	}

	/** @param mixed $value Date from Notion, in any time zone. */
	private static function local_time( $value, string $format ): string {
		$time = '' === $value ? false : date_create_immutable( (string) $value, wp_timezone() );
		return $time ? $time->setTimezone( wp_timezone() )->format( $format ) : '';
	}

	/**
	 * @param mixed $value
	 * @return array<int, mixed>
	 */
	private static function to_list( $value ): array {
		if ( '' === $value ) {
			return array();
		}
		return is_string( $value ) ? explode( ',', $value ) : array( $value );
	}
}
