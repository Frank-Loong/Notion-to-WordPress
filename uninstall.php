<?php
declare(strict_types=1);

use NTWP\Framework\Autoloader;
use NTWP\Framework\Installer;

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// Keep everything when the other edition, from GitHub or from WordPress.org, is installed as well: it uses the same data.
if ( count( array_filter( get_plugins(), static fn( array $plugin ): bool => 'Foldship' === $plugin['Name'] ) ) > 1 ) {
	return;
}

require_once __DIR__ . '/includes/framework/Autoloader.php';
Autoloader::register( __DIR__ );
Installer::run_for_sites( array( Installer::class, 'uninstall' ), true );
