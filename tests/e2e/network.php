<?php
/**
 * The plugin on a network of sites, switched on for all of them.
 *
 * "tests/e2e/run.sh --network" prepares the network and calls this file. Each sync runs in
 * its own process as a request to that site, because WordPress cannot fully switch sites.
 */
declare(strict_types=1);

use NTWP\Services\Sync_Manager;

$wp_root = rtrim( (string) getenv( 'NTWP_TEST_WP_ROOT' ), '/' );
if ( PHP_SAPI !== 'cli' || ! is_file( $wp_root . '/wp-load.php' ) ) {
	fwrite( STDERR, "NTWP_TEST_WP_ROOT must point at a WordPress installation.\n" );
	exit( 2 );
}
$_SERVER['HTTP_HOST']   = '127.0.0.1';
$_SERVER['REQUEST_URI'] = $argv[1] ?? '/';
require $wp_root . '/wp-load.php';
if ( ! defined( 'NTWP_INTEGRATION_TEST' ) || true !== NTWP_INTEGRATION_TEST || ! is_multisite() ) {
	fwrite( STDERR, "Refusing to run: this is not a network marked NTWP_INTEGRATION_TEST.\n" );
	exit( 2 );
}
if ( isset( $argv[1] ) ) {
	do_action( 'notion_cron_import' );
	exit( 0 );
}
require_once ABSPATH . 'wp-admin/includes/plugin.php';
require_once __DIR__ . '/support.php';

const NTWP_FILE = 'notion-to-wordpress/notion-to-wordpress.php';

/** @return mixed */
function on_site( int $site, callable $run ) {
	switch_to_blog( $site );
	try {
		return $run();
	} finally {
		restore_current_blog();
	}
}
/** One sync, as WP-Cron does it on that site. */
function sync_site( string $path ): void {
	passthru( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' ' . escapeshellarg( $path ), $code );
	E2E::same( "sync of $path ends normally", 0, $code );
	wp_cache_flush();
}
$titles  = static fn( int $site ): array => on_site( $site, static fn(): array => wp_list_pluck( get_posts( array( 'numberposts' => -1, 'meta_key' => '_notion_page_id', 'orderby' => 'title', 'order' => 'ASC' ) ), 'post_title' ) );
$every   = static fn( int $site ): ?int => on_site( $site, static function (): ?int {
	$event = wp_get_scheduled_event( Sync_Manager::CRON_HOOK );
	return $event ? $event->interval : null;
} );
$options = static function ( int $site ): array {
	global $wpdb;
	return on_site( $site, static fn(): array => $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'notion\_to\_wordpress%' OR option_name LIKE 'ntwp\_%'" ) );
};
$connect = static fn( int $site, string $database ) => on_site( $site, static fn() => update_option( 'notion_to_wordpress_options', array_merge( get_option( 'notion_to_wordpress_options', array() ), array( 'notion_api_key' => str_repeat( 'k', 40 ), 'databases' => array( array( 'id' => $database ) ) ) ) ) );
$admin   = 1;
$other   = 'd0000000-0000-4000-8000-000000000002';

E2E::mock( 'reset' );
E2E::mock( 'put', array( 'databases' => array( E2E::database( E2E::DB ), E2E::database( $other ) ) ) );
E2E::add( E2E::page( E2E::id(), 'First database' ), array( E2E::p( 'one' ) ) );
E2E::add( E2E::page( E2E::id(), 'Second database', array(), array( 'parent' => array( 'type' => 'database_id', 'database_id' => $other ) ) ), array( E2E::p( 'two' ) ) );

$blue  = wpmu_create_blog( '127.0.0.1', '/blue/', 'Blue', $admin );
$error = activate_plugin( NTWP_FILE, '', true );
E2E::check( 'activation for the network', ! is_wp_error( $error ), is_wp_error( $error ) ? $error->get_error_message() : '' );
E2E::same( 'existing sites sync every ten minutes', array( 600, 600 ), array( $every( 1 ), $every( $blue ) ) );

$green = wpmu_create_blog( '127.0.0.1', '/green/', 'Green', $admin );
sync_site( '/green/' );
E2E::same( 'a site created later is scheduled with its first visit', 600, $every( $green ) );
$connect( $blue, E2E::DB );
$connect( $green, $other );
sync_site( '/blue/' );
sync_site( '/green/' );
E2E::same( 'every site has the content of its own database', array( array(), array( 'First database' ), array( 'Second database' ) ), array( $titles( 1 ), $titles( $blue ), $titles( $green ) ) );
sync_site( '/' );
E2E::same( 'a site without a key stays empty', array(), $titles( 1 ) );

define( 'WP_UNINSTALL_PLUGIN', NTWP_FILE );
deactivate_plugins( NTWP_FILE, false, true );
E2E::same( 'deactivated: no site has an event', array( null, null, null ), array_map( $every, array( 1, $blue, $green ) ) );
require dirname( __DIR__, 2 ) . '/uninstall.php';
wp_cache_flush();
E2E::same( 'removed: no site has settings', array( array(), array(), array() ), array_map( $options, array( 1, $blue, $green ) ) );
E2E::same( 'the content is still there', array( array( 'First database' ), array( 'Second database' ) ), array( $titles( $blue ), $titles( $green ) ) );

$failed = 0;
echo "\nnetwork of sites\n";
foreach ( E2E::$current as list( $label, $ok, $detail ) ) {
	$failed += $ok ? 0 : 1;
	printf( "  %s %s%s\n", $ok ? 'PASS' : 'FAIL', $label, $ok || '' === $detail ? '' : '  → ' . $detail );
}
printf( "\n%d checks, %d failed\n", count( E2E::$current ), $failed );
exit( $failed > 0 ? 1 : 0 );
