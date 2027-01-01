<?php
/**
 * The archives that scripts/build.js makes, on a site that starts with version 2.1, when the plugin was
 * called Notion-to-WordPress: update, update again, and the edition for WordPress.org next to it.
 *
 * "tests/e2e/run.sh --packages" prepares the site and calls this file. Every step runs in its own process,
 * like the requests of a real site, because only one copy can be loaded.
 */
declare(strict_types=1);

$wp_root = rtrim( (string) getenv( 'FOLDSHIP_TEST_WP_ROOT' ), '/' );
if ( PHP_SAPI !== 'cli' || ! is_file( $wp_root . '/wp-load.php' ) ) {
	fwrite( STDERR, "FOLDSHIP_TEST_WP_ROOT must point at a WordPress installation.\n" );
	exit( 2 );
}
require_once __DIR__ . '/support.php';

const FORMER    = 'notion-to-wordpress/notion-to-wordpress.php';
const UPDATED   = 'notion-to-wordpress/foldship.php';
const DIRECTORY = 'foldship/foldship.php';

if ( isset( $argv[1] ) ) {
	define( 'WP_ADMIN', true );
	$_SERVER['HTTP_HOST'] = '127.0.0.1';
	require $wp_root . '/wp-load.php';
	if ( ! defined( 'FOLDSHIP_INTEGRATION_TEST' ) || true !== FOLDSHIP_INTEGRATION_TEST ) {
		exit( 2 );
	}
	require_once ABSPATH . 'wp-admin/includes/admin.php';
	require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
	wp_set_current_user( 1 );
	$sync_manager = class_exists( '\Foldship\Services\Sync_Manager' ) ? '\Foldship\Services\Sync_Manager' : '\NTWP\Services\Sync_Manager';
	$steps        = array(
		'activate'   => static fn() => activate_plugin( $argv[2] ),
		// What a site with version 2.1 has stored.
		'connect'    => static function (): void {
			update_option(
				'notion_to_wordpress_options',
				array(
					'notion_api_key'  => str_repeat( 'k', 40 ),
					'databases'       => array( array( 'id' => E2E::DB ) ),
					'sync_schedule'   => 'ntwp_ten_minutes',
					'plugin_language' => 'zh_CN',
					'webhook_enabled' => 1,
					'webhook_token'   => 'token',
					'debug_level'     => 3,
				)
			);
			add_option( 'ntwp_evt_1', array( 'page' => '', 'parent' => '', 'database' => '', 'received' => time() ), '', false );
			wp_schedule_single_event( time() + 60, 'ntwp_process_webhook_events' );
			update_site_option( 'auto_update_plugins', array( FORMER ) );
		},
		'sync'       => static function () use ( $sync_manager ): void {
			$sync_manager::start( 'cli', true, true );
			do {
				$sync_manager::step( 20 );
				$job = $sync_manager::status();
			} while ( 'running' === $job['status'] );
			echo wp_json_encode( $job['stats'] );
		},
		// As the list of plugins and the automatic updates do it.
		'update'     => static function () use ( $argv ) {
			$offer = static fn() => (object) array( 'response' => array( $argv[2] => (object) array( 'slug' => 'x', 'plugin' => $argv[2], 'new_version' => '99', 'package' => $argv[3] ) ) );
			add_filter( 'pre_site_transient_update_plugins', $offer );
			$result = ( new Plugin_Upgrader( new Automatic_Upgrader_Skin() ) )->bulk_upgrade( array( $argv[2] ) );
			return is_array( $result[ $argv[2] ] ?? null ) ? null : new WP_Error( 'update', 'failed' );
		},
		'deactivate' => static fn() => deactivate_plugins( $argv[2] ),
		'uninstall'  => static function () use ( $argv ): void {
			define( 'WP_UNINSTALL_PLUGIN', $argv[2] );
			// As if the other copy had been deleted before.
			if ( isset( $argv[3] ) ) {
				wp_cache_set( 'plugins', array( '' => array( $argv[2] => get_plugins()[ $argv[2] ] ) ), 'plugins' );
			}
			require WP_PLUGIN_DIR . '/' . dirname( $argv[2] ) . '/uninstall.php';
		},
		'look'       => static function (): void {
			global $wpdb;
			ob_start();
			do_action( 'admin_menu' );
			do_action( get_plugin_page_hookname( 'foldship', '' ) );
			$page = (string) ob_get_clean();
			// Developers may still use the former names of the hooks.
			add_filter( 'deprecated_hook_trigger_error', '__return_false' );
			add_filter( 'notion_to_wordpress_map_tiles', static fn( $address ) => "changed $address" );
			echo wp_json_encode(
				array(
					'active'  => array_values( get_option( 'active_plugins' ) ),
					'auto'    => get_site_option( 'auto_update_plugins' ),
					'posts'   => wp_list_pluck( get_posts( array( 'numberposts' => -1, 'meta_key' => '_notion_page_id' ) ), 'post_modified', 'post_title' ),
					'key'     => get_option( 'foldship_options' )['notion_api_key'] ?? null,
					'every'   => wp_get_schedule( 'notion_cron_import' ),
					'events'  => array( (bool) wp_next_scheduled( 'ntwp_process_webhook_events' ), (bool) wp_next_scheduled( 'foldship_process_webhook_events' ) ),
					'stored'  => $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'foldship\_evt%' OR option_name LIKE 'ntwp\_%' OR option_name LIKE 'notion\_to\_wordpress%'" ),
					'logs'    => array_map( static fn( string $name ): int => count( (array) glob( wp_upload_dir()['basedir'] . "/$name/*.log" ) ), array( 'notion-to-wordpress-logs', 'foldship-logs' ) ),
					'webhook' => array_values( preg_grep( '#/webhook/#', array_keys( rest_get_server()->get_routes() ) ) ),
					'tiles'   => apply_filters( 'foldship_map_tiles', 'x' ),
					'page'    => $page,
				)
			);
		},
	);
	$result       = $steps[ $argv[1] ]();
	exit( is_wp_error( $result ) ? 1 : 0 );
}

$run     = static function ( string ...$step ): string {
	exec( implode( ' ', array_map( 'escapeshellarg', array_merge( array( PHP_BINARY, __FILE__ ), $step ) ) ), $output, $code );
	E2E::same( implode( ' ', array_map( 'basename', $step ) ), 0, $code );
	return implode( "\n", $output );
};
$look    = static fn(): array => (array) json_decode( $run( 'look' ), true );
$changes = static fn( string $stats ): array => array_intersect_key( (array) json_decode( $stats, true ), array_flip( array( 'imported', 'updated', 'deleted', 'failed' ) ) );
$none    = array( 'imported' => 0, 'updated' => 0, 'deleted' => 0, 'failed' => 0 );
$build   = dirname( __DIR__, 2 ) . '/build/';
$version = json_decode( (string) file_get_contents( dirname( __DIR__, 2 ) . '/package.json' ), true )['version'];

E2E::mock( 'reset' );
E2E::mock( 'put', array( 'databases' => array( E2E::database( E2E::DB ) ) ) );
E2E::add( E2E::page( E2E::id(), 'Shared page' ), array( E2E::p( 'text' ) ) );

$run( 'activate', FORMER );
$run( 'connect' );
E2E::same( 'version 2.1 imports the page', 1, $changes( $run( 'sync' ) )['imported'] ?? null );
$before = $look();

$run( 'update', FORMER, "{$build}notion-to-wordpress-$version.zip" );
$after = $look();
E2E::same( 'the update stays active, with automatic updates', array( array( UPDATED ), array( UPDATED ) ), array( $after['active'], $after['auto'] ) );
E2E::same( 'posts and settings are the same', array( $before['posts'], str_repeat( 'k', 40 ) ), array( $after['posts'], $after['key'] ) );
E2E::same( 'the schedule goes on', 'foldship_ten_minutes', $after['every'] );
E2E::same( 'waiting events are kept', array( array( false, true ), array( 'foldship_evt_1' ) ), array( $after['events'], $after['stored'] ) );
E2E::same( 'so are the logs', array( 0, $before['logs'][0] ), $after['logs'] );
E2E::same( 'the webhook has a new address, and answers at the former one', array( '/foldship/v1/webhook/(?P<token>[a-zA-Z0-9]+)', '/notion-to-wordpress/v1/webhook/(?P<token>[a-zA-Z0-9]+)' ), $after['webhook'] );
E2E::same( 'hooks work under their former names', 'changed x', $after['tiles'] );
E2E::check( 'the settings appear, in the chosen language', false !== strpos( $after['page'], 'foldship-app' ) && false !== strpos( $after['page'], '自动同步' ), substr( $after['page'], 0, 300 ) );
E2E::same( 'the post is made again once, because this version renders differently', array_merge( $none, array( 'updated' => 1 ) ), $changes( $run( 'sync' ) ) );
E2E::same( 'and then nothing is imported again', $none, $changes( $run( 'sync' ) ) );
E2E::same( 'still the same posts', $before['posts'], $look()['posts'] );

$run( 'update', UPDATED, "{$build}foldship-$version.zip" );
$now = $look();
E2E::same( 'the next update keeps the folder', array( array( UPDATED ), $before['posts'] ), array( $now['active'], $now['posts'] ) );
E2E::check( 'and leaves no file of the former name', ! is_file( "$wp_root/wp-content/plugins-8/" . FORMER ) && ! is_dir( "$wp_root/wp-content/plugins-8/foldship" ) );

exec( 'unzip -q ' . escapeshellarg( "{$build}wordpress-org/foldship.zip" ) . ' -d ' . escapeshellarg( "$wp_root/wp-content/plugins-8" ) );
foreach ( array( DIRECTORY, UPDATED, DIRECTORY ) as $copy ) {
	$run( 'activate', $copy );
	E2E::same( 'nothing to do', $none, $changes( $run( 'sync' ) ) );
	$now = $look();
	E2E::same( "$copy takes over", array( array( $copy ), $before['posts'], $after['key'], 'foldship_ten_minutes' ), array( $now['active'], $now['posts'], $now['key'], $now['every'] ) );
}
E2E::check( 'WordPress.org: without a CDN', false === strpos( $now['page'], 'enable_cdn' ) );
$run( 'deactivate', DIRECTORY );
$run( 'uninstall', DIRECTORY );
E2E::same( 'deleting one of two copies keeps the settings', $after['key'], $look()['key'] );
$run( 'uninstall', DIRECTORY, 'alone' );
E2E::same( 'deleting the last one removes them', null, $look()['key'] );

$failed = 0;
echo "\nbuilt archives\n";
foreach ( E2E::$current as list( $label, $ok, $detail ) ) {
	$failed += $ok ? 0 : 1;
	printf( "  %s %s%s\n", $ok ? 'PASS' : 'FAIL', $label, $ok || '' === $detail ? '' : '  → ' . $detail );
}
printf( "\n%d checks, %d failed\n", count( E2E::$current ), $failed );
exit( $failed > 0 ? 1 : 0 );
