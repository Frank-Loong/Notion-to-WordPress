<?php
declare(strict_types=1);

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
 * Version:           2.0.0-beta.2
 * Author:            Frank-Loong
 * Author URI:        https://github.com/Frank-Loong
 * License:           GPL-3.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-3.0.txt
 * Text Domain:       notion-to-wordpress
 * Domain Path:       /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'NOTION_TO_WORDPRESS_FILE', __FILE__ );
define( 'NOTION_TO_WORDPRESS_VERSION', '2.0.0-beta.2' );

if ( ! defined( 'NOTION_PERFORMANCE_MODE' ) ) {
	define( 'NOTION_PERFORMANCE_MODE', true );
}

require_once plugin_dir_path( __FILE__ ) . 'includes/framework/Autoloader.php';
\NTWP\Framework\Autoloader::register( plugin_dir_path( __FILE__ ) );

function ntwp_run_for_sites( callable $callback ): void {
	if ( is_multisite() ) {
		foreach ( get_sites( array( 'number' => 0 ) ) as $site ) {
			switch_to_blog( (int) $site->blog_id );
			$callback();
			restore_current_blog();
		}
		return;
	}
	$callback();
}

function activate_notion_to_wordpress() {
	ntwp_run_for_sites( array( NTWP\Framework\Main::class, 'activate' ) );
}

function deactivate_notion_to_wordpress() {
	ntwp_run_for_sites(
		static function (): void {
			wp_clear_scheduled_hook( 'notion_cron_import' );
			wp_clear_scheduled_hook( 'notion_to_wordpress_cron_update' );
			wp_clear_scheduled_hook( 'notion_to_wordpress_log_cleanup' );
		}
	);
}

register_activation_hook( NOTION_TO_WORDPRESS_FILE, 'activate_notion_to_wordpress' );
register_deactivation_hook( NOTION_TO_WORDPRESS_FILE, 'deactivate_notion_to_wordpress' );

function run_notion_to_wordpress() {
	$plugin = new NTWP\Framework\Main();
	$plugin->run();
}

run_notion_to_wordpress();
