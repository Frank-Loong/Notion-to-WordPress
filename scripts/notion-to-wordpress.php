<?php
/**
 * WordPress loads this file on sites that installed the plugin as Notion-to-WordPress, before version 2.2.
 * It points them to foldship.php, and is not needed after that.
 *
 * scripts/build.js puts it into the package for the updates of these sites.
 */
declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

( static function (): void {
	$old    = plugin_basename( __FILE__ );
	$new    = dirname( $old ) . '/foldship.php';
	$rename = static fn( $plugins ): array => array_values( array_unique( array_map( static fn( $plugin ) => $plugin === $old ? $new : $plugin, (array) $plugins ) ) );

	update_site_option( 'auto_update_plugins', $rename( get_site_option( 'auto_update_plugins', array() ) ) );
	if ( ! is_multisite() ) {
		update_option( 'active_plugins', $rename( get_option( 'active_plugins', array() ) ) );
		return;
	}
	$network = (array) get_site_option( 'active_sitewide_plugins', array() );
	if ( isset( $network[ $old ] ) ) {
		$network[ $new ] = $network[ $old ];
		unset( $network[ $old ] );
		update_site_option( 'active_sitewide_plugins', $network );
	}
	foreach ( get_sites(
		array(
			'number' => 0,
			'fields' => 'ids',
		)
	) as $site_id ) {
		$active = (array) get_blog_option( (int) $site_id, 'active_plugins', array() );
		if ( in_array( $old, $active, true ) ) {
			update_blog_option( (int) $site_id, 'active_plugins', $rename( $active ) );
		}
	}
} )();

require_once __DIR__ . '/foldship.php';
