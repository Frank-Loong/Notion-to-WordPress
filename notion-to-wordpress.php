<?php
/**
 * Starts the plugin.
 *
 * @link              https://github.com/Frank-Loong/Notion-to-WordPress
 * @since             1.0.9
 * @package           Notion_To_WordPress
 * @wordpress-plugin
 * Plugin Name:       Foldship
 * Plugin URI:        https://github.com/Frank-Loong/Notion-to-WordPress
 * Description:       Publishes Notion databases as WordPress posts and keeps them up to date.
 * Version:           2.2.0
 * Requires at least: 6.0
 * Requires PHP:      8.0
 * Author:            Frank-Loong
 * Author URI:        https://github.com/Frank-Loong
 * License:           GPL-3.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-3.0.txt
 * Text Domain:       notion-to-wordpress
 * Update URI:        https://github.com/Frank-Loong/Notion-to-WordPress
 * Domain Path:       /languages
 */

declare(strict_types=1);

use NTWP\Framework\Autoloader;
use NTWP\Framework\Installer;
use NTWP\Framework\Main;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( defined( 'NOTION_TO_WORDPRESS_FILE' ) ) {
	// The other edition is active: one comes from GitHub, one from WordPress.org. They share their data, so the new one takes over.
	register_activation_hook( __FILE__, static fn( $network_wide ) => deactivate_plugins( plugin_basename( NOTION_TO_WORDPRESS_FILE ), false, (bool) $network_wide ) );
	return;
}

define( 'NOTION_TO_WORDPRESS_FILE', __FILE__ );
define( 'NOTION_TO_WORDPRESS_VERSION', '2.2.0' );

require_once __DIR__ . '/includes/framework/Autoloader.php';
Autoloader::register( __DIR__ );

register_activation_hook( __FILE__, static fn( $network_wide ) => Installer::run_for_sites( array( Installer::class, 'activate' ), (bool) $network_wide ) );
register_deactivation_hook( __FILE__, static fn( $network_wide ) => Installer::run_for_sites( array( Installer::class, 'deactivate' ), (bool) $network_wide ) );

( new Main() )->run();
