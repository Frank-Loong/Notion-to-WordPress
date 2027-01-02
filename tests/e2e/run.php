<?php
/**
 * End-to-end checks: real WordPress + real MySQL + mock Notion API over HTTP.
 *
 * tests/e2e/run.sh prepares everything and calls this file:
 *
 *   FOLDSHIP_TEST_WP_ROOT=/path/to/disposable/wp php tests/e2e/run.php [filter]
 *   ... php tests/e2e/run.php --shard=1/4   every 4th scenario, for parallel runs
 *   ... php tests/e2e/run.php --showcase    one page with every kind of content
 *   ... php tests/e2e/run.php --demo en <folder>  a small blog for the pictures in the documentation
 *   ... php tests/e2e/run.php --benchmark   time, requests and memory of a large database
 *
 * Parallel shards need a database, a mock server and an uploads folder each.
 *
 * Refuses to run unless wp-config.php defines FOLDSHIP_INTEGRATION_TEST. Each sync
 * runs in its own PHP process, exactly like WP-Cron, so in-memory caches cannot
 * hide staleness bugs.
 */
declare(strict_types=1);

$wp_root = rtrim( (string) getenv( 'FOLDSHIP_TEST_WP_ROOT' ), '/' );
if ( PHP_SAPI !== 'cli' || ! is_file( $wp_root . '/wp-load.php' ) ) {
	fwrite( STDERR, "FOLDSHIP_TEST_WP_ROOT must point at a WordPress installation.\n" );
	exit( 2 );
}
$_SERVER['HTTP_HOST'] = (string) ( parse_url( (string) getenv( 'FOLDSHIP_TEST_BASE_URL' ), PHP_URL_HOST ) ?: '127.0.0.1' );
require $wp_root . '/wp-load.php';
if ( ! defined( 'FOLDSHIP_INTEGRATION_TEST' ) || true !== FOLDSHIP_INTEGRATION_TEST ) {
	fwrite( STDERR, "Refusing to run: this site is not marked FOLDSHIP_INTEGRATION_TEST.\n" );
	exit( 2 );
}
require_once ABSPATH . 'wp-admin/includes/plugin.php';
require_once __DIR__ . '/support.php';

if ( ! is_plugin_active( 'foldship/foldship.php' ) ) {
	activate_plugin( 'foldship/foldship.php' );
}

// Link previews refuse private addresses, so the mock website needs an exception.
add_filter( 'http_request_host_is_external', '__return_true' );
add_filter( 'http_allowed_safe_ports', static fn( array $ports ): array => array_merge( $ports, array( (int) parse_url( E2E::mock_origin(), PHP_URL_PORT ) ) ) );

// Child mode: one sync, one process.
if ( ( $argv[1] ?? '' ) === '--sync' ) {
	$crash = (string) get_option( 'foldship_e2e_crash', '' );
	if ( '' !== $crash ) {
		// Die the way a fatal error does while this page is being saved.
		add_filter( 'wp_insert_post_data', static function ( $data ) use ( $crash ) {
			if ( $crash === $data['post_title'] ) {
				posix_kill( getmypid(), SIGKILL );
			}
			return $data;
		} );
	}
	do_action( 'notion_cron_import' );
	printf( '{"queries":%d,"memory":%d}', get_num_queries(), memory_get_peak_usage() );
	exit( 0 );
}

if ( ( $argv[1] ?? '' ) === '--showcase' ) {
	require __DIR__ . '/showcase.php';
	E2E::reset();
	echo json_encode( e2e_showcase(), JSON_UNESCAPED_SLASHES ), "\n";
	exit( 0 );
}
if ( ( $argv[1] ?? '' ) === '--demo' ) {
	require __DIR__ . '/demo-content.php';
	require __DIR__ . '/demo.php';
	echo json_encode( e2e_demo( $argv[2], $argv[3] ), JSON_UNESCAPED_SLASHES ), "\n";
	exit( 0 );
}
if ( ( $argv[1] ?? '' ) === '--export' ) {
	require __DIR__ . '/demo-export.php';
	e2e_export_demo( $argv[2], dirname( __DIR__, 2 ) . '/demo/content' );
	exit( 0 );
}
if ( ( $argv[1] ?? '' ) === '--links' ) {
	echo json_encode( array_map( static fn( string $id ): string => (string) get_permalink( E2E::post( $id )->ID ), array_slice( $argv, 2 ) ), JSON_UNESCAPED_SLASHES ), "\n";
	exit( 0 );
}
if ( ( $argv[1] ?? '' ) === '--publish' ) {
	// As an assistant does it.
	wp_set_current_user( 1 );
	$published = wp_get_ability( 'foldship/publish-page' )->execute( array( 'page' => $argv[2] ) );
	$checked   = wp_get_ability( 'foldship/check-page' )->execute( array( 'post_id' => $published['post_id'] ) );
	echo json_encode( array( $published, $checked ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ), "\n";
	exit( 0 );
}
if ( ( $argv[1] ?? '' ) === '--benchmark' ) {
	require __DIR__ . '/benchmark.php';
	exit( 0 );
}
printf( "WordPress %s, PHP %s, %s\n", get_bloginfo( 'version' ), PHP_VERSION, $GLOBALS['wpdb']->db_server_info() );

$filter = $argv[1] ?? '';
$shard  = array( 1, 1 );
if ( 1 === preg_match( '#^--shard=([1-9]\d*)/([1-9]\d*)$#', $filter, $match ) ) {
	$filter = '';
	$shard  = array( (int) $match[1], (int) $match[2] );
}
foreach ( glob( __DIR__ . '/scenarios/*.php' ) ?: array() as $file ) {
	require $file;
}
$failed = 0;
$total  = 0;
$number = 0;
foreach ( E2E::$scenarios as $name => $scenario ) {
	if ( '' !== $filter && false === strpos( $name, $filter ) ) {
		continue;
	}
	if ( ++$number % $shard[1] !== $shard[0] % $shard[1] ) {
		continue;
	}
	E2E::reset();
	E2E::$current = array();
	$started      = microtime( true );
	try {
		$scenario();
	} catch ( Throwable $e ) {
		E2E::$current[] = array( 'no exception', false, get_class( $e ) . ': ' . $e->getMessage() . ' @ ' . basename( $e->getFile() ) . ':' . $e->getLine() );
	}
	printf( "\n%s (%.1fs)\n", $name, microtime( true ) - $started );
	foreach ( E2E::$current as list( $label, $ok, $detail ) ) {
		++$total;
		$failed += $ok ? 0 : 1;
		printf( "  %s %s%s\n", $ok ? 'PASS' : 'FAIL', $label, $ok || '' === $detail ? '' : '  → ' . $detail );
	}
}
printf( "\n%d checks, %d failed\n", $total, $failed );
exit( $failed > 0 || 0 === $total ? 1 : 0 );
