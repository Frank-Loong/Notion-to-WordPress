<?php
declare(strict_types=1);

namespace NTWP\Framework;

use Exception;
use NTWP\Core\Logger;
use NTWP\Handlers\Import_Coordinator;
use NTWP\Handlers\Webhook;
use NTWP\Services\API;
use NTWP\Services\Database_Config;
use NTWP\Utils\Helper;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Main {

	protected Loader $loader;
	protected string $plugin_name;
	protected string $version;
	protected API $notion_api;
	protected Import_Coordinator $notion_pages;
	/** @var \Notion_To_WordPress_Admin */
	protected $admin;
	protected Webhook $webhook;

	public function __construct() {
		$this->version     = defined( 'NOTION_TO_WORDPRESS_VERSION' ) ? (string) NOTION_TO_WORDPRESS_VERSION : '2.0.0-beta.1';
		$this->plugin_name = 'notion-to-wordpress';

		$this->load_dependencies();
		$this->instantiate_objects();
		$this->set_locale();
		$this->define_admin_hooks();
		$this->define_public_hooks();
	}

	private function load_dependencies(): void {
		require_once Helper::plugin_path( 'admin/class-notion-to-wordpress-admin.php' );
		$this->loader = new Loader();
	}

	private function instantiate_objects(): void {
		Logger::init();

		$raw_options = get_option( 'notion_to_wordpress_options', array() );
		$options     = Database_Config::migrate_sync_state( $raw_options );
		if ( $options !== $raw_options ) {
			update_option( 'notion_to_wordpress_options', $options );
		}
		Database_Config::migrate_legacy_post_sources( $options );

		$this->notion_api   = new API( (string) ( $options['notion_api_key'] ?? '' ) );
		$this->notion_pages = new Import_Coordinator( $this->notion_api, (string) ( $options['notion_database_id'] ?? '' ), (array) ( $options['field_mapping'] ?? array() ) );
		$this->admin        = new \Notion_To_WordPress_Admin( $this->plugin_name, $this->version, $this->notion_api, $this->notion_pages );
		$this->webhook      = new Webhook( $this->notion_pages );
	}

	private function set_locale(): void {
		$plugin_i18n = new i18n();
		$this->loader->add_filter( 'plugin_locale', $plugin_i18n, 'maybe_override_locale', 10, 2 );
		$this->loader->add_action( 'init', $plugin_i18n, 'load_plugin_textdomain' );
		$this->loader->add_action( 'admin_init', $plugin_i18n, 'force_reload_translations' );
	}

	private function define_admin_hooks(): void {
		$this->loader->add_action( 'admin_enqueue_scripts', $this->admin, 'enqueue_styles' );
		$this->loader->add_action( 'admin_enqueue_scripts', $this->admin, 'enqueue_scripts' );
		$this->loader->add_action( 'admin_menu', $this->admin, 'add_plugin_admin_menu' );
		$this->loader->add_action( 'admin_post_notion_to_wordpress_options', $this->admin, 'handle_settings_form' );

		$ajax_actions = array(
			'notion_to_wordpress_save_settings'              => 'handle_save_settings_ajax',
			'notion_to_wordpress_manual_sync'                => 'handle_manual_import',
			'notion_to_wordpress_test_connection'            => 'handle_test_connection',
			'notion_to_wordpress_get_stats'                  => 'handle_get_stats',
			'notion_to_wordpress_clear_logs'                 => 'handle_clear_logs',
			'notion_to_wordpress_view_log'                   => 'handle_view_log',
			'notion_to_wordpress_get_log_files'              => 'handle_get_log_files',
			'notion_to_wordpress_get_webhook_config'         => 'handle_get_webhook_config',
			'notion_to_wordpress_refresh_verification_token' => 'handle_refresh_verification_token',
			'notion_to_wordpress_get_index_status'           => 'handle_get_index_status',
			'notion_to_wordpress_optimize_all_indexes'       => 'handle_optimize_all_indexes',
			'notion_to_wordpress_remove_database_indexes'    => 'handle_remove_database_indexes',
			'notion_to_wordpress_get_async_status'           => 'handle_get_async_status',
			'notion_to_wordpress_get_queue_status'           => 'handle_get_queue_status',
			'notion_to_wordpress_cleanup_queue'              => 'handle_cleanup_queue',
			'notion_to_wordpress_refresh_performance_stats'  => 'handle_refresh_performance_stats',
			'notion_to_wordpress_reset_performance_stats'    => 'handle_reset_performance_stats',
			'notion_to_wordpress_sse_progress'               => 'handle_sse_progress',
			'notion_to_wordpress_get_smart_recommendations'  => 'handle_smart_recommendations',
		);
		foreach ( $ajax_actions as $action => $method ) {
			$this->loader->add_action( 'wp_ajax_' . $action, $this->admin, $method );
		}

		$options = get_option( 'notion_to_wordpress_options', array() );
		if ( ! empty( $options['sync_schedule'] ) && 'manual' !== $options['sync_schedule'] ) {
			$this->loader->add_action( 'notion_cron_import', $this, 'cron_import_pages' );
		}

		$this->loader->add_filter( 'cron_schedules', $this, 'add_custom_cron_schedules' );
		$this->loader->add_action( 'notion_to_wordpress_log_cleanup', Logger::class, 'run_log_cleanup' );
	}

	private function define_public_hooks(): void {
		$this->loader->add_action( 'wp_enqueue_scripts', $this, 'enqueue_frontend_scripts' );
		$this->loader->add_filter( 'the_content', $this, 'protect_formulas_from_wpautop', 8 );
		$this->loader->add_filter( 'the_content', $this, 'restore_formulas_after_wpautop', 12 );
		$this->loader->add_filter( 'the_excerpt', $this, 'protect_formulas_from_wpautop', 8 );
		$this->loader->add_filter( 'the_excerpt', $this, 'restore_formulas_after_wpautop', 12 );
		$this->loader->add_action( 'init', '\NTWP\Handlers\Integrator', 'init_featured_image_support' );
	}

	public function run(): void {
		$this->loader->run();
		add_action( 'rest_api_init', array( $this->webhook, 'register_routes' ) );
	}

	public function cron_import_pages(): void {
		$options = Database_Config::migrate_sync_state( get_option( 'notion_to_wordpress_options', array() ) );
		update_option( 'notion_to_wordpress_options', $options );
		Database_Config::migrate_legacy_post_sources( $options );

		$databases = Database_Config::get_configured_databases( $options );
		if ( empty( $databases ) ) {
			Logger::error_log( 'Cron import failed: 未配置任何数据库 ID。' );
			return;
		}

		$incremental     = (bool) ( $options['cron_incremental_sync'] ?? true );
		$check_deletions = (bool) ( $options['cron_check_deletions'] ?? true );
		if ( ! $this->_core_import_process( $databases, $options, $incremental, $check_deletions ) ) {
			Logger::info_log( '至少一个数据库未完整完成；仅已完成数据库的独立游标已推进。', 'Cron Sync' );
		}
	}

	private function _core_import_process( array $databases, array $options, bool $incremental = true, bool $check_deletions = true ): bool {
		$all_completed = true;
		foreach ( $databases as $db ) {
			$database_id   = $db['id'];
			$field_mapping = $db['field_mapping'] ?? ( $options['field_mapping'] ?? array() );
			$coordinator   = new Import_Coordinator( $this->notion_api, $database_id, $field_mapping );

			try {
				$result = $coordinator->import_pages( $check_deletions, $incremental );
				if ( is_wp_error( $result ) ) {
					$all_completed = false;
					Logger::error_log( 'Cron import failed (DB ' . $database_id . '): ' . $result->get_error_message() );
					continue;
				}
				Logger::info_log(
					sprintf(
						'定时同步完成(库 %s) - 总计: %d, 导入: %d, 更新: %d, 删除: %d, 失败: %d%s',
						$database_id,
						$result['total'] ?? 0,
						$result['imported'] ?? 0,
						$result['updated'] ?? 0,
						$result['deleted'] ?? 0,
						$result['failed'] ?? 0,
						! empty( $result['interrupted'] ) ? ' [中断]' : ''
					),
					'Cron Sync'
				);
				if ( ! empty( $result['interrupted'] ) || ! empty( $result['failed'] ) || ! empty( $result['errors'] ) ) {
					$all_completed = false;
				}
			} catch ( Exception $e ) {
				$all_completed = false;
				Logger::error_log( 'Notion import error (DB ' . $database_id . '): ' . $e->getMessage() );
			}
		}
		return $all_completed;
	}

	public static function activate(): void {
		$defaults = array(
			'notion_api_key'         => '',
			'notion_database_id'     => '',
			'sync_schedule'          => 'ntwp_ten_minutes',
			'delete_on_uninstall'    => 0,
			'field_mapping'          => array(
				'title'          => 'Title,标题',
				'status'         => 'Status,状态',
				'post_type'      => 'Type,类型',
				'date'           => 'Date,日期',
				'excerpt'        => 'Summary,摘要,Excerpt',
				'featured_image' => 'Featured Image,特色图片',
				'categories'     => 'Categories,分类,Category',
				'tags'           => 'Tags,标签,Tag',
			),
			'custom_field_mappings'  => array(),
			'debug_level'            => Logger::DEBUG_LEVEL_ERROR,
			'enable_math_support'    => 1,
			'enable_mermaid_support' => 1,
		);
		$options  = array_merge( $defaults, get_option( 'notion_to_wordpress_options', array() ) );
		update_option( 'notion_to_wordpress_options', $options );

		if ( ! empty( $options['sync_schedule'] ) && 'manual' !== $options['sync_schedule'] && ! wp_next_scheduled( 'notion_cron_import' ) ) {
			wp_schedule_event( time(), $options['sync_schedule'], 'notion_cron_import' );
		}
		flush_rewrite_rules();
	}

	public static function deactivate(): void {
		$timestamp = wp_next_scheduled( 'notion_cron_import' );
		if ( $timestamp ) {
			wp_unschedule_event( $timestamp, 'notion_cron_import' );
		}
		wp_clear_scheduled_hook( 'notion_cron_import' );
		flush_rewrite_rules();
	}

	public function enqueue_frontend_scripts(): void {
		if ( $this->has_notion_database_content() ) {
			wp_enqueue_style( $this->plugin_name . '-database', Helper::plugin_url( 'assets/css/notion-database.css' ), array(), $this->version );
		}

		wp_enqueue_style(
			$this->plugin_name . '-frontend',
			Helper::plugin_url( 'assets/dist/css/frontend.css' ),
			array(),
			Helper::asset_version( 'assets/dist/css/frontend.css', $this->version )
		);

		$runtime_handle = $this->plugin_name . '-frontend-runtime';
		$vendors_handle = $this->plugin_name . '-frontend-vendors';
		wp_enqueue_script(
			$runtime_handle,
			Helper::plugin_url( 'assets/dist/js/runtime.js' ),
			array(),
			Helper::asset_version( 'assets/dist/js/runtime.js', $this->version ),
			true
		);
		wp_enqueue_script(
			$vendors_handle,
			Helper::plugin_url( 'assets/dist/js/vendors.js' ),
			array( $runtime_handle ),
			Helper::asset_version( 'assets/dist/js/vendors.js', $this->version ),
			true
		);

		$cdn_config = $this->get_cdn_config();
		if ( apply_filters( 'notion_to_wordpress_load_math_assets', true ) ) {
			$this->enqueue_math_and_diagram_assets( $cdn_config );
		}

		wp_enqueue_script(
			$this->plugin_name . '-frontend',
			Helper::plugin_url( 'assets/dist/js/frontend.js' ),
			array( 'jquery', $runtime_handle, $vendors_handle ),
			Helper::asset_version( 'assets/dist/js/frontend.js', $this->version ),
			true
		);
		wp_localize_script( $this->plugin_name . '-frontend', 'notionCdnConfig', $cdn_config );
	}

	private function enqueue_math_and_diagram_assets( array $cdn_config ): void {
		$cdn_enabled  = ! empty( $cdn_config['enabled'] );
		$cdn_base_url = $cdn_config['baseUrl'] ?: 'https://cdn.jsdelivr.net';
		$katex_css    = Helper::plugin_url( 'assets/vendor/katex/katex.min.css' );
		$katex_js     = Helper::plugin_url( 'assets/vendor/katex/katex.min.js' );
		$mhchem_js    = Helper::plugin_url( 'assets/vendor/katex/mhchem.min.js' );
		$autorend_js  = Helper::plugin_url( 'assets/vendor/katex/auto-render.min.js' );
		$mermaid_js   = Helper::plugin_url( 'assets/vendor/mermaid/mermaid.min.js' );

		if ( $cdn_enabled ) {
			wp_enqueue_style( 'katex', $cdn_base_url . '/npm/katex@0.16.22/dist/katex.min.css', array(), '0.16.22' );
			wp_enqueue_style( 'katex-fallback', $katex_css, array(), $this->version );

			$cdn_scripts = array(
				array( 'katex', $cdn_base_url . '/npm/katex@0.16.22/dist/katex.min.js', array(), '0.16.22' ),
				array( 'katex-fallback', $katex_js, array(), $this->version ),
				array( 'katex-mhchem', $cdn_base_url . '/npm/katex@0.16.22/dist/contrib/mhchem.min.js', array( 'katex' ), '0.16.22' ),
				array( 'katex-mhchem-fallback', $mhchem_js, array( 'katex-fallback' ), $this->version ),
				array( 'katex-auto-render', $cdn_base_url . '/npm/katex@0.16.22/dist/contrib/auto-render.min.js', array( 'katex' ), '0.16.22' ),
				array( 'katex-auto-render-fallback', $autorend_js, array( 'katex-fallback' ), $this->version ),
			);
			foreach ( $cdn_scripts as list( $handle, $src, $deps, $ver ) ) {
				wp_register_script( $handle, $src, $deps, $ver, true );
			}
			wp_enqueue_script( 'mermaid', $cdn_base_url . '/npm/mermaid@11/dist/mermaid.min.js', array(), '11.7.0', true );

			wp_add_inline_script(
				'katex',
				"if(typeof katex==='undefined'){var s=document.createElement('script');s.src='{$katex_js}';s.onload=function(){window.dispatchEvent(new Event('ntwp:katex-loaded'));['{$mhchem_js}','{$autorend_js}'].forEach(function(u){var e=document.createElement('script');e.src=u;e.onload=function(){window.dispatchEvent(new Event('ntwp:katex-loaded'));};document.head.appendChild(e);});};document.head.appendChild(s);}"
			);
			wp_add_inline_script(
				'mermaid',
				"if(typeof mermaid==='undefined'){var s=document.createElement('script');s.src='{$mermaid_js}';s.onload=function(){window.dispatchEvent(new Event('ntwp:mermaid-loaded'));};document.head.appendChild(s);}"
			);
		} else {
			wp_enqueue_style( 'katex', $katex_css, array(), $this->version );
			wp_register_script( 'katex', $katex_js, array(), $this->version, true );
			wp_register_script( 'katex-mhchem', $mhchem_js, array( 'katex' ), $this->version, true );
			wp_register_script( 'katex-auto-render', $autorend_js, array( 'katex' ), $this->version, true );
			wp_enqueue_script( 'mermaid', $mermaid_js, array(), $this->version, true );
		}

		foreach ( array( 'katex', 'katex-mhchem', 'katex-auto-render' ) as $handle ) {
			wp_enqueue_script( $handle );
		}
		wp_enqueue_script(
			$this->plugin_name . '-katex-mermaid',
			Helper::plugin_url( 'assets/dist/js/katex-mermaid.js' ),
			array(
				'jquery',
				'katex',
				'katex-mhchem',
				'katex-auto-render',
				'mermaid',
				$this->plugin_name . '-frontend-runtime',
				$this->plugin_name . '-frontend-vendors',
			),
			Helper::asset_version( 'assets/dist/js/katex-mermaid.js', $this->version ),
			true
		);
	}

	private function has_notion_database_content(): bool {
		global $post;
		if ( ! $post ) {
			return false;
		}
		foreach ( array( 'notion-database', 'notion-table', 'notion-collection', 'data-notion-type="database"' ) as $indicator ) {
			if ( strpos( $post->post_content, $indicator ) !== false ) {
				return true;
			}
		}
		return (bool) get_post_meta( $post->ID, '_notion_has_database', true );
	}

	public function add_custom_cron_schedules( array $schedules ): array {
		$is_init = did_action( 'init' );
		$defs    = array(
			'ntwp_ten_minutes' => array( 10 * MINUTE_IN_SECONDS, $is_init ? __( '每10分钟', 'notion-to-wordpress' ) : '每10分钟' ),
			'weekly'           => array( 7 * DAY_IN_SECONDS, $is_init ? __( '每周一次', 'notion-to-wordpress' ) : '每周一次' ),
			'biweekly'         => array( 14 * DAY_IN_SECONDS, $is_init ? __( '每两周一次', 'notion-to-wordpress' ) : '每两周一次' ),
			'monthly'          => array( 30 * DAY_IN_SECONDS, $is_init ? __( '每月一次', 'notion-to-wordpress' ) : '每月一次' ),
		);
		foreach ( $defs as $key => list( $interval, $display ) ) {
			if ( ! isset( $schedules[ $key ] ) || 'ntwp_ten_minutes' === $key ) {
				$schedules[ $key ] = array( 'interval' => $interval, 'display' => $display );
			}
		}
		return $schedules;
	}

	public function protect_formulas_from_wpautop( $content ) {
		if ( ! is_string( $content ) || strpos( $content, 'notion-equation' ) === false ) {
			return $content;
		}
		$placeholders = isset( $GLOBALS['notion_formula_placeholders'] ) && is_array( $GLOBALS['notion_formula_placeholders'] )
			? $GLOBALS['notion_formula_placeholders']
			: array();
		$patterns     = array(
			'/<span[^>]*class="[^"]*notion-equation-inline[^"]*"[^>]*>.*?<\/span>/s',
			'/<div[^>]*class="[^"]*notion-equation-block[^"]*"[^>]*>(?!.*NOTION_FORMULA_PLACEHOLDER).*?<\/div>/s',
			'/<span[^>]*class="[^"]*notion-equation[^"]*"[^>]*>.*?<\/span>/s',
		);
		foreach ( $patterns as $pattern ) {
			$content = preg_replace_callback(
				$pattern,
				function ( $matches ) use ( &$placeholders ) {
					$key                  = '<!--NOTION_FORMULA_PLACEHOLDER_' . count( $placeholders ) . '-->';
					$placeholders[ $key ] = $matches[0];
					return $key;
				},
				(string) $content
			) ?? $content;
		}
		$GLOBALS['notion_formula_placeholders'] = $placeholders;
		return $content;
	}

	public function restore_formulas_after_wpautop( $content ) {
		$placeholders = $GLOBALS['notion_formula_placeholders'] ?? array();
		if ( empty( $placeholders ) || ! is_string( $content ) ) {
			return $content;
		}
		$content = strtr( $content, $placeholders );
		unset( $GLOBALS['notion_formula_placeholders'] );
		return $content;
	}

	private function get_cdn_config(): array {
		$options   = get_option( 'notion_to_wordpress_options', array() );
		$providers = array(
			'jsdelivr' => 'https://cdn.jsdelivr.net',
			'unpkg'    => 'https://unpkg.com',
			'cdnjs'    => 'https://cdnjs.cloudflare.com',
		);
		$base_url  = '';
		$enabled   = ! empty( $options['enable_cdn'] );
		if ( $enabled ) {
			$provider = $options['cdn_provider'] ?? 'jsdelivr';
			$custom   = (string) ( $options['custom_cdn_url'] ?? '' );
			$base_url = ( 'custom' === $provider && '' !== $custom )
				? rtrim( $custom, '/' )
				: ( $providers[ $provider ] ?? '' );
		}

		$cdn_config = array(
			'enabled'         => $enabled,
			'baseUrl'         => $base_url,
			'fallbackEnabled' => true,
			'timeout'         => 5000,
			'providers'       => $providers,
			'optimization'    => array(
				'compression' => array(
					'enabled' => $options['enable_asset_compression'] ?? true,
					'level'   => $options['compression_level'] ?? 'auto',
				),
				'lazyLoading' => array(
					'enhanced'         => $options['enhanced_lazy_loading'] ?? true,
					'preloadThreshold' => $options['preload_threshold'] ?? 2,
				),
				'performance' => array(
					'monitoring'     => $options['performance_monitoring'] ?? true,
					'reportInterval' => $options['performance_report_interval'] ?? 30000,
				),
			),
		);
		return (array) apply_filters( 'notion_cdn_config', $cdn_config );
	}
}
