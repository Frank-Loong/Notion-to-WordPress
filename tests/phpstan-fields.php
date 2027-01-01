<?php
// The functions of Meta Box and Pods that the plugin calls, for PHPStan.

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
