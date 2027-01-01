<?php
declare(strict_types=1);

use Foldship\Core\Logger;
use Foldship\Framework\I18n;
use Foldship\Framework\Installer;
use Foldship\Framework\Old_Addresses;
use Foldship\Framework\Updater;
use Foldship\Services\Sync_Manager;

E2E::scenario( 'the block editor format survives saving in WordPress', static function (): void {
	E2E::set_option( 'output_format', 'gutenberg' );
	$ids = array();
	foreach ( array( 'core', 'current', 'rich-media' ) as $name ) {
		$file         = dirname( __DIR__, 2 ) . '/fixtures/notion/' . $name . ( 'rich-media' === $name ? '' : '-content' ) . '-blocks.json';
		$ids[ $name ] = E2E::add( E2E::page( E2E::id(), $name ), json_decode( (string) file_get_contents( $file ), true, 512, JSON_THROW_ON_ERROR ) );
	}
	E2E::sync();

	$html  = E2E::content( $ids['core'] );
	$names = array_column( parse_blocks( $html ), 'blockName' );
	foreach ( array( 'core/paragraph', 'core/heading', 'core/list', 'core/separator', 'core/html' ) as $block ) {
		E2E::check( "WordPress recognizes $block", in_array( $block, $names, true ), $names );
	}
	E2E::check( 'code stays escaped', false !== strpos( $html, 'if (a &lt; b &amp;&amp; b &gt; 0)' ) );
	E2E::check( 'nested content is kept', false !== strpos( $html, 'Nested paragraph' ) && false !== strpos( $html, 'Hidden detail' ) );
	E2E::same( 'every block that opens also closes', substr_count( $html, '<!-- wp:' ), substr_count( $html, '<!-- /wp:' ) );

	$html   = E2E::content( $ids['current'] );
	$levels = array_column( array_column( parse_blocks( $html ), 'attrs' ), 'level' );
	E2E::check( 'fourth-level heading', in_array( 4, $levels, true ), $levels );
	foreach ( array( 'Template child body', 'Tab child body', 'Meeting summary body', 'Legacy transcript' ) as $text ) {
		E2E::check( $text, false !== strpos( $html, $text ) );
	}
	E2E::check( 'unknown blocks cannot inject markup', false === strpos( $html, 'onclick="alert(1)"' ) );
	E2E::check( 'external links open safely', (bool) preg_match( '/<a (?=[^>]*target="_blank")[^>]*rel="noopener noreferrer"/', $html ) );

	$html = E2E::content( $ids['rich-media'] );
	foreach ( array( 'notion-equation', 'mermaid', '<pre', '<video' ) as $markup ) {
		E2E::check( "$markup is kept", false !== strpos( $html, $markup ) );
	}
	E2E::same( 'only trusted sites are embedded', 1, preg_match_all( '#<iframe[^>]+src="https://www\.youtube(?:-nocookie)?\.com/embed/#', $html ) );
	E2E::same( 'no other frame', 1, substr_count( $html, '<iframe' ) );
} );

E2E::scenario( 'three levels of pages keep their structure', static function (): void {
	$type   = array( 'Type' => E2E::select( 'Page' ) );
	$child  = E2E::block( 'child_page', array( 'title' => 'Child' ) );
	$grand  = E2E::block( 'child_page', array( 'title' => 'Grandchild' ) );
	$parent = E2E::id();
	$below  = static fn( string $id ): array => array( 'parent' => array( 'type' => 'page_id', 'page_id' => $id ) );
	$bare   = static fn( string $id, string $title, string $above, int $age ): array => array_merge( E2E::page( $id, $title ), $below( $above ), array( 'properties' => array( 'title' => array( 'id' => 'title', 'type' => 'title', 'title' => array( array( 'plain_text' => $title ) ) ) ), 'last_edited_time' => gmdate( 'c', time() - $age ) ) );
	E2E::add( E2E::page( $parent, 'Parent', $type ), array( $child ) );
	E2E::add( $bare( $child['id'], 'Child', $parent, 7200 ), array( $grand ) );
	E2E::add( $bare( $grand['id'], 'Grandchild', $child['id'], 7200 ), array( E2E::p( 'deep v1' ) ) );
	E2E::sync();
	$posts = array_map( array( E2E::class, 'post' ), array( $parent, $child['id'], $grand['id'] ) );
	E2E::same( 'three pages', array( 'page', 'page', 'page' ), array_map( static fn( $post ) => $post->post_type ?? null, $posts ) );
	E2E::same( 'nested as in Notion', array( $posts[0]->ID, $posts[1]->ID ), array( $posts[1]->post_parent, $posts[2]->post_parent ) );

	E2E::add( $bare( $grand['id'], 'Grandchild', $child['id'], 0 ), array( E2E::p( 'deep v2' ) ) );
	E2E::sync();
	E2E::check( 'an edit three levels down arrives', false !== strpos( E2E::content( $grand['id'] ), 'deep v2' ) );

	E2E::add( array_merge( $bare( $grand['id'], 'Grandchild', $child['id'], 0 ), array( 'in_trash' => true, 'archived' => true ) ) );
	E2E::sync();
	E2E::same( 'a deleted child goes to the trash', 'trash', E2E::post( $grand['id'] )->post_status );
	E2E::add( array_merge( $bare( $grand['id'], 'Grandchild', $child['id'], 0 ), array( 'in_trash' => false, 'archived' => false ) ), array( E2E::p( 'deep v3' ) ) );
	E2E::sync();
	E2E::same( 'and returns as the same post', array( $posts[2]->ID, 'publish' ), array( E2E::post( $grand['id'] )->ID, E2E::post( $grand['id'] )->post_status ) );

	E2E::add( E2E::page( $parent, 'Parent', array( 'Type' => E2E::select( 'Post' ) ) + $type, array( 'last_edited_time' => gmdate( 'c' ) ) ), array( $child ) );
	E2E::sync();
	E2E::same( 'a new type arrives', array( $posts[0]->ID, 'post' ), array( E2E::post( $parent )->ID, E2E::post( $parent )->post_type ) );
	E2E::same( 'pages are never nested below a post', 0, E2E::post( $child['id'] )->post_parent );
	E2E::check( 'but still lead back to it', false !== strpos( E2E::content( $child['id'] ), (string) get_permalink( $posts[0]->ID ) ) );
} );

E2E::scenario( 'an emptied database is only cleared of deleted pages', static function (): void {
	$deleted = array();
	for ( $i = 0; $i < 12; $i++ ) {
		$deleted[] = E2E::add( E2E::page( E2E::id(), "Page $i" ), array( E2E::p( 'x' ) ) );
	}
	$moved = E2E::add( E2E::page( E2E::id(), 'Moved' ), array( E2E::p( 'x' ) ) );
	E2E::sync();
	foreach ( $deleted as $id ) {
		E2E::add( E2E::page( $id, 'Gone', array(), array( 'in_trash' => true ) ) );
	}
	E2E::add( E2E::page( $moved, 'Moved', array(), array( 'parent' => array( 'type' => 'database_id', 'database_id' => 'd0000000-0000-4000-8000-00000000000f' ) ) ) );
	E2E::sync();
	E2E::same( 'twelve posts removed', 12, Sync_Manager::status()['stats']['deleted'] );
	E2E::same( 'recoverable', array( 'trash' ), array_values( array_unique( array_map( static fn( string $id ): string => E2E::post( $id )->post_status ?? 'missing', $deleted ) ) ) );
	E2E::same( 'a page moved elsewhere is no deletion', 'publish', E2E::post( $moved )->post_status );
} );

E2E::scenario( 'websites that refuse to be embedded become cards', static function (): void {
	$embed = static fn( array $headers ): array => E2E::block( 'embed', array( 'url' => E2E::mock_origin() . '/site/article' . ( $headers ? '?' . http_build_query( $headers ) : '' ) ) );
	$cases = array(
		'no restriction'                   => array( array(), true ),
		'X-Frame-Options'                  => array( array( 'x-frame-options' => 'DENY' ), false ),
		'frame-ancestors with other sites' => array( array( 'content-security-policy' => "default-src 'self'; frame-ancestors https://other.example" ), false ),
		'frame-ancestors with any site'    => array( array( 'x-frame-options' => 'DENY', 'content-security-policy' => 'frame-ancestors *' ), true ),
	);
	foreach ( $cases as $name => list( $headers, $framed ) ) {
		$id = E2E::add( E2E::page( E2E::id(), $name ), array( $embed( $headers ) ) );
		E2E::sync();
		$html = E2E::content( $id );
		E2E::check( $name . ( $framed ? ': embedded' : ': card' ), $framed === ( false !== strpos( $html, '<iframe' ) ) && $framed === ( false === strpos( $html, 'notion-embed-card' ) ), $html );
	}
} );

E2E::scenario( 'websites that WordPress knows are embedded by WordPress', static function (): void {
	$known  = 'https://open.spotify.com/track/1?a=1&b=2';
	$answer = "static fn( \$html, \$url ) => '$known' === \$url ? '<blockquote>from Spotify</blockquote>' : \$html";
	foreach ( array( 'classic', 'gutenberg' ) as $format ) {
		E2E::set_option( 'output_format', $format );
		$id = E2E::add( E2E::page( E2E::id(), $format ), array( E2E::block( 'embed', array( 'url' => $known, 'caption' => E2E::rich( 'Caption' ) ) ), E2E::block( 'video', array( 'type' => 'external', 'external' => array( 'url' => $known ) ) ), E2E::block( 'embed', array( 'url' => 'https://unknown.example/' ) ) ) );
		E2E::sync_with( "add_filter( 'pre_oembed_result', $answer, 10, 2 );" );
		$html = E2E::content( $id );
		E2E::check( "$format: only the address is stored", 2 === substr_count( $html, esc_html( $known ) ) && false === strpos( $html, 'from Spotify' ), $html );
		E2E::same( "$format: others are cards", 1, substr_count( $html, 'notion-embed-card ' ) );
		$embed = static fn( $html, $url ) => $known === $url ? '<blockquote>from Spotify</blockquote>' : $html;
		add_filter( 'pre_oembed_result', $embed, 10, 2 );
		$html = E2E::rendered( $id );
		remove_filter( 'pre_oembed_result', $embed );
		E2E::same( "$format: visitors see the embedded website", 2, preg_match_all( '#<div [^>]*class="notion-embed[^>]*>\s*(?:<p>)?<blockquote>from Spotify</blockquote>#', $html ) );
	}
} );

E2E::scenario( 'the schedule follows the settings', static function (): void {
	delete_option( 'foldship_options' );
	Installer::deactivate();
	Installer::activate();
	$event = wp_get_scheduled_event( Sync_Manager::CRON_HOOK );
	E2E::same( 'new installation: every ten minutes', 600, $event ? $event->interval : null );
	E2E::set_option( 'sync_schedule', 'hourly' );
	Installer::activate();
	E2E::same( 'activation keeps the chosen schedule', 'hourly', wp_get_schedule( Sync_Manager::CRON_HOOK ) );
	E2E::set_option( 'sync_schedule', 'manual' );
	Installer::ensure_schedules();
	E2E::same( 'manual: no event', false, wp_next_scheduled( Sync_Manager::CRON_HOOK ) );
	E2E::set_option( 'sync_schedule', 'daily' );
	Installer::ensure_schedules();
	wp_clear_scheduled_hook( Sync_Manager::CRON_HOOK );
	do_action( 'init' );
	E2E::same( 'a lost event returns with the next visit', 'daily', wp_get_schedule( Sync_Manager::CRON_HOOK ) );
	Installer::deactivate();
	E2E::same( 'deactivated: no event', false, wp_next_scheduled( Sync_Manager::CRON_HOOK ) );
} );

E2E::scenario( 'removing the plugin leaves the content, unless told otherwise', static function (): void {
	global $wpdb;
	$settings = get_option( 'foldship_options' );
	E2E::mock( 'put', array( 'files' => array( 'own.png' => array( 'type' => 'image/png', 'base64' => e2e_png( 90 ) ) ) ) );
	$id = E2E::add( E2E::page( E2E::id(), 'Mine' ), array( E2E::block( 'image', array( 'type' => 'file', 'file' => array( 'url' => E2E::mock_origin() . '/files/own.png?X-Amz-Algorithm=AWS4' ) ) ) ) );
	E2E::sync();
	$post  = E2E::post( $id )->ID;
	$other = wp_insert_post( array( 'post_title' => 'notion-by-hand', 'post_status' => 'publish' ) );
	$photo = wp_insert_post( array( 'post_title' => 'notion-photo', 'post_type' => 'attachment', 'post_status' => 'inherit' ) );
	$left  = static fn(): array => $wpdb->get_col( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'foldship\_%'" );

	Installer::uninstall();
	wp_cache_flush();
	E2E::same( 'no settings left', array(), $left() );
	E2E::same( 'no scheduled event left', false, wp_next_scheduled( Sync_Manager::CRON_HOOK ) );
	E2E::same( 'the post is still there', 'publish', get_post_status( $post ) );

	update_option( 'foldship_options', $settings );
	E2E::sync();
	E2E::same( 'a new installation recognizes it', array( 1, $post ), array( E2E::post_count(), E2E::post( $id )->ID ) );

	E2E::set_option( 'delete_on_uninstall', 1 );
	Installer::uninstall();
	wp_cache_flush();
	E2E::same( 'on request, posts and files are deleted', 0, (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE ID <> " . (int) $other . ' AND ID <> ' . (int) $photo . " AND post_type IN ('post', 'attachment')" ) );
	E2E::same( 'other content is not', array( 'publish', 'attachment' ), array( get_post_status( $other ), get_post_type( $photo ) ) );
	E2E::same( 'no settings left', array(), $left() );
} );

E2E::scenario( 'new releases on GitHub are offered as updates', static function (): void {
	require_once ABSPATH . 'wp-admin/includes/plugin-install.php';
	$file     = 'foldship/foldship.php';
	$asset    = static fn( string $version ): array => array( 'name' => "foldship-$version.zip", 'browser_download_url' => "https://github.com/Frank-Loong/Foldship/releases/download/v$version/foldship-$version.zip" );
	$release  = static fn( string $version, bool $beta, ?array $asset ): array => array( 'tag_name' => "v$version", 'prerelease' => $beta, 'html_url' => "https://github.com/Frank-Loong/Foldship/releases/tag/v$version", 'assets' => $asset ? array( $asset ) : array() );
	$releases = array();
	$agents   = array();
	$blocked  = array();
	$checksums = false;
	$internet = static function ( $answer, array $request, string $url ) use ( &$releases, &$agents, &$blocked, &$checksums ) {
		$reply = static fn( int $code, string $body ): array => array( 'headers' => array(), 'body' => $body, 'response' => array( 'code' => $code, 'message' => '' ), 'cookies' => array(), 'filename' => null );
		if ( in_array( wp_parse_url( $url, PHP_URL_HOST ), $blocked, true ) ) {
			return new WP_Error( 'http_request_failed', 'cURL error 28: Connection timed out' );
		}
		if ( false !== strpos( $url, 'api.wordpress.org' ) ) {
			return $reply( 200, '{"plugins":[],"translations":[],"no_update":[]}' );
		}
		$agents[] = $request['user-agent'];
		if ( false !== strpos( $url, 'checksums.txt' ) ) {
			return $checksums ? $reply( 200, str_repeat( 'a', 64 ) . "  foldship-9.2.0.zip\n" ) : $reply( 404, 'Not Found' );
		}
		if ( false !== strpos( $url, '/releases?' ) ) {
			return null === $releases ? $reply( 403, '{"message":"API rate limit exceeded"}' ) : $reply( 200, (string) json_encode( $releases ) );
		}
		return $reply( 200, "=== X ===\nRequires at least: 6.0\nTested up to: 9.9\nRequires PHP: 8.0\n\n== Changelog ==\n= 9.0.0 =\n* **Faster** <b>\n* Better\n\n= 1.0 =\n* First\n\n== Other ==\nx" );
	};
	$look = static function () use ( $file ): array {
		delete_site_transient( 'update_plugins' );
		wp_update_plugins();
		$found = get_site_transient( 'update_plugins' );
		return array( $found->response[ $file ] ?? null, $found->no_update[ $file ] ?? null );
	};
	add_filter( 'pre_http_request', $internet, 10, 3 );
	try {
		$foreign  = array( 'name' => 'something-else-9.9.9.zip', 'browser_download_url' => 'https://github.com/x/something-else-9.9.9.zip' );
		$releases = array( $release( '8.0.0', false, $asset( '8.0.0' ) ), $release( '9.0.0', false, $asset( '9.0.0' ) ), $release( '9.1.0', false, null ), $release( '9.9.9', false, $foreign ) );
		list( $new ) = $look();
		E2E::same( 'the newest complete release is offered', array( '9.0.0', $asset( '9.0.0' )['browser_download_url'], '8.0', '9.9' ), $new ? array( $new->new_version, $new->package, $new->requires_php, $new->tested ) : null );
		E2E::check( 'the plugin describes itself in the language of the site', 0 === strpos( get_plugin_data( FOLDSHIP_FILE )['Description'], 'Publishes Notion databases' ), get_plugin_data( FOLDSHIP_FILE )['Description'] );
		$details = plugins_api( 'plugin_information', array( 'slug' => 'foldship' ) );
		E2E::check( 'its details list the changes', ! is_wp_error( $details ) && false !== strpos( $details->sections['changelog'], '<h4>9.0.0</h4>' ) && 3 === substr_count( $details->sections['changelog'], '<li>' ) && false !== strpos( $details->sections['changelog'], '<strong>Faster</strong> &lt;b&gt;' ), $details );
		E2E::same( 'GitHub does not learn the address of the site', array( 'Foldship' ), array_values( array_unique( $agents ) ) );

		$releases = array( $release( FOLDSHIP_VERSION, str_contains( FOLDSHIP_VERSION, '-' ), $asset( FOLDSHIP_VERSION ) ), $release( '1.0.0', false, $asset( '1.0.0' ) ) );
		list( $new, $same ) = $look();
		E2E::same( 'nothing is offered when this is the newest', array( null, FOLDSHIP_VERSION ), array( $new, $same->new_version ?? null ) );
		$offer = static fn( string $installed ): ?string => apply_filters( 'update_plugins_github.com', false, array( 'UpdateURI' => 'https://github.com/Frank-Loong/Foldship', 'Version' => $installed ), $file, array() )['version'] ?? null;
		$releases = array( $release( '9.0.0-beta.1', true, $asset( '9.0.0-beta.1' ) ), $release( '8.0.0', false, $asset( '8.0.0' ) ) );
		E2E::same( 'beta versions are only for sites that use one', array( '8.0.0', '9.0.0-beta.1' ), array( $offer( '7.0.0' ), $offer( '7.0.0-beta.1' ) ) );
		$releases = array( $release( '9.0.0', false, $asset( '9.0.0' ) ), $release( '9.0.0-beta.1', true, $asset( '9.0.0-beta.1' ) ) );
		E2E::same( 'a beta version is followed by the stable one', '9.0.0', $offer( '9.0.0-beta.1' ) );
		E2E::same( 'other plugins from GitHub are left alone', 'theirs', apply_filters( 'update_plugins_github.com', 'theirs', array( 'UpdateURI' => 'https://github.com/someone/else', 'Version' => '1' ), 'x/x.php', array() ) );
		$releases = null;
		E2E::same( 'nothing happens when GitHub does not answer', array( null, null ), $look() );
		$failure = Updater::check();
		E2E::check( 'and the administrator learns why', is_wp_error( $failure ) && false !== strpos( $failure->get_error_message(), '(HTTP 404)' ), $failure );

		wp_set_current_user( 1 );
		$checksums = true;
		$found     = Updater::check();
		E2E::same( 'a file without a limit answers when the API refuses', '9.2.0', $found['version'] ?? null );
		$update = get_site_transient( 'update_plugins' )->response[ $file ] ?? null;
		E2E::same( 'and names the archive', $asset( '9.2.0' )['browser_download_url'], $update->package ?? null );
		$checksums = false;
		$releases  = array( $release( '9.0.0', false, $asset( '9.0.0' ) ) );
		$blocked   = array( 'api.wordpress.org' );
		delete_site_transient( 'update_plugins' );
		$found = Updater::check();
		E2E::check( 'a server that cannot reach WordPress.org can update, too', '9.0.0' === ( $found['version'] ?? '' ) && false !== strpos( $found['url'], 'upgrade-plugin' ), $found );
		$off = static fn() => (object) array( 'last_checked' => time(), 'response' => array() );
		add_filter( 'pre_site_transient_update_plugins', $off );
		$found = Updater::check();
		remove_filter( 'pre_site_transient_update_plugins', $off );
		E2E::same( 'when another plugin has switched updates off, the release page helps', array( 'version' => '9.0.0', 'url' => 'https://github.com/Frank-Loong/Foldship/releases/tag/v9.0.0' ), $found );
		$blocked = array( 'api.github.com', 'github.com' );
		E2E::check( 'the reason is shown', false !== strpos( Updater::check()->get_error_message(), '(cURL error 28: Connection timed out)' ), Updater::check() );
		E2E::same( 'an update that is known stays known', '9.0.0', Updater::available()['version'] );
	} finally {
		remove_filter( 'pre_http_request', $internet );
		delete_site_transient( 'update_plugins' );
	}
} );

E2E::scenario( 'logs stay readable, small and private', static function (): void {
	$folder = wp_upload_dir()['basedir'] . '/foldship-logs/';
	Logger::clear_logs();
	E2E::set_option( 'debug_level', 3 );
	Logger::init();
	Logger::info_log( 'kept', 'Test' );
	Logger::info_log( 'kept', 'Test' );
	Logger::debug_log( 'too detailed', 'Test' );
	Logger::info_log( str_repeat( '长', 11000 ), 'Test' );
	$name = Logger::get_log_files()[0] ?? '';
	$text = (string) Logger::get_log_content( $name );
	E2E::check( 'messages of the chosen level, once', 1 === substr_count( $text, 'Test: kept' ) && false === strpos( $text, 'too detailed' ), $text );
	E2E::check( 'long messages are cut without breaking a character', 10001 > substr_count( $text, '长' ) && mb_check_encoding( $text, 'UTF-8' ), substr_count( $text, '长' ) );
	E2E::check( 'names cannot be guessed, and the folder is closed', (bool) preg_match( '/^debug-[\d-]{10}-[0-9a-f]{16}-\d{3}\.log$/', $name ) && is_file( $folder . '.htaccess' ) && is_file( $folder . 'index.php' ), $name );
	E2E::same( 'other files cannot be read', null, Logger::get_log_content( '../../../wp-config.php' ) );

	file_put_contents( $folder . $name, str_repeat( str_repeat( '日志', 50 ) . "\n", 20000 ) );
	$text = (string) Logger::get_log_content( $name );
	E2E::check( 'only the end of a large file is shown, from the start of a line', strlen( $text ) <= MB_IN_BYTES && 0 === strpos( $text, '日志' ) && mb_check_encoding( $text, 'UTF-8' ), strlen( $text ) );
	for ( $i = 0; $i < 12; $i++ ) {
		file_put_contents( $folder . Logger::get_log_files()[0], str_repeat( 'x', 5 * MB_IN_BYTES + 1 ) );
		Logger::info_log( "full $i", 'Test' );
	}
	E2E::same( 'a full file is followed by a new one, and ten are kept', 10, count( Logger::get_log_files() ) );
	$name = Logger::get_log_files()[0];
	E2E::check( 'the newest is listed first', filesize( $folder . $name ) < 100 );
	E2E::set_option( 'log_retention_days', 0 );
	touch( $folder . $name, time() - 8 * DAY_IN_SECONDS );
	Logger::run_log_cleanup();
	E2E::same( 'files are kept when asked to', 10, count( Logger::get_log_files() ) );
	E2E::set_option( 'log_retention_days', 7 );
	Logger::run_log_cleanup();
	E2E::check( 'otherwise old files are removed', 9 === count( Logger::get_log_files() ) && ! in_array( $name, Logger::get_log_files(), true ) );
	E2E::same( 'all can be cleared', array( true, array() ), array( Logger::clear_logs(), Logger::get_log_files() ) );
} );

E2E::scenario( 'formulas and diagrams can come from a CDN', static function (): void {
	$url = static function ( string $provider, string $custom = '' ): string {
		foreach ( array( 'enable_cdn' => 1, 'cdn_provider' => $provider, 'custom_cdn_url' => $custom ) as $key => $value ) {
			E2E::set_option( $key, $value );
		}
		return Closure::bind( static fn(): string => self::library_url( 'katex', 'katex.min.js' ), null, \Foldship\Framework\Frontend::class )();
	};
	E2E::check( 'jsDelivr', (bool) preg_match( '#^https://cdn\.jsdelivr\.net/npm/katex@[\d.]+/dist/katex\.min\.js$#', $url( 'jsdelivr' ) ), $url( 'jsdelivr' ) );
	E2E::check( 'unpkg', (bool) preg_match( '#^https://unpkg\.com/katex@[\d.]+/dist/katex\.min\.js$#', $url( 'unpkg' ) ), $url( 'unpkg' ) );
	E2E::check( 'cdnjs', (bool) preg_match( '#^https://cdnjs\.cloudflare\.com/ajax/libs/KaTeX/[\d.]+/katex\.min\.js$#', $url( 'cdnjs' ) ), $url( 'cdnjs' ) );
	E2E::check( 'a mirror', (bool) preg_match( '#^https://cdn\.example/npm/katex@[\d.]+/dist/katex\.min\.js$#', $url( 'custom', 'https://cdn.example/' ) ), $url( 'custom', 'https://cdn.example/' ) );
} );

E2E::scenario( 'the settings speak the chosen language, whatever else the site loads', static function (): void {
	$file  = dirname( __DIR__, 3 ) . '/languages/foldship-zh_CN.mo';
	$site  = static fn(): string => 'zh_CN';
	$other = static function () use ( $file ): string {
		load_textdomain( 'another-plugin', $file, 'zh_CN' );
		return __( 'Overview', 'another-plugin' );
	};
	add_filter( 'locale', $site );
	$other();
	$seen = array();
	foreach ( array( 'auto', 'de_DE', 'ar', 'en_US', 'ja' ) as $language ) {
		E2E::set_option( 'plugin_language', $language );
		I18n::load();
		$others = __( 'Overview', 'another-plugin' );
		$other();
		$seen[ $language ] = array( __( 'Overview', 'foldship' ), $others );
	}
	E2E::same( 'with a plugin in the language of the site', array( '概览', 'Übersicht', 'نظرة عامة', 'Overview', '概要' ), array_column( $seen, 0 ) );
	E2E::same( 'which stays in its own', array( '概览' ), array_values( array_unique( array_column( $seen, 1 ) ) ) );
	// What switch_to_locale() does, for example to write an email.
	unload_textdomain( 'foldship', true );
	do_action( 'change_locale', 'zh_CN' );
	E2E::same( 'also after WordPress has changed the language', '概要', __( 'Overview', 'foldship' ) );
	remove_filter( 'locale', $site );
	E2E::set_option( 'plugin_language', 'auto' );
	unload_textdomain( 'foldship' );
} );

E2E::scenario( 'former addresses of pages lead to the present ones', static function (): void {
	$slug = static fn( string $slug ): array => array( 'Slug' => array( 'type' => 'rich_text', 'rich_text' => E2E::rich( $slug ) ) );
	$id   = E2E::id();
	$sub  = E2E::block( 'child_page', array( 'title' => 'Chapter' ) );
	$put  = static function ( string $name, int $age ) use ( $id, $sub, $slug ): void {
		E2E::add( E2E::page( $id, 'Guide', $slug( $name ), array( 'last_edited_time' => gmdate( 'c', time() - $age ) ) ), array( $sub ) );
	};
	$former = (string) get_option( 'permalink_structure' );
	E2E::set_option( 'databases', array( array( 'id' => E2E::DB, 'post_type' => 'page' ) ) );
	try {
		$GLOBALS['wp_rewrite']->set_permalink_structure( '/%postname%/' );
		E2E::add( E2E::page( $sub['id'], 'Chapter', array(), array( 'parent' => array( 'type' => 'page_id', 'page_id' => $id ) ) ), array( E2E::p( 'text' ) ) );
		$put( 'guide', 7200 );
		E2E::sync();
		$old = array( get_permalink( E2E::post( $id ) ), get_permalink( E2E::post( $sub['id'] ) ) );
		E2E::check( 'the addresses are readable', '/guide/' === substr( $old[0], -7 ) && '/guide/chapter/' === substr( $old[1], -15 ), $old );
		E2E::same( 'an address that never existed leads nowhere', '', Old_Addresses::find( home_url( '/guidebook/' ) ) );
		$put( '手册', 600 );
		E2E::sync();
		$new = array( get_permalink( E2E::post( $id ) ), get_permalink( E2E::post( $sub['id'] ) ) );
		E2E::check( 'the page has moved', $new[0] !== $old[0] && $new[1] !== $old[1], $new );
		E2E::same( 'its former address leads to it', $new, array_map( array( Old_Addresses::class, 'find' ), $old ) );
		$answer = wp_remote_get( $old[1], array( 'redirection' => 0 ) );
		E2E::same( 'and visitors are sent there', array( 301, $new[1] ), array( wp_remote_retrieve_response_code( $answer ), wp_remote_retrieve_header( $answer, 'location' ) ) );
		E2E::same( 'whatever follows it', $new[0], Old_Addresses::find( strtoupper( $old[0] ) . '?utm=1' ) );
		E2E::same( 'but nothing is made up below it', '', Old_Addresses::find( $old[0] . 'missing/' ) );
		$put( 'manual', 300 );
		E2E::sync();
		$last = get_permalink( E2E::post( $id ) );
		E2E::same( 'also after another move', array( $last, $last ), array( Old_Addresses::find( $old[0] ), Old_Addresses::find( $new[0] ) ) );
		$put( 'guide', 200 );
		E2E::sync();
		E2E::same( 'an address in use again is no former one', '', Old_Addresses::find( $old[0] ) );
		wp_update_post( array( 'ID' => E2E::post( $id )->ID, 'post_status' => 'draft' ) );
		E2E::same( 'drafts stay hidden', '', Old_Addresses::find( $last ) );
	} finally {
		$GLOBALS['wp_rewrite']->set_permalink_structure( $former );
	}
} );

E2E::scenario( 'knowledge base navigation and cache purging follow synced pages', static function (): void {
	delete_option( 'foldship_e2e_purged' );
	$type  = array( 'Type' => E2E::select( 'Page' ) );
	$child = E2E::block( 'child_page', array( 'title' => 'Setup' ) );
	$grand = E2E::block( 'child_page', array( 'title' => 'API Key' ) );
	$root  = E2E::id();
	$below = static fn( string $id ): array => array( 'parent' => array( 'type' => 'page_id', 'page_id' => $id ) );
	$bare  = static fn( string $id, string $title, string $above ): array => array_merge( E2E::page( $id, $title ), $below( $above ), array( 'properties' => array( 'title' => array( 'id' => 'title', 'type' => 'title', 'title' => array( array( 'plain_text' => $title ) ) ) ) ) );
	E2E::add( E2E::page( $root, 'Docs', $type ), array( $child ) );
	E2E::add( $bare( $child['id'], 'Setup', $root ), array( $grand ) );
	E2E::add( $bare( $grand['id'], 'API Key', $child['id'] ), array( E2E::p( 'Key guide' ) ) );
	E2E::sync_with( 'add_action( "foldship_cache_purged", static fn( $ids ) => update_option( "foldship_e2e_purged", array_values( array_unique( array_merge( (array) get_option( "foldship_e2e_purged", array() ), $ids ) ) ) ) );' );

	$purged     = (array) get_option( 'foldship_e2e_purged', array() );
	$root_post  = E2E::post( $root );
	$grand_post = E2E::post( $grand['id'] );
	E2E::check( 'changed posts trigger automatic cache purge', in_array( $root_post->ID, $purged, true ) && in_array( $grand_post->ID, $purged, true ), $purged );

	$GLOBALS['post'] = $grand_post;
	setup_postdata( $grand_post );
	$nav = do_shortcode( '[foldship_nav]' );
	wp_reset_postdata();

	E2E::check( 'shortcode renders nav root', false !== strpos( $nav, 'notion-kb-nav-root' ) && false !== strpos( $nav, 'Docs' ), $nav );
	E2E::check( 'ancestor branch opens automatically', false !== strpos( $nav, '<details class="notion-kb-nav-group" open>' ), $nav );
	E2E::check( 'current page is marked active', false !== strpos( $nav, 'aria-current="page">API Key</a>' ), $nav );
} );
