<?php
declare(strict_types=1);

namespace Foldship\Handlers;

use Foldship\Services\Attachment_Processor;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Gives products of WooCommerce what other posts do not have: a price, a stock and more pictures. */
final class Product_Writer {

	/** Stock in Notion when it was last written. Sales change the one in the shop. */
	private const META_STOCK = '_notion_stock';

	public static function is_available(): bool {
		return function_exists( 'wc_get_product' );
	}

	/**
	 * @param array<string, mixed> $values Entries of Settings::PRODUCT_FIELDS, as far as the database has them.
	 * @throws \RuntimeException When another product has the same SKU. Everything else is stored by then.
	 */
	public static function write( int $post_id, array $values, string $title ): void {
		$product = wc_get_product( $post_id );
		if ( ! $product ) {
			return;
		}
		// The prices of a product with variations are those of its variations.
		if ( ! $product->is_type( array( 'variable', 'grouped' ) ) ) {
			if ( isset( $values['price'] ) ) {
				$product->set_regular_price( $values['price'] );
			}
			if ( isset( $values['sale_price'] ) ) {
				$product->set_sale_price( $values['sale_price'] );
			}
		}
		if ( isset( $values['gallery'] ) ) {
			$images = array_map( static fn( string $url ): int => Attachment_Processor::resolve_attachment( $url, '', $title, 'image', true ), $values['gallery'] );
			$product->set_gallery_image_ids( array_values( array_unique( array_filter( $images ) ) ) );
		}
		if ( isset( $values['stock'] ) ) {
			self::set_stock( $product, $post_id, $values['stock'] );
		}
		$problem = null;
		if ( isset( $values['sku'] ) && $values['sku'] !== $product->get_sku( 'edit' ) ) {
			try {
				$product->set_sku( $values['sku'] );
			} catch ( \WC_Data_Exception $error ) {
				$problem = $error;
			}
		}

		// WooCommerce needs this even without a new value, to list the product. It notes the time, but the last edit was in Notion.
		$post = get_post( $post_id );
		$product->save();
		if ( $post ) {
			global $wpdb;
			$wpdb->update(
				$wpdb->posts,
				array(
					'post_modified'     => $post->post_modified,
					'post_modified_gmt' => $post->post_modified_gmt,
				),
				array( 'ID' => $post_id )
			);
			clean_post_cache( $post_id );
		}
		if ( $problem ) {
			throw new \RuntimeException( esc_html( sprintf( 'SKU “%s”: %s', $values['sku'], $problem->getMessage() ) ) );
		}
	}

	/**
	 * @param \WC_Product $product
	 * @param string|bool $stock A number, nothing, or whether the product can be bought.
	 */
	private static function set_stock( $product, int $post_id, $stock ): void {
		$value = is_bool( $stock ) ? ( $stock ? 'yes' : 'no' ) : $stock;
		if ( get_post_meta( $post_id, self::META_STOCK, true ) === $value ) {
			return;
		}
		$product->set_manage_stock( is_numeric( $stock ) );
		if ( is_numeric( $stock ) ) {
			$product->set_stock_quantity( $stock );
		} else {
			$product->set_stock_status( false === $stock ? 'outofstock' : 'instock' );
		}
		Field_Writer::write_meta( $post_id, self::META_STOCK, $value );
	}
}
