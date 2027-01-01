<?php
/**
 * Syncs one database of the real Notion twice, to notice when its API changes.
 *
 *   NOTION_TEST_TOKEN=<secret> NOTION_TEST_DATABASE=<link> tests/e2e/run.sh --live
 *
 * Only reads from Notion. GitHub shows the output to everybody, so it never names pages or their
 * content there. Elsewhere, details follow when something went wrong.
 */
declare(strict_types=1);

use Foldship\Core\Logger;
use Foldship\Framework\Placed_Databases;
use Foldship\Services\API;
use Foldship\Services\Database_Config;
use Foldship\Services\Sync_Manager;

$wp_root = rtrim( (string) getenv( 'FOLDSHIP_TEST_WP_ROOT' ), '/' );
$token   = trim( (string) getenv( 'NOTION_TEST_TOKEN' ) );
if ( PHP_SAPI !== 'cli' || ! is_file( $wp_root . '/wp-load.php' ) || '' === $token ) {
	fwrite( STDERR, "FOLDSHIP_TEST_WP_ROOT, NOTION_TEST_TOKEN and NOTION_TEST_DATABASE are needed.\n" );
	exit( 2 );
}
$_SERVER['HTTP_HOST'] = '127.0.0.1';
require $wp_root . '/wp-load.php';
if ( ! defined( 'FOLDSHIP_INTEGRATION_TEST' ) || true !== FOLDSHIP_INTEGRATION_TEST ) {
	fwrite( STDERR, "Refusing to run: this site is not marked FOLDSHIP_INTEGRATION_TEST.\n" );
	exit( 2 );
}

// Child mode: one complete sync, in a process of its own like every sync of a real site.
if ( '--sync' === ( $argv[1] ?? '' ) ) {
	Sync_Manager::start( 'cli', true, true );
	do {
		Sync_Manager::step( 20 );
		$job = Sync_Manager::status();
	} while ( 'running' === $job['status'] );
	echo wp_json_encode( $job );
	exit( 0 );
}

$private = ! getenv( 'GITHUB_ACTIONS' );
$failed  = 0;
$check   = static function ( string $label, bool $ok, string $detail = '' ) use ( &$failed ): void {
	$failed += $ok ? 0 : 1;
	printf( "  %s %s%s\n", $ok ? 'PASS' : 'FAIL', $label, $ok || '' === $detail ? '' : "  → $detail" );
};
$sync    = static function (): array {
	$job = (array) json_decode( (string) shell_exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' --sync' ), true );
	wp_cache_flush();
	return $job + array( 'status' => 'no answer', 'stats' => array() );
};

$id = Database_Config::parse_id( trim( (string) getenv( 'NOTION_TEST_DATABASE' ) ) );
update_option(
	'foldship_options',
	array(
		'notion_api_key' => $token,
		'databases'      => array( array( 'id' => $id, 'post_status' => 'publish' ) ),
		'sync_schedule'  => 'manual',
		'debug_level'    => 2,
	)
);
printf( "WordPress %s, PHP %s\n\n", get_bloginfo( 'version' ), PHP_VERSION );

$api       = new API( $token );
$connected = '' === $id ? new WP_Error( 'database', 'NOTION_TEST_DATABASE is not the link to a database.' ) : $api->test_connection( $id );
$check( 'Notion accepts the secret and shows the database', true === $connected, is_wp_error( $connected ) ? $connected->get_error_message() : '' );
if ( true === $connected ) {
	$pages = count( $api->get_database_pages( $id ) );
	$job   = $sync();
	$stats = $job['stats'];
	$posts = get_posts( array( 'post_type' => 'any', 'post_status' => 'any', 'numberposts' => -1, 'meta_key' => '_notion_page_id' ) );
	$all   = implode( "\n", wp_list_pluck( $posts, 'post_content' ) );
	$check( 'the sync completes', 'completed' === $job['status'], $job['status'] );
	$check( 'no page fails', 0 === ( $stats['failed'] ?? 1 ), ( $stats['failed'] ?? '?' ) . ' failed' . ( $private ? ' ' . wp_json_encode( $stats['errors'] ?? array(), JSON_UNESCAPED_UNICODE ) : '' ) );
	$check( "all $pages pages have a post", $pages > 0 && count( $posts ) >= $pages, count( $posts ) . ' posts' );
	$check( 'with a title', ! in_array( '', wp_list_pluck( $posts, 'post_title' ), true ) );
	$check( 'and content', false !== strpos( $all, 'id="notion-block-' ) );
	$check( 'files are stored on the site', ! preg_match( '/X-Amz-|prod-files-secure/', $all ) );
	preg_match_all( '/(?:data-notion-block-type="|<!-- Unsupported block: )([\w-]+)/u', $all, $unknown );
	$check( 'every kind of block is known', ! $unknown[1], implode( ', ', array_unique( $unknown[1] ) ) );

	$again  = $sync()['stats'];
	$counts = array( $again['imported'] ?? -1, $again['updated'] ?? -1, $again['deleted'] ?? -1, $again['failed'] ?? -1 );
	$check( 'a second sync changes nothing', array( 0, 0, 0, 0 ) === $counts, vsprintf( '%d imported, %d updated, %d removed, %d failed', $counts ) );

	$option = (array) get_option( 'foldship_options' );
	update_option( 'foldship_options', array( 'placed_databases' => array( $id ) ) + $option );
	do_action( Placed_Databases::REFRESH_HOOK );
	$html = do_shortcode( '[foldship_database link="' . $id . '"]' );
	$check( 'the database can be shown on a page of the site', false !== strpos( $html, 'class="notion-database' ) && false === strpos( $html, 'notion-database-empty' ), strlen( $html ) . ' bytes' );
	$check( 'with its files on the site', ! preg_match( '/X-Amz-|prod-files-secure/', $html ) );

	$log      = implode( "\n", array_map( static fn( string $file ): string => (string) Logger::get_log_content( $file ), Logger::get_log_files() ) );
	$problems = array_filter( explode( "\n", $log ) ); // Level 2 leaves out everything else.
	$check( 'the log has no warnings', ! $problems, count( $problems ) . ( $private ? "\n" . implode( "\n", array_slice( $problems, 0, 20 ) ) : ' lines. Run this on your computer to read them.' ) );
}
printf( "\n%s\n", $failed ? "$failed failed" : 'Everything works.' );
exit( $failed ? 1 : 0 );
