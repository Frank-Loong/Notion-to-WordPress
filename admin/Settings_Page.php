<?php
declare(strict_types=1);

namespace NTWP\Admin;

use NTWP\Core\Logger;
use NTWP\Core\Settings;
use NTWP\Core\Text_Processor;
use NTWP\Framework\I18n;
use NTWP\Framework\Installer;
use NTWP\Handlers\Webhook;
use NTWP\Services\API;
use NTWP\Services\API_Exception;
use NTWP\Services\Database_Config;
use NTWP\Services\Sync_Manager;
use NTWP\Utils\Database_Index_Manager;
use NTWP\Utils\Helper;
use Throwable;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The settings page and the requests it makes. */
final class Settings_Page {

	public const SLUG = 'notion-to-wordpress';

	private const HOOK_SUFFIX    = 'toplevel_page_notion-to-wordpress';
	private const NONCE          = 'notion_to_wordpress_nonce';
	private const SETTINGS_NONCE = 'notion_to_wordpress_options_update';

	/** Requests of the page: action suffix => method. */
	private const ACTIONS = array(
		'save_settings'       => 'save_settings',
		'read_database'       => 'read_database',
		'manual_sync'         => 'start_sync',
		'sync_step'           => 'continue_sync',
		'cancel_sync'         => 'cancel_sync',
		'get_state'           => 'state',
		'enable_webhook'      => 'enable_webhook',
		'get_webhook'         => 'webhook_state',
		'reset_webhook_token' => 'reset_webhook_token',
		'view_log'            => 'view_log',
		'clear_logs'          => 'clear_logs',
		'create_index'        => 'create_index',
		'remove_index'        => 'remove_index',
	);

	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_menu_page' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( Helper::plugin_path( 'notion-to-wordpress.php' ) ), array( $this, 'add_settings_link' ) );
		foreach ( self::ACTIONS as $action => $method ) {
			add_action( 'wp_ajax_notion_to_wordpress_' . $action, fn() => $this->answer( $method ) );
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
			array( 'settings' => '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Settings', 'notion-to-wordpress' ) . '</a>' ),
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
			'i18n'     => self::script_texts(),
		);
		wp_register_style( 'ntwp-admin', false, array(), NOTION_TO_WORDPRESS_VERSION );
		wp_enqueue_style( 'ntwp-admin' );
		wp_add_inline_style( 'ntwp-admin', Helper::asset( 'css/admin.css' ) );
		wp_register_script( 'ntwp-admin', false, array(), NOTION_TO_WORDPRESS_VERSION, true );
		wp_enqueue_script( 'ntwp-admin' );
		wp_add_inline_script( 'ntwp-admin', 'window.notionToWp = ' . wp_json_encode( $data ) . ';', 'before' );
		wp_add_inline_script( 'ntwp-admin', Helper::asset( 'js/admin.js' ) );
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
		if ( ! check_ajax_referer( $is_form ? self::SETTINGS_NONCE : self::NONCE, $is_form ? 'notion_to_wordpress_options_nonce' : 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Your session has expired. Reload the page.', 'notion-to-wordpress' ) ), 403 );
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to do this', 'notion-to-wordpress' ) ), 403 );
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
		Settings::update( $settings );
		Logger::init();
		Installer::ensure_schedules();
		return $this->state();
	}

	/**
	 * Name and properties of a database, which also shows that it can be read.
	 *
	 * @param array<string, mixed> $request
	 * @return array<string, mixed>|WP_Error
	 */
	private function read_database( array $request ) {
		$api_key = self::text( $request, 'api_key' );
		$api_key = '' !== $api_key ? $api_key : (string) Settings::get( 'notion_api_key' );
		$id      = Database_Config::parse_id( self::text( $request, 'database_id' ) );
		if ( ! Settings::is_api_key( $api_key ) ) {
			return new WP_Error( 'invalid', __( 'Enter a valid Notion key first.', 'notion-to-wordpress' ), 'notion_api_key' );
		}
		if ( '' === $id ) {
			return new WP_Error( 'invalid', __( 'That is not a database. Paste a Notion database link or the 32-character database ID.', 'notion-to-wordpress' ), 'database' );
		}
		try {
			$database = ( new API( $api_key ) )->get_database( $id );
		} catch ( API_Exception $error ) {
			if ( 401 === $error->getCode() ) {
				return new WP_Error( 'invalid', __( 'Notion does not accept this key. Please copy it again.', 'notion-to-wordpress' ), 'notion_api_key' );
			}
			if ( $error->is_inaccessible() ) {
				return new WP_Error( 'invalid', __( 'Database not found. Open it in Notion and choose your integration under “Connections” in the “···” menu.', 'notion-to-wordpress' ), 'database' );
			}
			throw $error;
		}
		$properties = array();
		foreach ( $database['properties'] ?? array() as $name => $property ) {
			$properties[] = array(
				'name' => (string) $name,
				'type' => (string) ( $property['type'] ?? '' ),
			);
		}
		return array(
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
	 * @return array{content: string}|WP_Error
	 */
	private function view_log( array $request ) {
		$content = Logger::get_log_content( self::text( $request, 'file' ) );
		return null === $content ? new WP_Error( 'missing', __( 'The log file does not exist.', 'notion-to-wordpress' ) ) : array( 'content' => $content );
	}

	/** @return array{message: string}|WP_Error */
	private function clear_logs() {
		return Logger::clear_logs()
			? array( 'message' => __( 'Logs cleared', 'notion-to-wordpress' ) )
			: new WP_Error( 'failed', __( 'A log file could not be deleted.', 'notion-to-wordpress' ) );
	}

	/** @return array{message: string}|WP_Error */
	private function create_index() {
		return Database_Index_Manager::create_recommended_indexes()
			? array( 'message' => __( 'Index created', 'notion-to-wordpress' ) )
			: new WP_Error( 'failed', __( 'The index could not be created. The database user may lack the INDEX privilege.', 'notion-to-wordpress' ) );
	}

	/** @return array{message: string}|WP_Error */
	private function remove_index() {
		return Database_Index_Manager::drop_recommended_indexes()
			? array( 'message' => __( 'Index removed', 'notion-to-wordpress' ) )
			: new WP_Error( 'failed', __( 'The index could not be removed. The database user may lack the INDEX privilege.', 'notion-to-wordpress' ) );
	}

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
				'key_hint'      => substr( (string) Settings::get( 'notion_api_key' ), -4 ),
				'last_sync'     => Sync_Manager::last_success(),
				'next_run'      => $next_run,
				// WP-Cron only runs when someone visits the site, or not at all if it is disabled without a replacement.
				'schedule_late' => $next_run > 0 && $next_run < time() - 30 * MINUTE_IN_SECONDS,
				'job'           => Sync_Manager::status(),
				'history'       => Sync_Manager::history(),
			)
		);
	}

	/** @return array{imported: int, published: int} */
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
		);
	}

	/** @return array<string, string> */
	private static function script_texts(): array {
		return array(
			'request_failed'    => __( 'The request failed. Check your connection and try again.', 'notion-to-wordpress' ),
			'session_expired'   => __( 'Your session has expired. Reload the page.', 'notion-to-wordpress' ),
			'saved'             => __( 'Settings saved', 'notion-to-wordpress' ),
			'unsaved'           => __( 'You have unsaved changes', 'notion-to-wordpress' ),
			'save_first'        => __( 'Save the settings before starting a sync.', 'notion-to-wordpress' ),
			'copied'            => __( 'Copied', 'notion-to-wordpress' ),
			'copy_failed'       => __( 'Copying failed. Please copy the text yourself.', 'notion-to-wordpress' ),
			/* translators: %1$s: last characters of the saved key. */
			'key_saved'         => __( 'Saved, ends in %1$s', 'notion-to-wordpress' ),
			'key_removed'       => __( 'Removed when you save', 'notion-to-wordpress' ),
			'webhook_waiting'   => __( 'Waiting for Notion to send the token…', 'notion-to-wordpress' ),
			'webhook_token'     => __( 'The token is here. Paste it into the verification window in Notion.', 'notion-to-wordpress' ),
			/* translators: %1$s: relative time, such as "3 minutes ago". */
			'webhook_connected' => __( 'Connected. Last notification: %1$s', 'notion-to-wordpress' ),
			/* translators: 1: relative time, such as "3 minutes ago". 2: reason. */
			'webhook_refused'   => __( '%1$s, a request was refused: %2$s', 'notion-to-wordpress' ),
			/* translators: %1$s: technical reason, such as "HTTP 403". */
			'webhook_obstacle'  => __( 'Even the site itself cannot reach this address (%1$s). Check whether a security plugin, firewall or CDN blocks /wp-json/.', 'notion-to-wordpress' ),
			'log_empty'         => __( '(empty)', 'notion-to-wordpress' ),
			'close'             => __( 'Close', 'notion-to-wordpress' ),
			// Dialogs.
			'full_title'        => __( 'Import everything again?', 'notion-to-wordpress' ),
			'full_text'         => __( 'Every page is read and updated again. This takes a while when there are many.', 'notion-to-wordpress' ),
			'full_yes'          => __( 'Full sync', 'notion-to-wordpress' ),
			'clear_title'       => __( 'Clear all logs?', 'notion-to-wordpress' ),
			'clear_text'        => __( 'This cannot be undone.', 'notion-to-wordpress' ),
			'clear_yes'         => __( 'Clear', 'notion-to-wordpress' ),
			'reset_title'       => __( 'Receive a new token?', 'notion-to-wordpress' ),
			'reset_text'        => __( 'The current token stops working. Until a new one arrives, change notifications are not accepted.', 'notion-to-wordpress' ),
			'reset_yes'         => __( 'Receive a new one', 'notion-to-wordpress' ),
			// Status.
			'never'             => __( 'Never', 'notion-to-wordpress' ),
			'off'               => __( 'Off', 'notion-to-wordpress' ),
			'just_now'          => __( 'Just now', 'notion-to-wordpress' ),
			'soon'              => __( 'Any moment', 'notion-to-wordpress' ),
			'status_ready'      => __( 'Ready to sync', 'notion-to-wordpress' ),
			'status_ready_text' => __( 'Start a sync to publish your Notion content here.', 'notion-to-wordpress' ),
			'status_running'    => __( 'Syncing', 'notion-to-wordpress' ),
			'status_completed'  => __( 'Everything is up to date', 'notion-to-wordpress' ),
			/* translators: %1$s: number of pages. */
			'status_errors'     => __( 'Pages that could not be synced: %1$s', 'notion-to-wordpress' ),
			'status_aborted'    => __( 'Sync could not finish', 'notion-to-wordpress' ),
			'status_cancelled'  => __( 'Sync stopped', 'notion-to-wordpress' ),
			'status_retry'      => __( 'The next sync tries them again.', 'notion-to-wordpress' ),
			'listing'           => __( 'Reading the list of pages…', 'notion-to-wordpress' ),
			/* translators: 1: number of finished pages, 2: number of pages. */
			'progress'          => __( 'Page %1$s of %2$s', 'notion-to-wordpress' ),
			/* translators: 1: number of the current database, 2: number of databases. */
			'database'          => __( 'Database %1$s of %2$s', 'notion-to-wordpress' ),
			'background'        => __( 'You can leave this page. The sync continues in the background.', 'notion-to-wordpress' ),
			'waiting'           => __( 'Connection lost, trying again…', 'notion-to-wordpress' ),
			'cancelling'        => __( 'Stopping…', 'notion-to-wordpress' ),
			// Results.
			'no_changes'        => __( 'No changes', 'notion-to-wordpress' ),
			/* translators: %1$s: number of pages. */
			'imported'          => __( '%1$s new', 'notion-to-wordpress' ),
			/* translators: %1$s: number of pages. */
			'updated'           => __( '%1$s updated', 'notion-to-wordpress' ),
			/* translators: %1$s: number of pages. */
			'deleted'           => __( '%1$s removed', 'notion-to-wordpress' ),
			/* translators: %1$s: number of pages. */
			'failed'            => __( '%1$s failed', 'notion-to-wordpress' ),
			'aborted'           => __( 'Not completed', 'notion-to-wordpress' ),
			'cancelled'         => __( 'Stopped', 'notion-to-wordpress' ),
			'trigger_manual'    => __( 'Manual sync', 'notion-to-wordpress' ),
			'trigger_cron'      => __( 'Scheduled sync', 'notion-to-wordpress' ),
			'trigger_webhook'   => __( 'Change notification', 'notion-to-wordpress' ),
			'trigger_post'      => __( 'Single update', 'notion-to-wordpress' ),
			'trigger_cli'       => __( 'Command line', 'notion-to-wordpress' ),
			// Databases and properties.
			'checking'          => __( 'Connecting…', 'notion-to-wordpress' ),
			/* translators: %1$s: number of properties. */
			'connected'         => __( 'Connected, %1$s properties', 'notion-to-wordpress' ),
			'new_database'      => __( 'New database', 'notion-to-wordpress' ),
			'reading'           => __( 'Reading properties…', 'notion-to-wordpress' ),
			'no_properties'     => __( 'The properties of the database could not be read. Check the Connection page.', 'notion-to-wordpress' ),
			'no_match'          => __( 'Not in the database', 'notion-to-wordpress' ),
			'not_synced'        => __( 'Not synced', 'notion-to-wordpress' ),
		);
	}
}
