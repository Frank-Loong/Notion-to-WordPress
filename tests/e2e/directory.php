<?php
/**
 * The edition for WordPress.org next to the one from GitHub: they share their data, and one is active at a time.
 *
 * "tests/e2e/run.sh --directory" prepares the site and calls this file. Every step runs in its own process,
 * like the requests of a real site, because only one edition can be loaded.
 */
declare(strict_types=1);

$wp_root = rtrim( (string) getenv( 'NTWP_TEST_WP_ROOT' ), '/' );
if ( PHP_SAPI !== 'cli' || ! is_file( $wp_root . '/wp-load.php' ) ) {
	fwrite( STDERR, "NTWP_TEST_WP_ROOT must point at a WordPress installation.\n" );
	exit( 2 );
}
require_once __DIR__ . '/support.php';

const GITHUB_EDITION    = 'notion-to-wordpress/notion-to-wordpress.php';
const DIRECTORY_EDITION = 'foldship/foldship.php';

if ( isset( $argv[1] ) ) {
	define( 'WP_ADMIN', true );
	$_SERVER['HTTP_HOST'] = '127.0.0.1';
	require $wp_root . '/wp-load.php';
	if ( ! defined( 'NTWP_INTEGRATION_TEST' ) || true !== NTWP_INTEGRATION_TEST ) {
		exit( 2 );
	}
	require_once ABSPATH . 'wp-admin/includes/admin.php';
	wp_set_current_user( 1 );
	$steps = array(
		'activate'   => static fn() => activate_plugin( $argv[2] ),
		'connect'    => static fn() => E2E::reset( array( 'plugin_language' => 'zh_CN', 'webhook_enabled' => 1, 'webhook_token' => 'token' ) ),
		'sync'       => static function (): void {
			\NTWP\Services\Sync_Manager::start( 'cli', true, true );
			do {
				\NTWP\Services\Sync_Manager::step( 20 );
			} while ( 'running' === \NTWP\Services\Sync_Manager::status()['status'] );
		},
		'deactivate' => static fn() => deactivate_plugins( $argv[2] ),
		'uninstall'  => static function () use ( $argv ): void {
			define( 'WP_UNINSTALL_PLUGIN', $argv[2] );
			// As if the other edition had been deleted before.
			if ( isset( $argv[3] ) ) {
				wp_cache_set( 'plugins', array( '' => array( $argv[2] => get_plugins()[ $argv[2] ] ) ), 'plugins' );
			}
			require WP_PLUGIN_DIR . '/' . dirname( $argv[2] ) . '/uninstall.php';
		},
		'look'       => static function (): void {
			ob_start();
			do_action( 'admin_menu' );
			do_action( get_plugin_page_hookname( 'foldship', '' ) );
			echo wp_json_encode(
				array(
					'active'  => array_values( get_option( 'active_plugins' ) ),
					'posts'   => wp_list_pluck( get_posts( array( 'numberposts' => -1, 'meta_key' => '_notion_page_id' ) ), 'post_modified', 'post_title' ),
					'key'     => get_option( 'notion_to_wordpress_options' )['notion_api_key'] ?? null,
					'event'   => false !== wp_next_scheduled( 'notion_cron_import' ),
					'webhook' => class_exists( '\NTWP\Handlers\Webhook' ) ? array_values( preg_grep( '#^/notion-to-wordpress/v1/webhook#', array_keys( rest_get_server()->get_routes() ) ) ) : null,
					'page'    => (string) ob_get_clean(),
				)
			);
		},
	);
	$result = $steps[ $argv[1] ]();
	exit( is_wp_error( $result ) ? 1 : 0 );
}

$run  = static function ( string ...$step ): string {
	exec( implode( ' ', array_map( 'escapeshellarg', array_merge( array( PHP_BINARY, __FILE__ ), $step ) ) ), $output, $code );
	E2E::same( implode( ' ', $step ), 0, $code );
	return implode( "\n", $output );
};
$look = static fn(): array => (array) json_decode( $run( 'look' ), true );

$run( 'activate', DIRECTORY_EDITION );
$run( 'connect' );
E2E::add( E2E::page( E2E::id(), 'Shared page' ), array( E2E::p( 'text' ) ) );
$run( 'sync' );
$first = $look();
E2E::same( 'the page is there', array( 'Shared page' ), array_keys( $first['posts'] ) );
E2E::check( 'the settings appear, in the chosen language', false !== strpos( $first['page'], 'ntwp-app' ) && false !== strpos( $first['page'], '自动同步' ), substr( $first['page'], 0, 300 ) );
E2E::check( 'without a CDN', false === strpos( $first['page'], 'enable_cdn' ) );
E2E::check( 'the webhook has its usual address', (bool) $first['webhook'], $first['webhook'] );

foreach ( array( GITHUB_EDITION, DIRECTORY_EDITION ) as $edition ) {
	$run( 'activate', $edition );
	$run( 'sync' );
	$now = $look();
	E2E::same( "$edition takes over", array( $edition ), $now['active'] );
	E2E::same( 'with the same posts, settings and webhook', array( $first['posts'], $first['key'], $first['webhook'], true ), array( $now['posts'], $now['key'], $now['webhook'], $now['event'] ) );
}
$run( 'deactivate', DIRECTORY_EDITION );
$run( 'uninstall', DIRECTORY_EDITION );
E2E::same( 'deleting one of two editions keeps the settings', $first['key'], $look()['key'] );
$run( 'uninstall', DIRECTORY_EDITION, 'alone' );
E2E::same( 'deleting the last one removes them', null, $look()['key'] );

$failed = 0;
echo "\nedition for WordPress.org\n";
foreach ( E2E::$current as list( $label, $ok, $detail ) ) {
	$failed += $ok ? 0 : 1;
	printf( "  %s %s%s\n", $ok ? 'PASS' : 'FAIL', $label, $ok || '' === $detail ? '' : '  → ' . $detail );
}
printf( "\n%d checks, %d failed\n", count( E2E::$current ), $failed );
exit( $failed > 0 ? 1 : 0 );
