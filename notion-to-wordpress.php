<?php
/**
 * 插件引导文件
 *
 * @link              https://github.com/Frank-Loong/Notion-to-WordPress
 * @since             1.0.9
 * @package           Notion_To_WordPress
 * @wordpress-plugin
 * Plugin Name:       Notion to WordPress
 * Plugin URI:        https://github.com/Frank-Loong/Notion-to-WordPress
 * Description:       从 Notion 数据库同步内容到 WordPress 文章，支持增量同步、定时同步和 Webhook 同步。
 * Version:           2.0.0-beta.6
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

define( 'NOTION_TO_WORDPRESS_FILE', __FILE__ );
define( 'NOTION_TO_WORDPRESS_VERSION', '2.0.0-beta.6' );

require_once __DIR__ . '/includes/framework/Autoloader.php';
Autoloader::register( __DIR__ );

/** Run $callback on this site, or on all sites when the plugin is switched for the whole network. */
function ntwp_run_for_sites( callable $callback, bool $network_wide ): void {
	if ( ! $network_wide || ! is_multisite() ) {
		$callback();
		return;
	}
	foreach ( get_sites(
		array(
			'number' => 0,
			'fields' => 'ids',
		)
	) as $site_id ) {
		switch_to_blog( (int) $site_id );
		$callback();
		restore_current_blog();
	}
}

register_activation_hook( __FILE__, static fn( $network_wide ) => ntwp_run_for_sites( array( Installer::class, 'activate' ), (bool) $network_wide ) );
register_deactivation_hook( __FILE__, static fn( $network_wide ) => ntwp_run_for_sites( array( Installer::class, 'deactivate' ), (bool) $network_wide ) );

( new Main() )->run();
