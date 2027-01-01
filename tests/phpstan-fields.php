<?php
// The functions of Meta Box, Pods, JetEngine and WooCommerce that the plugin calls, for PHPStan.

/**
 * @param string               $key
 * @param array<string, mixed> $args
 * @param int|null             $object_id
 * @return array<string, mixed>|false
 */
function rwmb_get_field_settings( $key, $args = array(), $object_id = null ) {}

/**
 * @param int                  $object_id
 * @param string               $key
 * @param mixed                $value
 * @param array<string, mixed> $args
 * @return void
 */
function rwmb_set_meta( $object_id, $key, $value, $args = array() ) {}

class Pods {
	/**
	 * @param string $field
	 * @return array<string, mixed>|false
	 */
	public function fields( $field ) {}

	/**
	 * @param array<string, mixed> $data
	 * @return int
	 */
	public function save( $data ) {}
}

class PodsAPI {
	/**
	 * @param array<string, string> $params
	 * @param bool                  $strict
	 * @return mixed
	 */
	public function load_pod( $params, $strict = false ) {}
}

/**
 * @param string $type
 * @param int    $id
 * @return Pods
 */
function pods( $type, $id ) {}

/** @return PodsAPI */
function pods_api() {}

class Jet_Engine_Meta_Boxes {
	/**
	 * @param string $context
	 * @param string $object
	 * @return array<int, array<string, mixed>>
	 */
	public function get_fields_for_context( $context, $object ) {}
}

class Jet_Engine {
	/** @var Jet_Engine_Meta_Boxes|null */
	public $meta_boxes;
}

/** @return Jet_Engine */
function jet_engine() {}

class WC_Data_Exception extends Exception {}

class WC_Product {
	/**
	 * @param string|array<int, string> $type
	 * @return bool
	 */
	public function is_type( $type ) {}

	/**
	 * @param string $price
	 * @return void
	 */
	public function set_regular_price( $price ) {}

	/**
	 * @param string $price
	 * @return void
	 */
	public function set_sale_price( $price ) {}

	/**
	 * @param array<int, int> $image_ids
	 * @return void
	 */
	public function set_gallery_image_ids( $image_ids ) {}

	/**
	 * @param string $context
	 * @return string
	 */
	public function get_sku( $context = 'view' ) {}

	/**
	 * @param string $sku
	 * @return void
	 * @throws WC_Data_Exception
	 */
	public function set_sku( $sku ) {}

	/**
	 * @param bool $manage_stock
	 * @return void
	 */
	public function set_manage_stock( $manage_stock ) {}

	/**
	 * @param float|string|null $quantity
	 * @return void
	 */
	public function set_stock_quantity( $quantity ) {}

	/**
	 * @param string $status
	 * @return void
	 */
	public function set_stock_status( $status = 'instock' ) {}

	/** @return int */
	public function save() {}
}

/**
 * @param int $product
 * @return WC_Product|false
 */
function wc_get_product( $product ) {}
