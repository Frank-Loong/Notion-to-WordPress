<?php
declare(strict_types=1);

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

require_once __DIR__ . '/includes/framework/Autoloader.php';
\NTWP\Framework\Autoloader::register( __DIR__ );

if ( is_multisite() ) {
	foreach ( get_sites(
		array(
			'number' => 0,
			'fields' => 'ids',
		)
	) as $ntwp_site_id ) {
		switch_to_blog( (int) $ntwp_site_id );
		\NTWP\Framework\Installer::uninstall();
		restore_current_blog();
	}
} else {
	\NTWP\Framework\Installer::uninstall();
}
