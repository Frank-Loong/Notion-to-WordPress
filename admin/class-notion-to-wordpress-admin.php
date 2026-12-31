<?php
declare(strict_types=1);

use NTWP\Core\Logger;
use NTWP\Core\Security;
use NTWP\Core\Validation_Rules;
use NTWP\Framework\i18n;
use NTWP\Framework\Installer;
use NTWP\Services\API;
use NTWP\Services\Database_Config;
use NTWP\Services\Sync_Manager;
use NTWP\Utils\Config_Simplifier;
use NTWP\Utils\Database_Index_Manager;
use NTWP\Utils\Helper;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The settings page and the requests it makes. */
class Notion_To_WordPress_Admin {

	private const PAGE           = 'notion-to-wordpress';
	private const HOOK_SUFFIX    = 'toplevel_page_notion-to-wordpress';
	private const NONCE          = 'notion_to_wordpress_nonce';
	private const SETTINGS_NONCE = 'notion_to_wordpress_options_update';
	private const FIELD_TYPES    = array( 'text', 'number', 'date', 'checkbox', 'select', 'multi_select', 'url', 'email', 'phone', 'rich_text' );

	/** Requests of the settings page: action suffix => method. */
	private const ACTIONS = array(
		'save_settings'              => 'ajax_save_settings',
		'test_connection'            => 'ajax_test_connection',
		'manual_sync'                => 'ajax_start_sync',
		'sync_step'                  => 'ajax_sync_step',
		'cancel_sync'                => 'ajax_cancel_sync',
		'get_stats'                  => 'ajax_get_stats',
		'refresh_verification_token' => 'ajax_get_verification_token',
		'reset_verification_token'   => 'ajax_reset_verification_token',
		'view_log'                   => 'ajax_view_log',
		'clear_logs'                 => 'ajax_clear_logs',
		'create_index'               => 'ajax_create_index',
		'remove_index'               => 'ajax_remove_index',
	);

	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_menu_page' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'admin_post_notion_to_wordpress_options', array( $this, 'handle_settings_form' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( Helper::plugin_path( 'notion-to-wordpress.php' ) ), array( $this, 'add_settings_link' ) );
		foreach ( self::ACTIONS as $action => $method ) {
			add_action( 'wp_ajax_notion_to_wordpress_' . $action, fn() => $this->handle_ajax( $method, 'save_settings' === $action ) );
		}
	}

	public function add_menu_page(): void {
		// WordPress recolours an SVG with a fill to match the admin colour scheme.
		$icon = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"><path fill="#a7aaad" d="M4 2h12a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2Zm2 3.5v9h2V8.9l4.1 5.6H14v-9h-2v5.6L7.9 5.5H6Z"/></svg>';
		add_menu_page(
			__( 'Notion to WordPress', 'notion-to-wordpress' ),
			__( 'Notion to WordPress', 'notion-to-wordpress' ),
			'manage_options',
			self::PAGE,
			array( $this, 'render_page' ),
			'data:image/svg+xml;base64,' . base64_encode( $icon ),
			99
		);
	}

	/**
	 * @param array<int|string, string> $links
	 * @return array<int|string, string>
	 */
	public function add_settings_link( $links ): array {
		return array_merge(
			array( 'settings' => '<a href="' . esc_url( admin_url( 'admin.php?page=' . self::PAGE ) ) . '">' . esc_html__( '设置', 'notion-to-wordpress' ) . '</a>' ),
			(array) $links
		);
	}

	/** @param mixed $hook_suffix */
	public function enqueue_assets( $hook_suffix ): void {
		if ( self::HOOK_SUFFIX !== $hook_suffix ) {
			return;
		}
		$version = NOTION_TO_WORDPRESS_VERSION;
		wp_enqueue_style( 'ntwp-admin', Helper::plugin_url( 'assets/dist/css/admin.css' ), array( 'dashicons' ), Helper::asset_version( 'assets/dist/css/admin.css', $version ) );
		wp_enqueue_script( 'ntwp-admin', Helper::plugin_url( 'assets/dist/js/admin.js' ), array(), Helper::asset_version( 'assets/dist/js/admin.js', $version ), true );
		wp_localize_script(
			'ntwp-admin',
			'notionToWp',
			array(
				'ajax_url'  => admin_url( 'admin-ajax.php' ),
				'nonce'     => wp_create_nonce( self::NONCE ),
				'state'     => $this->state(),
				'templates' => array_combine( array( 'english', 'chinese', 'mixed' ), array_map( array( Config_Simplifier::class, 'get_field_mapping_template' ), array( 'english', 'chinese', 'mixed' ) ) ),
				'i18n'      => array(
					'request_failed'    => __( '请求失败，请检查网络后重试。', 'notion-to-wordpress' ),
					'session_expired'   => __( '登录状态已过期，请刷新页面。', 'notion-to-wordpress' ),
					'saving'            => __( '保存中…', 'notion-to-wordpress' ),
					'unsaved'           => __( '有未保存的更改', 'notion-to-wordpress' ),
					'testing'           => __( '测试中…', 'notion-to-wordpress' ),
					'copied'            => __( '已复制到剪贴板', 'notion-to-wordpress' ),
					'copy_failed'       => __( '复制失败，请手动复制。', 'notion-to-wordpress' ),
					'confirm_full_sync' => __( '完全同步会重新导入所有页面，页面较多时需要较长时间。继续吗？', 'notion-to-wordpress' ),
					'confirm_clear'     => __( '确定要清除所有日志文件吗？此操作不可恢复。', 'notion-to-wordpress' ),
					'save_first'        => __( '请先保存设置，再开始同步。', 'notion-to-wordpress' ),
					'listing'           => __( '正在读取 Notion 页面列表…', 'notion-to-wordpress' ),
					/* translators: 1: number of finished pages, 2: number of pages. */
					'progress'          => __( '正在处理第 %1$s / %2$s 个页面', 'notion-to-wordpress' ),
					/* translators: 1: number of the current database, 2: number of databases. */
					'database'          => __( '数据库 %1$s / %2$s', 'notion-to-wordpress' ),
					'waiting'           => __( '连接中断，正在重试…', 'notion-to-wordpress' ),
					'cancelling'        => __( '正在停止…', 'notion-to-wordpress' ),
					'result_completed'  => __( '同步完成', 'notion-to-wordpress' ),
					'result_errors'     => __( '同步完成，但有页面失败', 'notion-to-wordpress' ),
					'result_aborted'    => __( '同步未能完成', 'notion-to-wordpress' ),
					'result_cancelled'  => __( '同步已停止', 'notion-to-wordpress' ),
					'no_changes'        => __( '内容已是最新，没有需要更新的页面。', 'notion-to-wordpress' ),
					/* translators: 1: new posts, 2: updated posts, 3: removed posts, 4: failed pages. */
					'result'            => __( '新增 %1$s，更新 %2$s，移除 %3$s，失败 %4$s', 'notion-to-wordpress' ),
					'confirm_reset'     => __( '删除当前令牌并等待新的令牌？完成新的验证之前，不会接收变更通知。', 'notion-to-wordpress' ),
					'token_waiting'     => __( '尚未收到令牌，请先在 Notion 中发送验证请求。', 'notion-to-wordpress' ),
					'log_empty'         => __( '（空）', 'notion-to-wordpress' ),
					'close'             => __( '关闭', 'notion-to-wordpress' ),
				),
			)
		);
	}

	public function render_page(): void {
		$options = array_merge( Installer::default_options(), (array) get_option( 'notion_to_wordpress_options', array() ) );
		if ( empty( $options['webhook_token'] ) ) {
			$options['webhook_token'] = wp_generate_password( 32, false );
			Database_Config::update_options( array( 'webhook_token' => $options['webhook_token'] ) );
		}
		$state = $this->state();
		require Helper::plugin_path( 'admin/partials/notion-to-wordpress-admin-display.php' );
	}

	// ==================== Requests ====================

	private function handle_ajax( string $method, bool $is_settings_form ): void {
		$field = $is_settings_form ? 'notion_to_wordpress_options_nonce' : 'nonce';
		if ( ! check_ajax_referer( $is_settings_form ? self::SETTINGS_NONCE : self::NONCE, $field, false ) ) {
			wp_send_json_error( array( 'message' => __( '安全验证失败，请刷新页面后重试。', 'notion-to-wordpress' ) ), 403 );
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( '权限不足', 'notion-to-wordpress' ) ), 403 );
		}
		try {
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified above; every method sanitizes what it reads.
			$result = $this->$method( wp_unslash( $_POST ) );
		} catch ( Throwable $error ) {
			Logger::error_log( $error->getMessage(), 'Admin' );
			$result = new WP_Error( 'failed', $error->getMessage() );
		}
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message(), 'field' => (string) $result->get_error_data() ), 400 );
		}
		wp_send_json_success( $result );
	}

	/**
	 * @param array<string, mixed> $request
	 * @return array<string, mixed>|WP_Error
	 */
	private function ajax_save_settings( array $request ) {
		$saved = $this->save_settings( $request );
		return is_wp_error( $saved ) ? $saved : array(
			'message' => __( '设置已保存。', 'notion-to-wordpress' ) . ( $saved ? ' ' . implode( ' ', $saved ) : '' ),
			'state'   => $this->state(),
		);
	}

	/** The same form without JavaScript. */
	public function handle_settings_form(): void {
		check_admin_referer( self::SETTINGS_NONCE, 'notion_to_wordpress_options_nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( '权限不足', 'notion-to-wordpress' ), '', array( 'response' => 403 ) );
		}
		$saved = $this->save_settings( wp_unslash( $_POST ) );
		if ( is_wp_error( $saved ) ) {
			add_settings_error( 'notion_wp_messages', 'invalid_settings', $saved->get_error_message() );
		} else {
			add_settings_error( 'notion_wp_messages', 'saved', __( '设置已保存。', 'notion-to-wordpress' ), 'success' );
		}
		set_transient( 'settings_errors', get_settings_errors( 'notion_wp_messages' ), 30 );
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::PAGE . '&settings-updated=true' ) );
		exit;
	}

	/**
	 * @param array<string, mixed> $request
	 * @return array<string, string>|WP_Error
	 */
	private function ajax_test_connection( array $request ) {
		$options = (array) get_option( 'notion_to_wordpress_options', array() );
		$api_key = self::text( $request, 'api_key' );
		$api_key = '' !== $api_key ? $api_key : (string) ( $options['notion_api_key'] ?? '' );
		$value   = self::text( $request, 'database_id' );
		if ( '' === $api_key || '' === $value ) {
			return new WP_Error( 'missing', __( '请输入 API 密钥和数据库 ID', 'notion-to-wordpress' ), '' === $api_key ? 'notion_to_wordpress_api_key' : 'notion_to_wordpress_database_id' );
		}
		$database_id = Database_Config::parse_id( $value );
		if ( '' === $database_id ) {
			return self::invalid_database();
		}
		$result = ( new API( $api_key ) )->test_connection( $database_id );
		return is_wp_error( $result ) ? $result : array( 'message' => __( '连接成功，数据库可以访问。', 'notion-to-wordpress' ) );
	}

	/**
	 * @param array<string, mixed> $request
	 * @return array<string, mixed>|WP_Error
	 */
	private function ajax_start_sync( array $request ) {
		$incremental = wp_validate_boolean( self::text( $request, 'incremental', '1' ) );
		$started     = Sync_Manager::start( 'manual', $incremental, true );
		if ( is_wp_error( $started ) ) {
			return $started;
		}
		// The page drives the sync; WP-Cron takes over when it is closed.
		Sync_Manager::schedule_continuation( MINUTE_IN_SECONDS );
		return $this->state();
	}

	/** @return array<string, mixed> */
	private function ajax_sync_step(): array {
		$worked = Sync_Manager::step( Sync_Manager::INTERACTIVE_SECONDS );
		if ( 'running' === Sync_Manager::status()['status'] ) {
			Sync_Manager::schedule_continuation( MINUTE_IN_SECONDS );
		}
		return array_merge( $this->state(), array( 'busy' => ! $worked ) );
	}

	/** @return array<string, mixed> */
	private function ajax_cancel_sync(): array {
		Sync_Manager::cancel();
		return $this->state();
	}

	/** @return array<string, mixed> */
	private function ajax_get_stats(): array {
		return $this->state();
	}

	/** @return array<string, string> */
	private function ajax_get_verification_token(): array {
		$options = (array) get_option( 'notion_to_wordpress_options', array() );
		return array( 'verification_token' => (string) ( $options['webhook_verify_token'] ?? '' ) );
	}

	/** @return array<string, string> */
	private function ajax_reset_verification_token(): array {
		Database_Config::update_options( array( 'webhook_verify_token' => '' ) );
		return array( 'verification_token' => '' );
	}

	/**
	 * @param array<string, mixed> $request
	 * @return array<string, string>|WP_Error
	 */
	private function ajax_view_log( array $request ) {
		$file = self::text( $request, 'file' );
		if ( ! in_array( $file, Logger::get_log_files(), true ) ) {
			return new WP_Error( 'missing', __( '日志文件不存在。', 'notion-to-wordpress' ) );
		}
		return array( 'content' => Logger::get_log_content( $file ) );
	}

	/** @return array<string, string>|WP_Error */
	private function ajax_clear_logs() {
		return Logger::clear_logs()
			? array( 'message' => __( '所有日志文件已清除', 'notion-to-wordpress' ) )
			: new WP_Error( 'failed', __( '清除日志时出现错误', 'notion-to-wordpress' ) );
	}

	/** @return array<string, string>|WP_Error */
	private function ajax_create_index() {
		return Database_Index_Manager::create_recommended_indexes()
			? array( 'message' => __( '索引已创建。', 'notion-to-wordpress' ) )
			: new WP_Error( 'failed', __( '创建索引失败，数据库用户可能缺少 INDEX 权限。', 'notion-to-wordpress' ) );
	}

	/** @return array<string, string>|WP_Error */
	private function ajax_remove_index() {
		return Database_Index_Manager::drop_recommended_indexes()
			? array( 'message' => __( '索引已删除。', 'notion-to-wordpress' ) )
			: new WP_Error( 'failed', __( '删除索引失败，数据库用户可能缺少 INDEX 权限。', 'notion-to-wordpress' ) );
	}

	// ==================== Settings ====================

	/**
	 * @param array<string, mixed> $request
	 * @return array<int, string>|WP_Error Warnings.
	 */
	private function save_settings( array $request ) {
		$options = (array) get_option( 'notion_to_wordpress_options', array() );
		$changes = $this->parse_settings( $request, $options );
		if ( is_wp_error( $changes ) ) {
			return $changes;
		}
		$validation = Security::validate_plugin_options( $changes );
		if ( ! $validation['is_valid'] ) {
			return new WP_Error( 'invalid', __( '配置验证失败：', 'notion-to-wordpress' ) . implode( ' ', $validation['errors'] ) );
		}
		Database_Config::update_options( $changes );
		Logger::init();
		Installer::ensure_schedules();
		return $validation['warnings'];
	}

	/**
	 * @param array<string, mixed> $request
	 * @param array<string, mixed> $options Current settings.
	 * @return array<string, mixed>|WP_Error Settings to change.
	 */
	private function parse_settings( array $request, array $options ) {
		$changes = array();

		$api_key = self::text( $request, 'notion_to_wordpress_api_key' );
		if ( ! empty( $request['clear_api_key'] ) ) {
			$changes['notion_api_key'] = '';
		} elseif ( '' !== $api_key ) {
			// The field shows no key, so an empty one means "unchanged".
			$changes['notion_api_key'] = $api_key;
		}

		$database = self::text( $request, 'notion_to_wordpress_database_id' );
		$parsed   = Database_Config::parse_id( $database );
		if ( '' !== $database && '' === $parsed ) {
			return self::invalid_database();
		}
		$changes['notion_database_id'] = $parsed;

		$lists = array(
			'additional_databases'       => array( 'notion_databases', array( Database_Config::class, 'parse_database_list' ) ),
			'embedded_database_views'    => array( 'embedded_database_views', array( Database_Config::class, 'parse_embedded_views' ) ),
			'embedded_database_view_ids' => array( 'embedded_database_view_ids', array( Database_Config::class, 'parse_embedded_view_ids' ) ),
		);
		foreach ( $lists as $field => list( $option, $parse ) ) {
			try {
				$changes[ $option ] = $parse( sanitize_textarea_field( (string) ( $request[ $field ] ?? '' ) ) );
			} catch ( InvalidArgumentException $error ) {
				return new WP_Error( 'invalid', html_entity_decode( $error->getMessage(), ENT_QUOTES ), $field );
			}
		}
		$changes['notion_databases'] = self::keep_database_mappings( $changes['notion_databases'], $options['notion_databases'] ?? array() );

		$checkboxes = array( 'cron_incremental_sync', 'cron_check_deletions', 'webhook_enabled', 'webhook_incremental_sync', 'webhook_check_deletions', 'webhook_signature_verification', 'enable_cdn', 'delete_on_uninstall' );
		foreach ( $checkboxes as $field ) {
			$changes[ $field ] = empty( $request[ $field ] ) ? 0 : 1;
		}
		$choices = array(
			'sync_schedule'          => Validation_Rules::SYNC_SCHEDULES,
			'deletion_action'        => array( 'trash', 'draft' ),
			'output_format'          => array( 'classic', 'gutenberg' ),
			'embedded_database_view' => array( 'auto', 'table', 'gallery', 'list', 'board' ),
			'field_template'         => array( 'mixed', 'english', 'chinese', 'custom' ),
			'plugin_language'        => array( 'auto', 'zh_CN', 'en_US' ),
			'cdn_provider'           => array( 'jsdelivr', 'unpkg', 'cdnjs', 'custom' ),
		);
		foreach ( $choices as $field => $allowed ) {
			if ( in_array( $request[ $field ] ?? null, $allowed, true ) ) {
				$changes[ $field ] = $request[ $field ];
			}
		}
		$retention = (int) ( $request['log_retention_days'] ?? 30 );

		$changes['log_retention_days']    = in_array( $retention, array( 0, 7, 14, 30, 60 ), true ) ? $retention : 30;
		$changes['debug_level']           = (int) ( $request['debug_level'] ?? Logger::DEBUG_LEVEL_ERROR );
		$changes['concurrent_requests']   = max( 1, min( 10, (int) ( $request['concurrent_requests'] ?? 5 ) ) );
		$changes['iframe_whitelist']      = sanitize_textarea_field( (string) ( $request['iframe_whitelist'] ?? '' ) );
		$changes['webhook_ip_whitelist']  = self::text( $request, 'webhook_ip_whitelist' );
		$changes['webhook_token']         = ! empty( $options['webhook_token'] ) ? $options['webhook_token'] : wp_generate_password( 32, false );
		$changes['custom_cdn_url']        = esc_url_raw( self::text( $request, 'custom_cdn_url' ), array( 'https' ) );
		$changes['custom_field_mappings'] = self::parse_custom_fields( $request['custom_field_mappings'] ?? array() );
		if ( is_array( $request['field_mapping'] ?? null ) ) {
			$changes['field_mapping'] = array_map( 'sanitize_text_field', array_map( 'strval', array_intersect_key( $request['field_mapping'], Config_Simplifier::get_field_mapping_template( 'mixed' ) ) ) );
		}
		if ( 'custom' === ( $changes['cdn_provider'] ?? '' ) && $changes['enable_cdn'] && '' === $changes['custom_cdn_url'] ) {
			return new WP_Error( 'invalid', __( '请填写以 https:// 开头的自定义 CDN 地址。', 'notion-to-wordpress' ), 'custom_cdn_url' );
		}
		return Config_Simplifier::apply_simplified_config( $changes );
	}

	/**
	 * A database may have its own field mapping, which the form does not show.
	 *
	 * @param array<int, array{id: string, name: string}> $databases
	 * @param mixed                                       $previous
	 * @return array<int, array<string, mixed>>
	 */
	private static function keep_database_mappings( array $databases, $previous ): array {
		$mappings = array();
		foreach ( is_array( $previous ) ? $previous : array() as $database ) {
			if ( is_array( $database ) && ! empty( $database['field_mapping'] ) ) {
				$mappings[ Database_Config::normalize_hex_id( (string) ( $database['id'] ?? '' ) ) ] = $database['field_mapping'];
			}
		}
		foreach ( $databases as $index => $database ) {
			if ( isset( $mappings[ $database['id'] ] ) ) {
				$databases[ $index ]['field_mapping'] = $mappings[ $database['id'] ];
			}
		}
		return $databases;
	}

	/**
	 * @param mixed $rows
	 * @return array<int, array{notion_property: string, wp_field: string, field_type: string}>
	 */
	private static function parse_custom_fields( $rows ): array {
		$mappings = array();
		foreach ( is_array( $rows ) ? $rows : array() as $row ) {
			$row      = is_array( $row ) ? $row : array();
			$property = self::text( $row, 'notion_property' );
			$field    = self::text( $row, 'wp_field' );
			$type     = self::text( $row, 'field_type' );
			if ( '' !== $property && '' !== $field ) {
				$mappings[] = array(
					'notion_property' => $property,
					'wp_field'        => $field,
					'field_type'      => in_array( $type, self::FIELD_TYPES, true ) ? $type : 'text',
				);
			}
		}
		return $mappings;
	}

	private static function invalid_database(): WP_Error {
		return new WP_Error( 'invalid', __( '无法识别数据库 ID。请粘贴 Notion 数据库链接，或 32 位的数据库 ID。', 'notion-to-wordpress' ), 'notion_to_wordpress_database_id' );
	}

	/** @param array<string, mixed> $request */
	private static function text( array $request, string $key, string $fallback = '' ): string {
		return isset( $request[ $key ] ) && is_scalar( $request[ $key ] ) ? sanitize_text_field( (string) $request[ $key ] ) : $fallback;
	}

	// ==================== State ====================

	/** @return array<string, mixed> What the overview shows. */
	private function state(): array {
		$options   = (array) get_option( 'notion_to_wordpress_options', array() );
		$last_sync = (string) get_option( 'notion_to_wordpress_last_sync', '' );
		$next_run  = (int) wp_next_scheduled( Sync_Manager::CRON_HOOK );
		$job       = Sync_Manager::status();
		return array_merge(
			$this->count_posts(),
			array(
				'configured'    => ! empty( $options['notion_api_key'] ) && (bool) Database_Config::get_configured_databases( $options ),
				'last_sync'     => '' !== $last_sync ? Helper::format_datetime_by_plugin_language( (int) get_gmt_from_date( $last_sync, 'U' ) ) : __( '从未', 'notion-to-wordpress' ),
				'next_run'      => $next_run > 0 ? Helper::format_datetime_by_plugin_language( max( time(), $next_run ) ) : __( '未启用', 'notion-to-wordpress' ),
				// WP-Cron only runs when someone visits the site, or not at all if it is disabled without a replacement.
				'schedule_late' => $next_run > 0 && $next_run < time() - 30 * MINUTE_IN_SECONDS,
				'job'           => $job,
				'job_finished'  => $job['finished'] > 0 ? Helper::format_datetime_by_plugin_language( $job['finished'] ) : '',
			)
		);
	}

	/** @return array{imported: int, published: int} */
	private function count_posts(): array {
		global $wpdb;
		$rows = $wpdb->get_results(
			"SELECT p.post_status AS status, COUNT(DISTINCT p.ID) AS total
			FROM {$wpdb->postmeta} m
			INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id
			WHERE m.meta_key = '_notion_page_id' AND p.post_status NOT IN ('trash', 'auto-draft', 'inherit')
			GROUP BY p.post_status"
		);
		$counts = array_map( 'intval', array_column( (array) $rows, 'total', 'status' ) );
		return array( 'imported' => array_sum( $counts ), 'published' => $counts['publish'] ?? 0 );
	}

	// ==================== Used by the settings template ====================

	/** @param array<int|string, string> $choices */
	public function select( string $name, array $choices, string $value, string $id = '' ): void {
		echo '<select id="' . esc_attr( '' !== $id ? $id : $name ) . '" name="' . esc_attr( $name ) . '">';
		foreach ( $choices as $key => $label ) {
			echo '<option value="' . esc_attr( (string) $key ) . '"' . selected( $value, (string) $key, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select>';
	}

	public function checkbox( string $name, bool $checked, string $label, string $help = '' ): void {
		echo '<div class="ntwp-check"><input type="checkbox" id="' . esc_attr( $name ) . '" name="' . esc_attr( $name ) . '" value="1"' . checked( $checked, true, false ) . ( '' !== $help ? ' aria-describedby="' . esc_attr( $name ) . '-help"' : '' ) . '><div><label for="' . esc_attr( $name ) . '">' . esc_html( $label ) . '</label>';
		if ( '' !== $help ) {
			echo '<p class="ntwp-help" id="' . esc_attr( $name ) . '-help">' . esc_html( $help ) . '</p>';
		}
		echo '</div></div>';
	}

	/** @param array<string, string> $mapping */
	public function custom_field_row( string $index, array $mapping ): void {
		$labels = array(
			'text'         => __( '文本', 'notion-to-wordpress' ),
			'number'       => __( '数字', 'notion-to-wordpress' ),
			'date'         => __( '日期', 'notion-to-wordpress' ),
			'checkbox'     => __( '复选框', 'notion-to-wordpress' ),
			'select'       => __( '选择', 'notion-to-wordpress' ),
			'multi_select' => __( '多选', 'notion-to-wordpress' ),
			'url'          => __( 'URL', 'notion-to-wordpress' ),
			'email'        => __( '电子邮件', 'notion-to-wordpress' ),
			'phone'        => __( '电话', 'notion-to-wordpress' ),
			'rich_text'    => __( '富文本', 'notion-to-wordpress' ),
		);
		$name   = 'custom_field_mappings[' . $index . ']';
		?>
		<div class="ntwp-custom-field">
			<label><span><?php esc_html_e( 'Notion 属性', 'notion-to-wordpress' ); ?></span><input type="text" name="<?php echo esc_attr( $name ); ?>[notion_property]" value="<?php echo esc_attr( $mapping['notion_property'] ?? '' ); ?>" placeholder="<?php esc_attr_e( '例如：Author,作者', 'notion-to-wordpress' ); ?>"></label>
			<label><span><?php esc_html_e( 'WordPress 字段', 'notion-to-wordpress' ); ?></span><input type="text" name="<?php echo esc_attr( $name ); ?>[wp_field]" value="<?php echo esc_attr( $mapping['wp_field'] ?? '' ); ?>" placeholder="<?php esc_attr_e( '例如：author', 'notion-to-wordpress' ); ?>"></label>
			<label><span><?php esc_html_e( '类型', 'notion-to-wordpress' ); ?></span><?php $this->select( $name . '[field_type]', $labels, $mapping['field_type'] ?? 'text', 'custom_field_type_' . $index ); ?></label>
			<button type="button" class="button ntwp-icon-button ntwp-remove-field" aria-label="<?php esc_attr_e( '删除此字段', 'notion-to-wordpress' ); ?>"><span class="dashicons dashicons-trash" aria-hidden="true"></span></button>
		</div>
		<?php
	}

	/** Address Notion sends its events to. */
	public function webhook_url( string $token ): string {
		return rest_url( 'notion-to-wordpress/v1/webhook/' . rawurlencode( $token ) );
	}

	/** @return array<string, string> */
	public function schedules(): array {
		return array(
			'ntwp_ten_minutes' => __( '每 10 分钟（推荐）', 'notion-to-wordpress' ),
			'hourly'           => __( '每小时', 'notion-to-wordpress' ),
			'twicedaily'       => __( '每天两次', 'notion-to-wordpress' ),
			'daily'            => __( '每天一次', 'notion-to-wordpress' ),
			'weekly'           => __( '每周一次', 'notion-to-wordpress' ),
			'biweekly'         => __( '每两周一次', 'notion-to-wordpress' ),
			'monthly'          => __( '每月一次', 'notion-to-wordpress' ),
			'manual'           => __( '仅手动同步', 'notion-to-wordpress' ),
		);
	}
}
