<?php
declare(strict_types=1);

use NTWP\Core\Logger;
use NTWP\Core\Performance_Monitor;
use NTWP\Core\Progress_Tracker;
use NTWP\Core\Security;
use NTWP\Handlers\Import_Coordinator;
use NTWP\Services\API;
use NTWP\Services\Database_Config;
use NTWP\Utils\Config_Simplifier;
use NTWP\Utils\Database_Helper;
use NTWP\Utils\Database_Index_Manager;
use NTWP\Utils\Helper;

/**
 * 后台管理类。
 *
 * @since      1.0.9
 * @version    2.0.0-beta.2
 * @package    Notion_To_WordPress
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Notion_To_WordPress_Admin {

	private string $plugin_name;
	private string $version;

	public function __construct( string $plugin_name, string $version, API $notion_api, Import_Coordinator $notion_pages ) {
		$this->plugin_name = $plugin_name;
		$this->version     = $version;
		unset( $notion_api, $notion_pages );
	}

	public function enqueue_styles( $hook_suffix ) {
		if ( $hook_suffix !== 'toplevel_page_notion-to-wordpress' ) {
			return;
		}

		wp_enqueue_style(
			$this->plugin_name . '-admin',
			Helper::plugin_url( 'assets/dist/css/admin.css' ),
			array(),
			Helper::asset_version( 'assets/dist/css/admin.css', $this->version ),
			'all'
		);
	}

	public function enqueue_scripts( $hook_suffix ) {
		if ( $hook_suffix !== 'toplevel_page_notion-to-wordpress' ) {
			return;
		}

		$script_nonce = wp_create_nonce( 'notion_wp_script_nonce' );

		wp_enqueue_script(
			$this->plugin_name . '-runtime',
			Helper::plugin_url( 'assets/dist/js/runtime.js' ),
			array(),
			Helper::asset_version( 'assets/dist/js/runtime.js', $this->version ),
			true
		);
		wp_enqueue_script(
			$this->plugin_name . '-vendors',
			Helper::plugin_url( 'assets/dist/js/vendors.js' ),
			array( $this->plugin_name . '-runtime' ),
			Helper::asset_version( 'assets/dist/js/vendors.js', $this->version ),
			true
		);
		wp_enqueue_script(
			$this->plugin_name . '-admin',
			Helper::plugin_url( 'assets/dist/js/admin.js' ),
			array( 'jquery', $this->plugin_name . '-vendors' ),
			Helper::asset_version( 'assets/dist/js/admin.js', $this->version ),
			true
		);

		wp_localize_script(
			$this->plugin_name . '-admin',
			'notionToWp',
			array(
				'ajax_url'     => admin_url( 'admin-ajax.php' ),
				'nonce'        => wp_create_nonce( 'notion_to_wordpress_nonce' ),
				'version'      => $this->version,
				'script_nonce' => $script_nonce,
				'i18n'         => array(
					'importing'                  => __( '导入中...', 'notion-to-wordpress' ),
					'import'                     => __( '手动导入', 'notion-to-wordpress' ),
					'import_error'               => __( '导入过程中发生错误', 'notion-to-wordpress' ),
					'testing'                    => __( '测试中...', 'notion-to-wordpress' ),
					'test_connection'            => __( '测试连接', 'notion-to-wordpress' ),
					'test_error'                 => __( '测试连接时发生错误', 'notion-to-wordpress' ),
					'fill_fields'                => __( '请输入API密钥和数据库ID', 'notion-to-wordpress' ),
					'copied'                     => __( '已复制到剪贴板', 'notion-to-wordpress' ),
					'refreshing_token'           => __( '刷新中...', 'notion-to-wordpress' ),
					'refresh_token'              => __( '刷新验证令牌', 'notion-to-wordpress' ),
					'confirm_sync'               => __( '确定要开始同步Notion内容吗？', 'notion-to-wordpress' ),
					'confirm_clear_logs'         => __( '确定要清除所有日志文件吗？此操作不可恢复。', 'notion-to-wordpress' ),
					'required_fields'            => __( '请填写所有必填字段', 'notion-to-wordpress' ),
					'hide_key'                   => __( '隐藏密钥', 'notion-to-wordpress' ),
					'show_key'                   => __( '显示密钥', 'notion-to-wordpress' ),
					'never'                      => __( '从未', 'notion-to-wordpress' ),
					'not_scheduled'              => __( '未计划', 'notion-to-wordpress' ),
					'unknown_error'              => __( '未知错误', 'notion-to-wordpress' ),
					'invalid_page_id'            => __( '页面ID无效，无法刷新。', 'notion-to-wordpress' ),
					'security_missing'           => __( '安全验证参数缺失，无法继续操作。请刷新页面后重试。', 'notion-to-wordpress' ),
					'page_refreshed'             => __( '页面已刷新完成！', 'notion-to-wordpress' ),
					'refresh_failed'             => __( '刷新失败: ', 'notion-to-wordpress' ),
					'network_error'              => __( '网络错误，无法刷新页面。', 'notion-to-wordpress' ),
					'timeout_error'              => __( '操作超时，请检查该Notion页面内容是否过大。', 'notion-to-wordpress' ),
					'select_log_file'            => __( '请先选择一个日志文件。', 'notion-to-wordpress' ),
					'loading_logs'               => __( '正在加载日志...', 'notion-to-wordpress' ),
					'load_logs_failed'           => __( '无法加载日志: ', 'notion-to-wordpress' ),
					'log_request_error'          => __( '请求日志时发生错误。', 'notion-to-wordpress' ),
					'copy_failed_no_target'      => __( '复制失败: 未指定目标元素', 'notion-to-wordpress' ),
					'copy_failed_not_found'      => __( '复制失败: 未找到目标元素', 'notion-to-wordpress' ),
					'copy_failed'                => __( '复制失败: ', 'notion-to-wordpress' ),
					'copy_to_clipboard'          => __( '复制到剪贴板', 'notion-to-wordpress' ),
					'copy_code'                  => __( '复制代码', 'notion-to-wordpress' ),
					'copied_success'             => __( '已复制!', 'notion-to-wordpress' ),
					'copy_manual'                => __( '复制失败，请手动复制。', 'notion-to-wordpress' ),
					'loading'                    => __( '加载中...', 'notion-to-wordpress' ),
					'loading_stats'              => __( '加载统计信息...', 'notion-to-wordpress' ),
					'stats_error'                => __( '无法加载统计信息', 'notion-to-wordpress' ),
					'clearing'                   => __( '清除中...', 'notion-to-wordpress' ),
					'clear_logs'                 => __( '清除所有日志', 'notion-to-wordpress' ),
					'settings_saved'             => __( '设置已保存！', 'notion-to-wordpress' ),
					'saving'                     => __( '保存中...', 'notion-to-wordpress' ),
					'smart_sync'                 => __( '智能同步', 'notion-to-wordpress' ),
					'full_sync'                  => __( '完全同步', 'notion-to-wordpress' ),
					'confirm_smart_sync'         => __( '确定要执行智能同步吗？（仅同步有变化的内容）', 'notion-to-wordpress' ),
					'confirm_full_sync'          => __( '确定要执行完全同步吗？（同步所有内容，耗时较长）', 'notion-to-wordpress' ),
					'syncing'                    => __( '中...', 'notion-to-wordpress' ),
					'sync_completed'             => __( '完成', 'notion-to-wordpress' ),
					'sync_failed'                => __( '失败，请稍后重试', 'notion-to-wordpress' ),
					'page_refreshing'            => __( '页面即将刷新以应用设置变更...', 'notion-to-wordpress' ),
					'copy_text_empty'            => __( '要复制的文本为空', 'notion-to-wordpress' ),
					'no_new_verification_token'  => __( '暂无新的验证令牌', 'notion-to-wordpress' ),
					'details'                    => __( '详细信息', 'notion-to-wordpress' ),
					'verification_token_updated' => __( '验证令牌已更新', 'notion-to-wordpress' ),
					'language_settings'          => __( '语言设置', 'notion-to-wordpress' ),
					'webhook_settings'           => __( 'Webhook设置', 'notion-to-wordpress' ),
					'and'                        => __( '和', 'notion-to-wordpress' ),
				),
			)
		);

		add_filter(
			'script_loader_tag',
			function ( $tag, $handle ) use ( $script_nonce ) {
				if ( $handle === $this->plugin_name . '-admin' ) {
					return str_replace( '<script ', '<script nonce="' . esc_attr( $script_nonce ) . '" ', $tag );
				}
				return $tag;
			},
			10,
			2
		);
	}

	public function add_plugin_admin_menu() {
		$icon_svg = 'data:image/svg+xml;base64,' . base64_encode( (string) file_get_contents( Helper::plugin_path( 'assets/icon.svg' ) ) );

		add_menu_page(
			__( 'Notion to WordPress', 'notion-to-wordpress' ),
			__( 'Notion to WordPress', 'notion-to-wordpress' ),
			'manage_options',
			$this->plugin_name,
			array( $this, 'display_plugin_setup_page' ),
			$icon_svg,
			99
		);
	}

	public function display_plugin_setup_page() {
		require_once Helper::plugin_path( 'admin/partials/notion-to-wordpress-admin-display.php' );
	}

	private function validate_settings_request(): void {
		$nonce = isset( $_POST['notion_to_wordpress_options_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['notion_to_wordpress_options_nonce'] ) ) : '';
		if ( '' === $nonce || ! wp_verify_nonce( $nonce, 'notion_to_wordpress_options_update' ) ) {
			wp_die( esc_html__( '安全验证失败', 'notion-to-wordpress' ) );
		}
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( '权限不足', 'notion-to-wordpress' ) );
		}
	}

	/**
	 * 统一的 AJAX 权限与 nonce 校验（支持 POST 与 GET）。
	 */
	private function validate_ajax_request( string $nonce_action, string $nonce_name = 'nonce', string $method = 'POST' ): array {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.NonceVerification.Recommended -- 本方法直接校验并消费传入的 nonce。
		$source = ( strtoupper( $method ) === 'GET' ) ? $_GET : $_POST;
		if ( ! isset( $source[ $nonce_name ] ) ) {
			return array(
				'is_valid'      => false,
				'error_message' => __( '缺少安全验证参数', 'notion-to-wordpress' ),
				'http_code'     => 400,
			);
		}

		$nonce = sanitize_text_field( wp_unslash( $source[ $nonce_name ] ) );
		if ( ! wp_verify_nonce( $nonce, $nonce_action ) ) {
			return array(
				'is_valid'      => false,
				'error_message' => __( '安全验证失败', 'notion-to-wordpress' ),
				'http_code'     => 403,
			);
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			return array(
				'is_valid'      => false,
				'error_message' => __( '权限不足', 'notion-to-wordpress' ),
				'http_code'     => 403,
			);
		}

		return array(
			'is_valid'      => true,
			'error_message' => '',
			'http_code'     => 200,
		);
	}

	private function parse_settings( array $options, array $request, string $nonce, string $nonce_action ): array {
		check_ajax_referer( $nonce_action, 'notion_to_wordpress_options_nonce' );
		if ( ! wp_verify_nonce( $nonce, $nonce_action ) ) {
			wp_die( esc_html__( '安全验证失败', 'notion-to-wordpress' ) );
		}

		$options['notion_api_key']        = isset( $request['notion_to_wordpress_api_key'] ) ? sanitize_text_field( $request['notion_to_wordpress_api_key'] ) : '';
		$options['notion_database_id']    = isset( $request['notion_to_wordpress_database_id'] ) ? sanitize_text_field( $request['notion_to_wordpress_database_id'] ) : '';
		$options['sync_schedule']         = isset( $request['sync_schedule'] ) ? sanitize_text_field( $request['sync_schedule'] ) : '';
		$options['cron_incremental_sync'] = isset( $request['cron_incremental_sync'] ) ? 1 : 0;
		$options['cron_check_deletions']  = isset( $request['cron_check_deletions'] ) ? 1 : 0;
		$options['delete_on_uninstall']   = isset( $request['delete_on_uninstall'] ) ? 1 : 0;
		$options['webhook_enabled']       = isset( $request['webhook_enabled'] ) ? 1 : 0;
		if ( empty( $options['webhook_token'] ) ) {
			$options['webhook_token'] = wp_generate_password( 32, false, false );
		}

		$delete_action                    = isset( $request['webhook_delete_action'] ) ? sanitize_text_field( $request['webhook_delete_action'] ) : 'delete';
		$options['webhook_delete_action'] = in_array( $delete_action, array( 'delete', 'trash', 'draft' ), true ) ? $delete_action : 'delete';

		$options['webhook_incremental_sync']       = isset( $request['webhook_incremental_sync'] ) ? 1 : 0;
		$options['webhook_check_deletions']        = isset( $request['webhook_check_deletions'] ) ? 1 : 0;
		$options['webhook_signature_verification'] = isset( $request['webhook_signature_verification'] ) ? 1 : 0;
		$options['webhook_ip_whitelist']           = isset( $request['webhook_ip_whitelist'] ) ? sanitize_textarea_field( $request['webhook_ip_whitelist'] ) : '';

		$options['api_cache_enabled']     = isset( $request['api_cache_enabled'] ) ? 1 : 0;
		$options['api_cache_ttl_minutes'] = isset( $request['api_cache_ttl_minutes'] ) ? max( 1, min( 60, (int) $request['api_cache_ttl_minutes'] ) ) : 5;
		$options['output_format']         = ( ( $request['output_format'] ?? '' ) === 'gutenberg' ) ? 'gutenberg' : 'classic';

		$raw_additional              = isset( $request['additional_databases'] ) ? sanitize_textarea_field( $request['additional_databases'] ) : '';
		$options['notion_databases'] = Database_Config::parse_database_list( $raw_additional );
		$embedded_view               = $request['embedded_database_view'] ?? ( $options['embedded_database_view'] ?? 'auto' );
		$options['embedded_database_view'] = in_array( $embedded_view, array( 'auto', 'table', 'gallery', 'list', 'board' ), true ) ? $embedded_view : 'auto';
		if ( isset( $request['embedded_database_views'] ) ) {
			$options['embedded_database_views'] = Database_Config::parse_embedded_views( sanitize_textarea_field( $request['embedded_database_views'] ) );
		}
		if ( isset( $request['embedded_database_view_ids'] ) ) {
			$options['embedded_database_view_ids'] = Database_Config::parse_embedded_view_ids( sanitize_textarea_field( $request['embedded_database_view_ids'] ) );
		}

		$options['debug_level']        = isset( $request['debug_level'] ) ? intval( $request['debug_level'] ) : Logger::DEBUG_LEVEL_ERROR;
		$requested_retention_days      = isset( $request['log_retention_days'] ) ? intval( $request['log_retention_days'] ) : 0;
		$options['log_retention_days'] = in_array( $requested_retention_days, array( 0, 7, 14, 30, 60 ), true ) ? $requested_retention_days : 0;

		$options['iframe_whitelist']    = isset( $request['iframe_whitelist'] ) ? sanitize_textarea_field( $request['iframe_whitelist'] ) : 'www.youtube.com,youtu.be,player.bilibili.com,b23.tv,v.qq.com';
		$options['allowed_image_types'] = isset( $request['allowed_image_types'] ) ? sanitize_textarea_field( $request['allowed_image_types'] ) : 'image/jpeg,image/png,image/gif,image/webp';
		$options['max_image_size']      = isset( $request['max_image_size'] ) ? min( 20, max( 1, intval( $request['max_image_size'] ) ) ) : 5;

		$plugin_language            = isset( $request['plugin_language'] ) ? sanitize_text_field( $request['plugin_language'] ) : 'auto';
		$options['plugin_language'] = in_array( $plugin_language, array( 'auto', 'zh_CN', 'en_US' ), true ) ? $plugin_language : 'auto';
		$options['force_english_ui'] = ( $options['plugin_language'] === 'en_US' ) ? 1 : 0;

		if ( isset( $request['performance_level'] ) ) {
			$options['performance_level'] = sanitize_text_field( $request['performance_level'] );
		}
		if ( isset( $request['field_template'] ) ) {
			$options['field_template'] = sanitize_text_field( $request['field_template'] );
		}

		$options['api_page_size']               = isset( $request['api_page_size'] ) ? min( 200, max( 50, intval( $request['api_page_size'] ) ) ) : 100;
		$options['concurrent_requests']         = isset( $request['concurrent_requests'] ) ? min( 15, max( 3, intval( $request['concurrent_requests'] ) ) ) : 5;
		$options['batch_size']                  = isset( $request['batch_size'] ) ? min( 100, max( 10, intval( $request['batch_size'] ) ) ) : 20;
		$options['log_buffer_size']             = isset( $request['log_buffer_size'] ) ? min( 200, max( 10, intval( $request['log_buffer_size'] ) ) ) : 50;
		$options['enable_performance_mode']     = isset( $request['enable_performance_mode'] ) ? 1 : 0;
		$options['enable_cdn']                  = isset( $request['enable_cdn'] ) ? 1 : 0;
		$options['cdn_provider']                = isset( $request['cdn_provider'] ) ? sanitize_text_field( $request['cdn_provider'] ) : 'jsdelivr';
		$options['custom_cdn_url']              = isset( $request['custom_cdn_url'] ) ? esc_url_raw( $request['custom_cdn_url'] ) : '';
		$options['enable_asset_compression']    = isset( $request['enable_asset_compression'] ) ? 1 : 0;
		$options['compression_level']           = isset( $request['compression_level'] ) ? sanitize_text_field( $request['compression_level'] ) : 'auto';
		$options['enhanced_lazy_loading']       = isset( $request['enhanced_lazy_loading'] ) ? 1 : 0;
		$options['preload_threshold']           = isset( $request['preload_threshold'] ) ? min( 10, max( 1, intval( $request['preload_threshold'] ) ) ) : 2;
		$options['performance_monitoring']      = isset( $request['performance_monitoring'] ) ? 1 : 0;
		$options['performance_report_interval'] = isset( $request['performance_report_interval'] ) ? min( 60000, max( 5000, intval( $request['performance_report_interval'] ) ) ) : 30000;

		if ( isset( $request['field_mapping'] ) && is_array( $request['field_mapping'] ) ) {
			$options['field_mapping'] = array_map( 'sanitize_text_field', $request['field_mapping'] );
		}

		$custom_field_mappings = array();
		if ( isset( $request['custom_field_mappings'] ) && is_array( $request['custom_field_mappings'] ) ) {
			foreach ( $request['custom_field_mappings'] as $mapping ) {
				if ( empty( $mapping['notion_property'] ) || empty( $mapping['wp_field'] ) ) {
					continue;
				}
				$custom_field_mappings[] = array(
					'notion_property' => sanitize_text_field( $mapping['notion_property'] ),
					'wp_field'        => sanitize_text_field( $mapping['wp_field'] ),
					'field_type'      => sanitize_text_field( $mapping['field_type'] ?? 'text' ),
				);
			}
		}
		$options['custom_field_mappings'] = $custom_field_mappings;

		if ( ! isset( $options['config_migrated'] ) ) {
			$options = Config_Simplifier::migrate_legacy_config( $options );
		}
		return Config_Simplifier::apply_simplified_config( $options );
	}

	private function update_schedules( array $options ): void {
		$schedule = $options['sync_schedule'] ?? 'manual';
		$current  = wp_get_schedule( 'notion_cron_import' );
		if ( $current && $current !== $schedule ) {
			wp_clear_scheduled_hook( 'notion_cron_import' );
		}
		if ( 'manual' !== $schedule && ! wp_next_scheduled( 'notion_cron_import' ) ) {
			wp_schedule_event( time(), $schedule, 'notion_cron_import' );
		} elseif ( 'manual' === $schedule && wp_next_scheduled( 'notion_cron_import' ) ) {
			wp_clear_scheduled_hook( 'notion_cron_import' );
		}

		$retention_days = (int) ( $options['log_retention_days'] ?? 0 );
		$cleanup_hook   = 'notion_to_wordpress_log_cleanup';
		if ( $retention_days > 0 ) {
			if ( ! wp_next_scheduled( $cleanup_hook ) ) {
				wp_schedule_event( time(), 'daily', $cleanup_hook );
			}
		} elseif ( wp_next_scheduled( $cleanup_hook ) ) {
			wp_clear_scheduled_hook( $cleanup_hook );
		}
	}

	public function handle_settings_form() {
		$this->validate_settings_request();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- validate_settings_request() validates this form nonce before request data is read.
		$request         = wp_unslash( $_POST );
		$nonce           = sanitize_text_field( $request['notion_to_wordpress_options_nonce'] ?? '' );
		$current_options = get_option( 'notion_to_wordpress_options', array() );

		try {
			$options = $this->parse_settings( $current_options, $request, $nonce, 'notion_to_wordpress_options_update' );
		} catch ( \InvalidArgumentException $e ) {
			add_settings_error( 'notion_wp_messages', 'invalid_embedded_view', $e->getMessage(), 'error' );
			wp_safe_redirect( admin_url( 'admin.php?page=' . $this->plugin_name ) );
			exit;
		}

		$validation = Security::validate_plugin_options( $options );
		if ( ! $validation['is_valid'] ) {
			add_settings_error(
				'notion_wp_messages',
				'invalid_settings',
				__( '配置验证失败：', 'notion-to-wordpress' ) . implode( ' ', $validation['errors'] ),
				'error'
			);
			wp_safe_redirect( admin_url( 'admin.php?page=' . $this->plugin_name ) );
			exit;
		}

		update_option( 'notion_to_wordpress_options', $options );
		Logger::init();
		$this->update_schedules( $options );
		set_transient( 'notion_to_wordpress_settings_saved', true, 5 );

		wp_safe_redirect( admin_url( 'admin.php?page=' . $this->plugin_name ) );
		exit;
	}

	public function handle_save_settings_ajax() {
		try {
			$validation_result = $this->validate_ajax_request( 'notion_to_wordpress_options_update', 'notion_to_wordpress_options_nonce' );
			if ( ! $validation_result['is_valid'] ) {
				wp_send_json_error( array( 'message' => $validation_result['error_message'] ), $validation_result['http_code'] );
			}

			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- validate_ajax_request() validates this AJAX nonce before request data is read.
			$request         = wp_unslash( $_POST );
			$nonce           = sanitize_text_field( $request['notion_to_wordpress_options_nonce'] ?? '' );
			$current_options = get_option( 'notion_to_wordpress_options', array() );
			$options         = $this->parse_settings( $current_options, $request, $nonce, 'notion_to_wordpress_options_update' );
			$validation      = Security::validate_plugin_options( $options );

			if ( ! $validation['is_valid'] ) {
				wp_send_json_error(
					array( 'message' => __( '配置验证失败：', 'notion-to-wordpress' ) . implode( ' ', $validation['errors'] ) ),
					400
				);
			}

			$message = __( '设置已成功保存。', 'notion-to-wordpress' );
			if ( ! empty( $validation['warnings'] ) ) {
				$message .= ' ' . __( '注意：', 'notion-to-wordpress' ) . implode( ' ', $validation['warnings'] );
			}

			update_option( 'notion_to_wordpress_options', $options );
			Logger::init();
			$this->update_schedules( $options );

			wp_send_json_success( array( 'message' => $message ) );
		} catch ( \Exception $e ) {
			wp_send_json_error( array( 'message' => __( '保存设置时发生错误：', 'notion-to-wordpress' ) . $e->getMessage() ) );
		}
	}

	public function handle_test_connection() {
		try {
			check_ajax_referer( 'notion_to_wordpress_nonce', 'nonce', false );
			$validation_result = $this->validate_ajax_request( 'notion_to_wordpress_nonce' );
			if ( ! $validation_result['is_valid'] ) {
				wp_send_json_error( array( 'message' => $validation_result['error_message'] ), $validation_result['http_code'] );
			}

			$api_key     = isset( $_POST['api_key'] ) ? sanitize_text_field( wp_unslash( $_POST['api_key'] ) ) : '';
			$database_id = isset( $_POST['database_id'] ) ? sanitize_text_field( wp_unslash( $_POST['database_id'] ) ) : '';
			if ( empty( $api_key ) || empty( $database_id ) ) {
				wp_send_json_error( array( 'message' => __( '请输入API密钥和数据库ID', 'notion-to-wordpress' ) ), 400 );
			}

			$temp_api = new API( $api_key );
			$response = $temp_api->test_connection( $database_id );
			if ( is_wp_error( $response ) ) {
				wp_send_json_error( array( 'message' => $response->get_error_message() ) );
			}

			wp_send_json_success( array( 'message' => __( '连接成功！数据库可访问。', 'notion-to-wordpress' ) ) );
		} catch ( \Exception $e ) {
			wp_send_json_error( array( 'message' => __( '连接失败: ', 'notion-to-wordpress' ) . $e->getMessage() ) );
		}
	}

	public function handle_manual_import() {
		try {
			set_time_limit( 300 );
			ini_set( 'memory_limit', '256M' );

			check_ajax_referer( 'notion_to_wordpress_nonce', 'nonce', false );
			$validation_result = $this->validate_ajax_request( 'notion_to_wordpress_nonce' );
			if ( ! $validation_result['is_valid'] ) {
				wp_send_json_error( array( 'message' => $validation_result['error_message'] ), $validation_result['http_code'] );
			}

			$task_id          = sanitize_text_field( wp_unslash( $_POST['task_id'] ?? '' ) );
			$progress_tracker = null;
			if ( ! empty( $task_id ) ) {
				try {
					$task_id          = Progress_Tracker::create_task(
						'manual_sync',
						0,
						array(
							'sync_type'  => 'manual',
							'user_id'    => get_current_user_id(),
							'start_time' => time(),
						),
						$task_id
					);
					$progress_tracker = new Progress_Tracker();
				} catch ( \Exception $e ) {
					$progress_tracker = null;
				}
			}

			try {
				$options      = get_option( 'notion_to_wordpress_options', array() );
				$has_database = ! empty( $options['notion_database_id'] ) || ( ! empty( $options['notion_databases'] ) && is_array( $options['notion_databases'] ) );
				if ( empty( $options['notion_api_key'] ) || ! $has_database ) {
					$this->mark_progress_failed( $progress_tracker, $task_id, '请先配置API密钥和数据库ID' );
					wp_send_json_error( array( 'message' => __( '请先配置API密钥和数据库ID', 'notion-to-wordpress' ) ) );
				}

				$databases = Database_Config::get_configured_databases( $options );
				if ( empty( $databases ) ) {
					wp_send_json_error( array( 'message' => __( '请先配置至少一个数据库 ID', 'notion-to-wordpress' ) ) );
				}

				$notion_api            = new API( $options['notion_api_key'] );
				$field_mapping         = $options['field_mapping'] ?? array();
				$custom_field_mappings = $options['custom_field_mappings'] ?? array();
				$incremental           = isset( $_POST['incremental'] ) ? wp_validate_boolean( sanitize_text_field( wp_unslash( $_POST['incremental'] ) ) ) : true;
				$check_deletions       = isset( $_POST['check_deletions'] ) ? wp_validate_boolean( sanitize_text_field( wp_unslash( $_POST['check_deletions'] ) ) ) : true;

				$result = array(
					'total'    => 0,
					'imported' => 0,
					'updated'  => 0,
					'failed'   => 0,
					'deleted'  => 0,
					'skipped'  => 0,
					'created'  => 0,
					'errors'   => 0,
				);

				foreach ( $databases as $db ) {
					$coordinator = new Import_Coordinator( $notion_api, $db['id'], $db['field_mapping'] ?? $field_mapping );
					$coordinator->set_custom_field_mappings( $custom_field_mappings );
					if ( $progress_tracker && ! empty( $task_id ) ) {
						$coordinator->setProgressTracker( $task_id, $progress_tracker );
					}

					$db_result = $coordinator->import_pages( $check_deletions, $incremental );
					if ( is_wp_error( $db_result ) ) {
						wp_send_json_error( array( 'message' => $db_result->get_error_message() ) );
					}

					foreach ( array_keys( $result ) as $key ) {
						$result[ $key ] += ( $db_result[ $key ] ?? 0 );
					}
				}

				update_option( 'notion_to_wordpress_last_sync', current_time( 'mysql' ) );

				if ( ! empty( $task_id ) ) {
					try {
						Progress_Tracker::complete_task(
							$task_id,
							array(
								'total_processed' => $result['total'],
								'success_count'   => $result['imported'] + $result['updated'],
								'error_count'     => $result['failed'],
								'imported'        => $result['imported'],
								'updated'         => $result['updated'],
								'skipped'         => $result['skipped'],
								'end_time'        => time(),
							)
						);
					} catch ( \Exception $e ) {
						Logger::warning_log( '进度跟踪完成状态更新失败: ' . $e->getMessage(), 'Manual Sync' );
					}
				}

				wp_send_json_success(
					array(
						'message' => sprintf(
							__( '导入完成！处理了 %1$d 个页面，导入了 %2$d 个页面，更新了 %3$d 个页面。', 'notion-to-wordpress' ),
							$result['total'],
							$result['imported'],
							$result['updated']
						),
					)
				);
			} catch ( \Exception $e ) {
				$this->mark_progress_failed( $progress_tracker, $task_id, $e->getMessage() );
				Logger::error_log( '捕获异常: ' . $e->getMessage(), 'Manual Sync' );
				wp_send_json_error( array( 'message' => __( '导入失败: ', 'notion-to-wordpress' ) . $e->getMessage() ) );
			}
		} catch ( \Exception $e ) {
			wp_send_json_error( array( 'message' => __( '手动导入失败: ', 'notion-to-wordpress' ) . $e->getMessage() ) );
		}
	}

	private function mark_progress_failed( ?Progress_Tracker $tracker, string $task_id, string $message ): void {
		if ( ! $tracker || empty( $task_id ) ) {
			return;
		}
		try {
			$tracker->updateStatus( $task_id, 'failed' );
			$tracker->updateProgress(
				$task_id,
				array(
					'error'  => $message,
					'timing' => array( 'endTime' => time() ),
				)
			);
		} catch ( \Exception $e ) {
			unset( $e );
		}
	}

	public function handle_get_stats() {
		try {
			$validation_result = $this->validate_ajax_request( 'notion_to_wordpress_nonce' );
			if ( ! $validation_result['is_valid'] ) {
				wp_send_json_error( array( 'message' => $validation_result['error_message'] ), $validation_result['http_code'] );
			}

			$last_update = get_option( 'notion_to_wordpress_last_sync', '' );
			$next_run    = wp_next_scheduled( 'notion_cron_import' );

			wp_send_json_success(
				array(
					'imported_count'  => $this->count_synced_posts( false ),
					'published_count' => $this->count_synced_posts( true ),
					'last_update'     => $last_update ? Helper::format_datetime_by_plugin_language( strtotime( $last_update ) ) : __( '从未', 'notion-to-wordpress' ),
					'next_run'        => $next_run ? Helper::format_datetime_by_plugin_language( $next_run ) : __( '未计划', 'notion-to-wordpress' ),
				)
			);
		} catch ( \Throwable $e ) {
			wp_send_json_error( array( 'message' => __( '获取统计信息失败: ', 'notion-to-wordpress' ) . $e->getMessage() ) );
		}
	}

	private function count_synced_posts( bool $published_only = false ): int {
		global $wpdb;

		if ( ! get_option( 'notion_to_wordpress_last_sync', '' ) ) {
			return 0;
		}

		$status_sql = $published_only
			? "p.post_status = 'publish'"
			: "p.post_status IN ('publish', 'private', 'draft', 'pending', 'future') AND p.post_type IN ('post', 'page')";

		$count = $wpdb->get_var(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $status_sql 仅含常量状态过滤条件。
				"SELECT COUNT(DISTINCT pm.meta_value)
				FROM {$wpdb->postmeta} pm
				INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
				WHERE pm.meta_key = %s
				AND pm.meta_value != ''
				AND {$status_sql}",
				'_notion_page_id'
			)
		);

		return $wpdb->last_error ? 0 : intval( $count ?: 0 );
	}

	public function handle_clear_logs() {
		$validation_result = $this->validate_ajax_request( 'notion_to_wordpress_nonce' );
		if ( ! $validation_result['is_valid'] ) {
			wp_send_json_error( array( 'message' => $validation_result['error_message'] ), $validation_result['http_code'] );
		}

		if ( Logger::clear_logs() ) {
			wp_send_json_success( array( 'message' => __( '所有日志文件已清除', 'notion-to-wordpress' ) ) );
		}
		wp_send_json_error( array( 'message' => __( '清除日志时出现错误', 'notion-to-wordpress' ) ) );
	}

	public function handle_get_log_files() {
		$validation_result = $this->validate_ajax_request( 'notion_to_wordpress_nonce' );
		if ( ! $validation_result['is_valid'] ) {
			wp_send_json_error( array( 'message' => $validation_result['error_message'] ), $validation_result['http_code'] );
		}

		wp_send_json_success( Logger::get_log_files() );
	}

	public function handle_get_webhook_config() {
		$validation_result = $this->validate_ajax_request( 'notion_to_wordpress_nonce' );
		if ( ! $validation_result['is_valid'] ) {
			wp_send_json_error( array( 'message' => $validation_result['error_message'] ), $validation_result['http_code'] );
		}

		$options = get_option( 'notion_to_wordpress_options', array() );
		if ( empty( $options['webhook_token'] ) ) {
			$options['webhook_token'] = wp_generate_password( 32, false, false );
			update_option( 'notion_to_wordpress_options', $options );
		}

		$token = (string) $options['webhook_token'];
		wp_send_json_success(
			array(
				'enabled'           => ! empty( $options['webhook_enabled'] ),
				'token'             => $token,
				'url'               => site_url( 'wp-json/notion-to-wordpress/v1/webhook/' . rawurlencode( $token ) ),
				'verificationToken' => (string) ( $options['webhook_verify_token'] ?? '' ),
			)
		);
	}

	public function handle_view_log() {
		check_ajax_referer( 'notion_to_wordpress_nonce', 'nonce', false );
		$validation_result = $this->validate_ajax_request( 'notion_to_wordpress_nonce' );
		if ( ! $validation_result['is_valid'] ) {
			wp_send_json_error( array( 'message' => $validation_result['error_message'] ), $validation_result['http_code'] );
		}

		$file = isset( $_POST['file'] ) ? sanitize_text_field( wp_unslash( $_POST['file'] ) ) : '';
		if ( empty( $file ) ) {
			wp_send_json_error( array( 'message' => __( '未指定日志文件', 'notion-to-wordpress' ) ), 400 );
		}

		$content = Logger::get_log_content( $file );
		if ( strpos( $content, __( '无效', 'notion-to-wordpress' ) ) === 0 || strpos( $content, __( '不存在', 'notion-to-wordpress' ) ) !== false ) {
			wp_send_json_error( array( 'message' => $content ) );
		}

		wp_send_json_success( $content );
	}

	public function handle_refresh_verification_token() {
		$validation_result = $this->validate_ajax_request( 'notion_to_wordpress_nonce' );
		if ( ! $validation_result['is_valid'] ) {
			wp_send_json_error( array( 'message' => $validation_result['error_message'] ), $validation_result['http_code'] );
		}

		$options = get_option( 'notion_to_wordpress_options', array() );
		wp_send_json_success(
			array(
				'verification_token' => $options['webhook_verify_token'] ?? '',
				'message'            => __( '验证令牌已刷新', 'notion-to-wordpress' ),
			)
		);
	}

	public function handle_refresh_performance_stats() {
		$validation_result = $this->validate_ajax_request( 'notion_to_wordpress_nonce' );
		if ( ! $validation_result['is_valid'] ) {
			wp_send_json_error( array( 'message' => $validation_result['error_message'] ), $validation_result['http_code'] );
		}

		wp_send_json_success(
			array(
				'memory_usage'      => Helper::get_memory_usage(),
				'php_version'       => PHP_VERSION,
				'wordpress_version' => get_bloginfo( 'version' ),
				'plugin_version'    => $this->version,
				'timestamp'         => current_time( 'mysql' ),
			)
		);
	}

	public function handle_reset_performance_stats() {
		$validation_result = $this->validate_ajax_request( 'notion_to_wordpress_nonce' );
		if ( ! $validation_result['is_valid'] ) {
			wp_send_json_error( array( 'message' => $validation_result['error_message'] ), $validation_result['http_code'] );
		}

		Performance_Monitor::reset_stats();
		Helper::force_garbage_collection();
		if ( function_exists( 'wp_cache_flush' ) ) {
			wp_cache_flush();
		}
		Logger::info_log( '性能统计已重置', 'Performance Reset' );

		wp_send_json_success( '性能统计已重置' );
	}

	public function handle_get_index_status() {
		$validation_result = $this->validate_ajax_request( 'notion_to_wordpress_nonce' );
		if ( ! $validation_result['is_valid'] ) {
			wp_send_json_error( array( 'message' => $validation_result['error_message'] ), $validation_result['http_code'] );
		}

		wp_send_json_success(
			array(
				'status'              => Database_Helper::get_index_status(),
				'notion_suggestions'  => Database_Helper::get_notion_specific_optimization_suggestions(),
				'general_suggestions' => Database_Helper::get_optimization_suggestions(),
				'message'             => '索引状态获取成功',
			)
		);
	}

	public function handle_remove_database_indexes() {
		$validation_result = $this->validate_ajax_request( 'notion_to_wordpress_nonce' );
		if ( ! $validation_result['is_valid'] ) {
			wp_send_json_error( array( 'message' => $validation_result['error_message'] ), $validation_result['http_code'] );
		}

		$result = Database_Helper::remove_performance_indexes();
		if ( $result['success'] ) {
			wp_send_json_success(
				array(
					'message' => sprintf( '索引删除成功！删除了%d个索引', count( $result['removed_indexes'] ) ),
					'data'    => $result,
				)
			);
		}
		wp_send_json_error(
			array(
				'message' => '索引删除失败: ' . implode( ', ', $result['errors'] ),
				'data'    => $result,
			)
		);
	}

	public function handle_optimize_all_indexes() {
		$validation_result = $this->validate_ajax_request( 'notion_to_wordpress_nonce' );
		if ( ! $validation_result['is_valid'] ) {
			wp_send_json_error( array( 'message' => $validation_result['error_message'] ), $validation_result['http_code'] );
		}

		$result = Database_Index_Manager::optimize_all_notion_indexes();
		if ( $result['success'] ) {
			$gain = $result['details']['estimated_performance_gain'] ?? 0;
			wp_send_json_success(
				array(
					'message'                 => sprintf( '🎉 索引优化成功！创建了 %d 个索引，预计性能提升 %.1f%%，耗时 %.3f 秒', count( $result['created_indexes'] ), $gain, $result['total_time'] ),
					'data'                    => $result,
					'performance_improvement' => $gain,
				)
			);
		}
		wp_send_json_error(
			array(
				'message' => sprintf( '⚠️ 索引优化部分成功。创建了 %d 个索引，%d 个失败', count( $result['created_indexes'] ), count( $result['failed_indexes'] ) ),
				'data'    => $result,
			)
		);
	}

	public function handle_get_queue_status() {
		$validation_result = $this->validate_ajax_request( 'notion_to_wordpress_nonce' );
		if ( ! $validation_result['is_valid'] ) {
			wp_send_json_error( array( 'message' => $validation_result['error_message'] ), $validation_result['http_code'] );
		}

		wp_send_json_success(
			array(
				'status'  => array(
					'total_tasks'    => 0,
					'pending'        => 0,
					'processing'     => 0,
					'completed'      => 0,
					'failed'         => 0,
					'retrying'       => 0,
					'queue_size'     => 0,
					'is_processing'  => false,
					'last_processed' => '',
					'next_scheduled' => '',
					'engine_type'    => 'sync',
				),
				'message' => __( '队列空闲', 'notion-to-wordpress' ),
			)
		);
	}

	public function handle_cleanup_queue() {
		$validation_result = $this->validate_ajax_request( 'notion_to_wordpress_nonce' );
		if ( ! $validation_result['is_valid'] ) {
			wp_send_json_error( array( 'message' => $validation_result['error_message'] ), $validation_result['http_code'] );
		}

		$cleaned_count = ( new Progress_Tracker() )->cleanupExpiredTasks();
		wp_send_json_success(
			array(
				'message'       => sprintf( __( '已清理 %d 个过期任务', 'notion-to-wordpress' ), $cleaned_count ),
				'cleaned_count' => $cleaned_count,
			)
		);
	}

	public function handle_get_async_status() {
		$validation_result = $this->validate_ajax_request( 'notion_to_wordpress_nonce' );
		if ( ! $validation_result['is_valid'] ) {
			wp_send_json_error( array( 'message' => $validation_result['error_message'] ), $validation_result['http_code'] );
		}

		wp_send_json_success(
			array(
				'status'  => array(
					'status'     => 'idle',
					'operation'  => '',
					'started_at' => '',
					'updated_at' => '',
					'data_count' => 0,
					'progress'   => 0,
					'details'    => array(),
				),
				'message' => __( '后台队列空闲', 'notion-to-wordpress' ),
			)
		);
	}

	public function handle_smart_recommendations(): void {
		$validation_result = $this->validate_ajax_request( 'notion_to_wordpress_nonce' );
		if ( ! $validation_result['is_valid'] ) {
			wp_send_json_error( $validation_result['error_message'], $validation_result['http_code'] );
		}

		try {
			$limit_str          = trim( (string) ini_get( 'memory_limit' ) );
			$unit               = strtolower( substr( $limit_str, -1 ) );
			$memory_limit_bytes = (int) $limit_str * ( $unit === 'g' ? 1073741824 : ( $unit === 'm' ? 1048576 : ( $unit === 'k' ? 1024 : 1 ) ) );
			$options            = get_option( 'notion_to_wordpress_options', array() );

			wp_send_json_success(
				$this->generate_smart_recommendations(
					$memory_limit_bytes,
					PHP_VERSION,
					! empty( $options['notion_api_key'] ),
					! empty( $options['notion_database_id'] )
				)
			);
		} catch ( \Exception $e ) {
			wp_send_json_error( '获取推荐配置失败: ' . $e->getMessage() );
		}
	}

	private function generate_smart_recommendations( int $memory_limit_bytes, string $php_version, bool $has_api_key, bool $has_database_id ): array {
		$memory_mb = $memory_limit_bytes / 1024 / 1024;
		$reasons   = array();

		if ( $memory_mb >= 512 ) {
			$performance_level = 'aggressive';
			$performance_desc  = '激进模式 - 适合高性能服务器';
			$reasons[]         = "检测到服务器内存为 {$memory_mb}MB，推荐使用激进模式以获得最佳性能";
		} elseif ( $memory_mb >= 256 ) {
			$performance_level = 'balanced';
			$performance_desc  = '平衡模式 - 推荐的默认配置';
			$reasons[]         = "检测到服务器内存为 {$memory_mb}MB，推荐使用平衡模式";
		} else {
			$performance_level = 'conservative';
			$performance_desc  = '保守模式 - 适合配置较低的服务器';
			$reasons[]         = "检测到服务器内存为 {$memory_mb}MB，推荐使用保守模式以避免内存不足";
		}

		if ( ! $has_api_key || ! $has_database_id ) {
			$field_template = 'mixed';
			$field_desc     = '混合模板 - 中英文兼容';
			$reasons[]      = '检测到API配置不完整，推荐使用混合字段模板以提供最大兼容性';
		} else {
			$locale = get_locale();
			if ( strpos( $locale, 'zh' ) === 0 ) {
				$field_template = 'chinese';
				$field_desc     = '中文模板 - 适合中文Notion数据库';
				$reasons[]      = '检测到站点使用中文，推荐使用中文字段模板';
			} elseif ( strpos( $locale, 'en' ) === 0 ) {
				$field_template = 'english';
				$field_desc     = '英文模板 - 适合英文Notion数据库';
				$reasons[]      = '检测到站点使用英文，推荐使用英文字段模板';
			} else {
				$field_template = 'mixed';
				$field_desc     = '混合模板 - 中英文兼容';
				$reasons[]      = '推荐使用混合字段模板以确保最佳兼容性';
			}
		}

		if ( version_compare( $php_version, '8.0.0' ) >= 0 ) {
			$reasons[] = "检测到PHP版本为 {$php_version}，性能表现良好";
		} elseif ( version_compare( $php_version, '7.4.0' ) >= 0 ) {
			$reasons[] = "检测到PHP版本为 {$php_version}，建议升级到PHP 8.0+以获得更好性能";
		} else {
			$reasons[] = "检测到PHP版本为 {$php_version}，强烈建议升级PHP版本";
		}

		return array(
			'performance_level'    => $performance_level,
			'performance_label'    => $performance_desc,
			'performance_config'   => Config_Simplifier::get_performance_config( $performance_level ),
			'field_template'       => $field_template,
			'field_template_label' => $field_desc,
			'field_mapping'        => Config_Simplifier::get_field_mapping_template( $field_template ),
			'reason'               => $reasons,
		);
	}

	public function handle_sse_progress() {
		check_ajax_referer( 'notion_to_wordpress_nonce', 'nonce', false );
		$validation_result = $this->validate_ajax_request( 'notion_to_wordpress_nonce', 'nonce', 'GET' );
		if ( ! $validation_result['is_valid'] ) {
			http_response_code( $validation_result['http_code'] );
			exit( esc_html( $validation_result['error_message'] ) );
		}

		$task_id = sanitize_text_field( wp_unslash( $_GET['task_id'] ?? '' ) );
		if ( empty( $task_id ) ) {
			http_response_code( 400 );
			exit( esc_html__( '缺少任务ID', 'notion-to-wordpress' ) );
		}

		http_response_code( 204 );
		exit;
	}
}
