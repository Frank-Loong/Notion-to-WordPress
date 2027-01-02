<?php
declare(strict_types=1);

namespace Foldship\Admin;

use Foldship\Core\Logger;
use Foldship\Core\Settings;
use Foldship\Core\Text_Processor;
use Foldship\Framework\I18n;
use Foldship\Framework\Installer;
use Foldship\Framework\Placed_Databases;
// github:start
use Foldship\Framework\Updater;
// github:end
use Foldship\Handlers\Address_Writer;
use Foldship\Handlers\Notifier;
use Foldship\Handlers\Webhook;
use Foldship\Services\API;
use Foldship\Services\API_Exception;
use Foldship\Services\Cover_Font;
use Foldship\Services\Cover_Image;
use Foldship\Services\Database_Config;
use Foldship\Services\Sync_Manager;
use Foldship\Utils\Database_Index;
use Foldship\Utils\Helper;
use Throwable;
use WP_Error;
use WP_Post;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The settings page and the requests it makes. */
final class Settings_Page {

	public const SLUG = 'foldship';

	private const HOOK_SUFFIX    = 'toplevel_page_foldship';
	private const NONCE          = 'foldship_nonce';
	private const SETTINGS_NONCE = 'foldship_options_update';

	/** Pages that a preview names. */
	private const MAX_PREVIEWS = 100;

	/** Requests of the page: action suffix => method. */
	private const ACTIONS = array(
		'save_settings'       => 'save_settings',
		'find_sources'        => 'find_sources',
		'read_database'       => 'read_database',
		'manual_sync'         => 'start_sync',
		'preview_sync'        => 'preview_sync',
		'sync_step'           => 'continue_sync',
		'cancel_sync'         => 'cancel_sync',
		'get_state'           => 'state',
		'enable_webhook'      => 'enable_webhook',
		'get_webhook'         => 'webhook_state',
		'reset_webhook_token' => 'reset_webhook_token',
		'test_notification'   => 'test_notification',
		'view_log'            => 'view_log',
		'clear_logs'          => 'clear_logs',
		'create_index'        => 'create_index',
		'remove_index'        => 'remove_index',
		// github:start
		'check_update'        => 'check_update',
		// github:end
	);

	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_menu_page' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( Helper::plugin_path( 'foldship.php' ) ), array( $this, 'add_settings_link' ) );
		foreach ( self::ACTIONS as $action => $method ) {
			add_action( 'wp_ajax_foldship_' . $action, fn() => $this->answer( $method ) );
		}
	}

	public function add_menu_page(): void {
		// WordPress recolours an SVG with a fill to match the admin colour scheme.
		$icon = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"><path fill="#a7aaad" d="M9.6 2.2 5.4 9.9l4.2 1.6ZM10.4 2.2v9.3l4.2-1.6ZM1 8.9l8.6 3.3v5.3H5.3a1.5 1.5 0 0 1-1.3-.7ZM19 8.9l-8.6 3.3v5.3h4.3a1.5 1.5 0 0 0 1.3-.7Z"/></svg>';
		add_menu_page(
			'Foldship',
			'Foldship',
			'manage_options',
			self::SLUG,
			array( $this, 'render' ),
			'data:image/svg+xml;base64,' . base64_encode( $icon ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions -- The format of an image address.
			99
		);
	}

	/**
	 * @param array<int|string, string> $links
	 * @return array<int|string, string>
	 */
	public function add_settings_link( $links ): array {
		return array_merge(
			array( 'settings' => '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Settings', 'foldship' ) . '</a>' ),
			(array) $links
		);
	}

	public static function url(): string {
		return admin_url( 'admin.php?page=' . self::SLUG );
	}

	/** @param mixed $hook_suffix */
	public function enqueue_assets( $hook_suffix ): void {
		if ( self::HOOK_SUFFIX !== $hook_suffix ) {
			return;
		}
		$data = array(
			'ajax_url' => admin_url( 'admin-ajax.php' ),
			'nonce'    => wp_create_nonce( self::NONCE ),
			'locale'   => str_replace( '_', '-', I18n::locale() ),
			'state'    => $this->state(),
			'webhook'  => Webhook::state(),
			// github:start
			'update'   => Updater::available(),
			// github:end
			'i18n'     => self::script_texts(),
		);
		wp_register_style( 'foldship-admin', false, array(), FOLDSHIP_VERSION );
		wp_enqueue_style( 'foldship-admin' );
		wp_add_inline_style( 'foldship-admin', Helper::asset( 'css/admin.css' ) );
		wp_register_script( 'foldship-admin', false, array(), FOLDSHIP_VERSION, true );
		wp_enqueue_script( 'foldship-admin' );
		wp_add_inline_script( 'foldship-admin', 'window.foldship = ' . wp_json_encode( $data ) . ';', 'before' );
		wp_add_inline_script( 'foldship-admin', Helper::asset( 'js/admin.js' ) );
	}

	public function render(): void {
		$settings = Settings::all();
		if ( '' === $settings['webhook_token'] ) {
			$settings['webhook_token'] = wp_generate_password( 32, false );
			Settings::update( array( 'webhook_token' => $settings['webhook_token'] ) );
		}
		require __DIR__ . '/views/page.php';
	}

	// ==================== Requests ====================

	private function answer( string $method ): void {
		$is_form = 'save_settings' === $method;
		if ( ! check_ajax_referer( $is_form ? self::SETTINGS_NONCE : self::NONCE, $is_form ? 'foldship_options_nonce' : 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Your session has expired. Reload the page.', 'foldship' ) ), 403 );
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do this', 'foldship' ) ), 403 );
		}
		try {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified above; every method sanitizes what it reads.
			$result = $this->$method( wp_unslash( $_POST ) );
		} catch ( Throwable $error ) {
			Logger::error_log( $error->getMessage(), 'Admin' );
			$result = new WP_Error( 'failed', $error->getMessage() );
		}
		if ( is_wp_error( $result ) ) {
			wp_send_json_error(
				array(
					'message' => $result->get_error_message(),
					'field'   => (string) $result->get_error_data(),
				),
				400
			);
		}
		wp_send_json_success( $result );
	}

	/**
	 * @param array<string, mixed> $request
	 * @return array<string, mixed>|WP_Error
	 */
	private function save_settings( array $request ) {
		$settings = Settings::from_form( $request );
		if ( is_wp_error( $settings ) ) {
			return $settings;
		}
		if ( $settings['cover_images'] && ! Settings::get( 'cover_images' ) ) {
			if ( ! Cover_Image::is_possible() ) {
				return new WP_Error( 'invalid', __( 'Your server cannot do this. It needs the PHP extension GD with FreeType.', 'foldship' ), 'cover_images' );
			}
			if ( '' === Cover_Font::path( Cover_Font::of_site() ) ) {
				return new WP_Error( 'invalid', __( 'The font could not be downloaded. Your server must be able to reach fonts.gstatic.com.', 'foldship' ), 'cover_images' );
			}
		}
		if ( Settings::get( 'address_property' ) !== $settings['address_property'] ) {
			// Another property does not have the addresses yet.
			delete_post_meta_by_key( Address_Writer::META_ADDRESS );
		}
		Settings::update( $settings );
		Logger::init();
		Installer::ensure_schedules();
		Placed_Databases::schedule();
		return $this->state();
	}

	/**
	 * Read something with the entered key, or else with the saved one.
	 *
	 * @param array<string, mixed>             $request
	 * @param callable(API): array<mixed> $read
	 * @return array<mixed>|WP_Error
	 */
	private static function read( array $request, callable $read ) {
		$api_key = Settings::has_fixed_key() ? '' : self::text( $request, 'api_key' );
		$api_key = '' !== $api_key ? $api_key : (string) Settings::get( 'notion_api_key' );
		if ( ! Settings::is_api_key( $api_key ) ) {
			return new WP_Error( 'invalid', __( 'Enter a valid Notion key first.', 'foldship' ), 'notion_api_key' );
		}
		try {
			return $read( new API( $api_key ) );
		} catch ( API_Exception $error ) {
			if ( 401 === $error->getCode() ) {
				return new WP_Error( 'invalid', __( 'Notion does not accept this key. It may have expired. Copy it again from your connection in Notion.', 'foldship' ), 'notion_api_key' );
			}
			if ( $error->is_inaccessible() ) {
				return new WP_Error( 'invalid', __( 'Not found. In Notion, open your connection and choose the database or page under “Content access”.', 'foldship' ), 'database' );
			}
			throw $error;
		}
	}

	/**
	 * Databases and pages to choose from.
	 *
	 * @param array<string, mixed> $request
	 * @return array<mixed>|WP_Error
	 */
	private function find_sources( array $request ) {
		return self::read( $request, static fn( API $api ): array => $api->find_sources() );
	}

	/**
	 * Name and properties of a database or page, which also shows that it can be read.
	 *
	 * @param array<string, mixed> $request
	 * @return array<string, mixed>|WP_Error
	 */
	private function read_database( array $request ) {
		$id = Database_Config::parse_id( self::text( $request, 'database_id' ) );
		if ( '' === $id ) {
			return new WP_Error( 'invalid', __( 'This is not a Notion link. Paste the link of a database or page, or its 32-character ID.', 'foldship' ), 'database' );
		}
		$database = self::read(
			$request,
			static function ( API $api ) use ( $id ): array {
				try {
					return $api->get_database( $id );
				} catch ( API_Exception $error ) {
					if ( ! $error->is_page() ) {
						throw $error;
					}
					return $api->get_page( $id );
				}
			}
		);
		if ( is_wp_error( $database ) ) {
			return $database;
		}
		if ( 'page' === ( $database['object'] ?? '' ) ) {
			return array(
				'type'       => 'page',
				'title'      => API::page_title( $database ),
				'properties' => array(),
			);
		}
		$properties = array();
		foreach ( $database['properties'] ?? array() as $name => $property ) {
			$type         = (string) ( $property['type'] ?? '' );
			$properties[] = array(
				'name'    => (string) $name,
				'type'    => $type,
				'options' => array_column( $property[ $type ]['options'] ?? array(), 'name' ),
			);
		}
		return array(
			'type'       => 'database',
			'title'      => Text_Processor::get_text_from_rich_text( $database['title'] ?? array() ),
			'properties' => $properties,
		);
	}

	/**
	 * @param array<string, mixed> $request
	 * @return array<string, mixed>|WP_Error
	 */
	private function start_sync( array $request ) {
		$started = Sync_Manager::start( 'manual', '1' !== self::text( $request, 'full' ), true );
		if ( is_wp_error( $started ) ) {
			return $started;
		}
		// The page drives the sync; WP-Cron takes over when it is closed.
		Sync_Manager::schedule_continuation( MINUTE_IN_SECONDS );
		return $this->state();
	}

	/**
	 * What "Sync now" would do.
	 *
	 * @return array{complete: bool, create: int, update: int, check: int, pages: array<int, array{title: string, action: string, status: string}>}
	 */
	private function preview_sync(): array {
		$preview = Sync_Manager::preview( true, true, Sync_Manager::INTERACTIVE_SECONDS );
		$counts  = array_count_values( array_column( $preview['pages'], 'action' ) );
		$labels  = array(
			'publish' => __( 'Published', 'foldship' ),
			'pending' => __( 'Pending review', 'foldship' ),
			'private' => __( 'Private', 'foldship' ),
			'draft'   => __( 'Draft', 'foldship' ),
		);
		$pages   = array();
		foreach ( $preview['pages'] as $page ) {
			if ( 'check' !== $page['action'] && count( $pages ) < self::MAX_PREVIEWS ) {
				$pages[] = array(
					'title'  => $page['title'],
					'action' => $page['action'],
					'status' => $labels[ $page['status'] ] ?? '',
				);
			}
		}
		return array(
			'complete' => $preview['complete'],
			'create'   => $counts['create'] ?? 0,
			'update'   => $counts['update'] ?? 0,
			'check'    => $counts['check'] ?? 0,
			'pages'    => $pages,
		);
	}

	/** @return array<string, mixed> */
	private function continue_sync(): array {
		$worked = Sync_Manager::step( Sync_Manager::INTERACTIVE_SECONDS );
		if ( 'running' === Sync_Manager::status()['status'] ) {
			Sync_Manager::schedule_continuation( MINUTE_IN_SECONDS );
		}
		return array_merge( $this->state(), array( 'busy' => ! $worked ) );
	}

	/** @return array<string, mixed> */
	private function cancel_sync(): array {
		Sync_Manager::cancel();
		return $this->state();
	}

	/**
	 * Takes effect at once, because Notion contacts the site while the settings are still open.
	 *
	 * @param array<string, mixed> $request
	 * @return array<string, mixed>
	 */
	private function enable_webhook( array $request ): array {
		$is_enabled = '1' === self::text( $request, 'enabled' );
		Settings::update( array( 'webhook_enabled' => (int) $is_enabled ) );
		return array( 'obstacle' => $is_enabled ? Webhook::find_obstacle() : '' ) + $this->webhook_state();
	}

	/** @return array<string, mixed> */
	private function webhook_state(): array {
		return Webhook::state();
	}

	/** @return array<string, mixed> */
	private function reset_webhook_token(): array {
		Webhook::set_token( '' );
		return $this->webhook_state();
	}

	/**
	 * @param array<string, mixed> $request
	 * @return array{message: string}|WP_Error
	 */
	private function test_notification( array $request ) {
		$error = Notifier::test( esc_url_raw( self::text( $request, 'url' ), array( 'https' ) ) );
		return '' === $error ? array( 'message' => __( 'Message sent', 'foldship' ) ) : new WP_Error( 'failed', $error, 'notify_url' );
	}

	/**
	 * @param array<string, mixed> $request
	 * @return array{content: string}|WP_Error
	 */
	private function view_log( array $request ) {
		$content = Logger::get_log_content( self::text( $request, 'file' ) );
		return null === $content ? new WP_Error( 'missing', __( 'The log file does not exist.', 'foldship' ) ) : array( 'content' => $content );
	}

	/** @return array{message: string}|WP_Error */
	private function clear_logs() {
		return Logger::clear_logs()
			? array( 'message' => __( 'Logs cleared', 'foldship' ) )
			: new WP_Error( 'failed', __( 'A log file could not be deleted.', 'foldship' ) );
	}

	/** @return array{message: string}|WP_Error */
	private function create_index() {
		return Database_Index::create()
			? array( 'message' => __( 'Index created', 'foldship' ) )
			: new WP_Error( 'failed', __( 'The index could not be created. The database user may lack the INDEX privilege.', 'foldship' ) );
	}

	/** @return array{message: string}|WP_Error */
	private function remove_index() {
		return Database_Index::drop()
			? array( 'message' => __( 'Index removed', 'foldship' ) )
			: new WP_Error( 'failed', __( 'The index could not be removed. The database user may lack the INDEX privilege.', 'foldship' ) );
	}

	// github:start
	/** @return array<string, string>|WP_Error */
	private function check_update() {
		return Updater::check();
	}
	// github:end

	/** @param array<string, mixed> $request */
	private static function text( array $request, string $name ): string {
		return isset( $request[ $name ] ) && is_scalar( $request[ $name ] ) ? trim( sanitize_text_field( (string) $request[ $name ] ) ) : '';
	}

	// ==================== State ====================

	/** @return array<string, mixed> What the page shows besides the settings. Times are Unix timestamps, 0 for none. */
	private function state(): array {
		$next_run = (int) wp_next_scheduled( Sync_Manager::CRON_HOOK );
		return array_merge(
			self::count_posts(),
			array(
				'configured'    => Settings::is_configured(),
				'key_fixed'     => Settings::has_fixed_key(),
				'key_hint'      => substr( (string) Settings::get( 'notion_api_key' ), -4 ),
				'last_sync'     => Sync_Manager::last_success(),
				'next_run'      => $next_run,
				// WP-Cron only runs when someone visits the site, or not at all if it is disabled without a replacement.
				'schedule_late' => $next_run > 0 && $next_run < time() - 30 * MINUTE_IN_SECONDS,
				'job'           => Sync_Manager::status(),
				'recent'        => self::recent_posts(),
				'history'       => Sync_Manager::history(),
			)
		);
	}

	/** @return array{imported: int, published: int, drafts: int} */
	private static function count_posts(): array {
		global $wpdb;
		$rows   = $wpdb->get_results(
			"SELECT p.post_status AS status, COUNT(DISTINCT p.ID) AS total
			FROM {$wpdb->postmeta} m
			INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id
			WHERE m.meta_key = '_notion_page_id' AND p.post_status NOT IN ('trash', 'auto-draft', 'inherit')
			GROUP BY p.post_status"
		);
		$counts = array_map( 'intval', array_column( (array) $rows, 'total', 'status' ) );
		return array(
			'imported'  => array_sum( $counts ),
			'published' => $counts['publish'] ?? 0,
			'drafts'    => $counts['draft'] ?? 0,
		);
	}

	/** @return array<int, array{title: string, url: string, notion: string, status: string, time: int}> What was updated last. */
	private static function recent_posts(): array {
		$posts = get_posts(
			array(
				'post_type'      => 'any',
				'post_status'    => array( 'publish', 'future', 'private', 'pending', 'draft' ),
				'meta_key'       => '_notion_page_id', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- The key is indexed.
				'orderby'        => 'modified',
				'posts_per_page' => 5,
			)
		);
		return array_map(
			static function ( WP_Post $post ): array {
				$status = get_post_status_object( (string) $post->post_status );
				return array(
					'title'  => html_entity_decode( $post->post_title, ENT_QUOTES, 'UTF-8' ),
					'url'    => (string) ( 'publish' === $post->post_status ? get_permalink( $post ) : get_preview_post_link( $post ) ),
					'notion' => Post_Screens::notion_url( $post->ID ),
					'status' => 'publish' === $post->post_status || null === $status ? '' : (string) $status->label,
					'time'   => (int) get_post_modified_time( 'U', true, $post ),
				);
			},
			$posts
		);
	}

	/** @return array<string, string> */
	private static function script_texts(): array {
		return array(
			'request_failed'    => __( 'The request failed. Check your connection and try again.', 'foldship' ),
			'session_expired'   => __( 'Your session has expired. Reload the page.', 'foldship' ),
			'saved'             => __( 'Settings saved', 'foldship' ),
			'unsaved'           => __( 'You have unsaved changes', 'foldship' ),
			'save_first'        => __( 'Save the settings before starting a sync.', 'foldship' ),
			'copied'            => __( 'Copied', 'foldship' ),
			'copy_failed'       => __( 'Copying failed. Please copy the text yourself.', 'foldship' ),
			/* translators: %1$s: last characters of the saved key. */
			'key_saved'         => __( 'Saved, ends in %1$s', 'foldship' ),
			'key_removed'       => __( 'Removed when you save', 'foldship' ),
			'webhook_waiting'   => __( 'Waiting for Notion to send the token…', 'foldship' ),
			'webhook_token'     => __( 'The token is here. Paste it into the verification window in Notion.', 'foldship' ),
			/* translators: %1$s: relative time, such as "3 minutes ago". */
			'webhook_connected' => __( 'Connected. Last notification: %1$s', 'foldship' ),
			/* translators: 1: relative time, such as "3 minutes ago". 2: reason. */
			'webhook_refused'   => __( '%1$s, a request was refused: %2$s', 'foldship' ),
			/* translators: %1$s: technical reason, such as "HTTP 403". */
			'webhook_obstacle'  => __( 'Even the site itself cannot reach this address (%1$s). Check whether a security plugin, firewall or CDN blocks /wp-json/.', 'foldship' ),
			'log_empty'         => __( '(empty)', 'foldship' ),
			'close'             => __( 'Close', 'foldship' ),
			// github:start
			'update_none'       => __( 'This is the newest version', 'foldship' ),
			/* translators: %1$s: version number. */
			'update_found'      => __( 'Version %1$s is available', 'foldship' ),
			// github:end
			// Dialogs.
			'page_title'        => __( 'Publish this page?', 'foldship' ),
			'page_text'         => __( 'This is a page, not a database. It becomes public together with all of its subpages.', 'foldship' ),
			'page_yes'          => __( 'Publish', 'foldship' ),
			'full_title'        => __( 'Import everything again?', 'foldship' ),
			'full_text'         => __( 'Every page is read and updated again. This takes a while when there are many.', 'foldship' ),
			'full_yes'          => __( 'Full sync', 'foldship' ),
			'clear_title'       => __( 'Clear all logs?', 'foldship' ),
			'clear_text'        => __( 'This cannot be undone.', 'foldship' ),
			'clear_yes'         => __( 'Clear', 'foldship' ),
			'reset_title'       => __( 'Receive a new token?', 'foldship' ),
			'reset_text'        => __( 'The current token stops working. Until a new one arrives, change notifications are not accepted.', 'foldship' ),
			'reset_yes'         => __( 'Receive a new one', 'foldship' ),
			// Status.
			'never'             => __( 'Never', 'foldship' ),
			'off'               => __( 'Off', 'foldship' ),
			'just_now'          => __( 'Just now', 'foldship' ),
			'soon'              => __( 'Any moment', 'foldship' ),
			'status_ready'      => __( 'Ready to sync', 'foldship' ),
			'status_ready_text' => __( 'Start a sync to publish your Notion content here.', 'foldship' ),
			'status_running'    => __( 'Syncing', 'foldship' ),
			'status_completed'  => __( 'Everything is up to date', 'foldship' ),
			/* translators: %1$s: number of pages. */
			'status_errors'     => __( 'Pages that could not be synced: %1$s', 'foldship' ),
			'status_aborted'    => __( 'Sync could not finish', 'foldship' ),
			'status_cancelled'  => __( 'Sync stopped', 'foldship' ),
			'status_retry'      => __( 'The next sync tries them again.', 'foldship' ),
			'listing'           => __( 'Reading the list of pages…', 'foldship' ),
			/* translators: 1: number of finished pages, 2: number of pages. */
			'progress'          => __( 'Page %1$s of %2$s', 'foldship' ),
			/* translators: 1: number of the current database, 2: number of databases. */
			'database'          => __( 'Database %1$s of %2$s', 'foldship' ),
			'background'        => __( 'You can leave this page. The sync continues in the background.', 'foldship' ),
			'waiting'           => __( 'Connection lost, trying again…', 'foldship' ),
			'cancelling'        => __( 'Stopping…', 'foldship' ),
			// Results.
			'no_changes'        => __( 'No changes', 'foldship' ),
			/* translators: %1$s: number of pages. */
			'imported'          => __( '%1$s new', 'foldship' ),
			/* translators: %1$s: number of pages. */
			'updated'           => __( '%1$s updated', 'foldship' ),
			/* translators: %1$s: number of pages. */
			'deleted'           => __( '%1$s removed', 'foldship' ),
			/* translators: %1$s: number of pages. */
			'failed'            => __( '%1$s failed', 'foldship' ),
			'aborted'           => __( 'Not completed', 'foldship' ),
			'cancelled'         => __( 'Stopped', 'foldship' ),
			'preview_none'      => __( 'A sync would change nothing.', 'foldship' ),
			/* translators: %1$s: number of pages. */
			'preview_updates'   => __( '%1$s to update', 'foldship' ),
			/* translators: %1$s: number of pages. */
			'preview_checks'    => __( '%1$s to check', 'foldship' ),
			/* translators: %1$s: number of pages. */
			'preview_more'      => __( 'and %1$s more', 'foldship' ),
			'preview_partial'   => __( 'Only the first pages were looked at, because there are many.', 'foldship' ),
			'preview_create'    => __( 'New', 'foldship' ),
			'preview_update'    => __( 'Update', 'foldship' ),
			'trigger_manual'    => __( 'Manual sync', 'foldship' ),
			'trigger_cron'      => __( 'Scheduled sync', 'foldship' ),
			'trigger_webhook'   => __( 'Change notification', 'foldship' ),
			'trigger_post'      => __( 'Single update', 'foldship' ),
			'trigger_cli'       => __( 'Command line', 'foldship' ),
			// Databases and properties.
			'checking'          => __( 'Connecting…', 'foldship' ),
			/* translators: %1$s: number of properties. */
			'connected'         => __( 'Connected, %1$s properties', 'foldship' ),
			'connected_page'    => __( 'Connected, with its subpages', 'foldship' ),
			'new_database'      => __( 'New database or page', 'foldship' ),
			'source_database'   => __( 'Database', 'foldship' ),
			'source_page'       => __( 'Page with its subpages', 'foldship' ),
			'untitled'          => __( 'Untitled', 'foldship' ),
			'open_in_notion'    => __( 'Open in Notion', 'foldship' ),
			'finding'           => __( 'Looking for what the key can read…', 'foldship' ),
			'nothing_shared'    => __( 'The key works, but it cannot read anything yet. In Notion, open your connection and choose the databases or pages under “Content access”.', 'foldship' ),
			'pages_only'        => __( 'Pages without a database have no properties. Their title and cover are used.', 'foldship' ),
			'reading'           => __( 'Reading properties…', 'foldship' ),
			'no_properties'     => __( 'The properties of the database could not be read. Check the Connection page.', 'foldship' ),
			'no_match'          => __( 'Not in the database', 'foldship' ),
			'not_synced'        => __( 'Not synced', 'foldship' ),
			'checked'           => __( 'When checked', 'foldship' ),
		);
	}
}
