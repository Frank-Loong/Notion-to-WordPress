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
			array( 'settings' => '<a href="' . esc_url( self::url() ) . '">' . esc_html__( '设置', 'notion-to-wordpress' ) . '</a>' ),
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
			wp_send_json_error( array( 'message' => __( '登录状态已过期，请刷新页面。', 'notion-to-wordpress' ) ), 403 );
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
			return new WP_Error( 'invalid', __( '请先填写有效的 Notion 密钥。', 'notion-to-wordpress' ), 'notion_api_key' );
		}
		if ( '' === $id ) {
			return new WP_Error( 'invalid', __( '无法识别数据库。请粘贴 Notion 数据库链接，或 32 位的数据库 ID。', 'notion-to-wordpress' ), 'database' );
		}
		try {
			$database = ( new API( $api_key ) )->get_database( $id );
		} catch ( API_Exception $error ) {
			if ( 401 === $error->getCode() ) {
				return new WP_Error( 'invalid', __( 'Notion 不接受这个密钥，请重新复制。', 'notion-to-wordpress' ), 'notion_api_key' );
			}
			if ( $error->is_inaccessible() ) {
				return new WP_Error( 'invalid', __( '找不到数据库。请在 Notion 中打开它，在“···”菜单的“连接”中选择你的集成。', 'notion-to-wordpress' ), 'database' );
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
		return null === $content ? new WP_Error( 'missing', __( '日志文件不存在。', 'notion-to-wordpress' ) ) : array( 'content' => $content );
	}

	/** @return array{message: string}|WP_Error */
	private function clear_logs() {
		return Logger::clear_logs()
			? array( 'message' => __( '日志已清除', 'notion-to-wordpress' ) )
			: new WP_Error( 'failed', __( '有日志文件无法删除。', 'notion-to-wordpress' ) );
	}

	/** @return array{message: string}|WP_Error */
	private function create_index() {
		return Database_Index_Manager::create_recommended_indexes()
			? array( 'message' => __( '索引已创建', 'notion-to-wordpress' ) )
			: new WP_Error( 'failed', __( '创建索引失败，数据库用户可能缺少 INDEX 权限。', 'notion-to-wordpress' ) );
	}

	/** @return array{message: string}|WP_Error */
	private function remove_index() {
		return Database_Index_Manager::drop_recommended_indexes()
			? array( 'message' => __( '索引已删除', 'notion-to-wordpress' ) )
			: new WP_Error( 'failed', __( '删除索引失败，数据库用户可能缺少 INDEX 权限。', 'notion-to-wordpress' ) );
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
			'request_failed'    => __( '请求失败，请检查网络后重试。', 'notion-to-wordpress' ),
			'session_expired'   => __( '登录状态已过期，请刷新页面。', 'notion-to-wordpress' ),
			'saved'             => __( '设置已保存', 'notion-to-wordpress' ),
			'unsaved'           => __( '有未保存的更改', 'notion-to-wordpress' ),
			'save_first'        => __( '请先保存设置，再开始同步。', 'notion-to-wordpress' ),
			'copied'            => __( '已复制', 'notion-to-wordpress' ),
			'copy_failed'       => __( '复制失败，请手动复制。', 'notion-to-wordpress' ),
			/* translators: %1$s: last characters of the saved key. */
			'key_saved'         => __( '已保存，尾号 %1$s', 'notion-to-wordpress' ),
			'key_removed'       => __( '保存后移除', 'notion-to-wordpress' ),
			'webhook_waiting'   => __( '等待 Notion 发送令牌…', 'notion-to-wordpress' ),
			'webhook_token'     => __( '已收到令牌。把它粘贴到 Notion 的验证窗口。', 'notion-to-wordpress' ),
			/* translators: %1$s: relative time, such as "3 minutes ago". */
			'webhook_connected' => __( '已连接，上次通知：%1$s', 'notion-to-wordpress' ),
			/* translators: 1: relative time, such as "3 minutes ago". 2: reason. */
			'webhook_refused'   => __( '%1$s拒绝了一次请求：%2$s', 'notion-to-wordpress' ),
			/* translators: %1$s: technical reason, such as "HTTP 403". */
			'webhook_obstacle'  => __( '网站自己也访问不到这个地址（%1$s）。请检查安全插件、防火墙或 CDN 是否拦截了 /wp-json/。', 'notion-to-wordpress' ),
			'log_empty'         => __( '（空）', 'notion-to-wordpress' ),
			'close'             => __( '关闭', 'notion-to-wordpress' ),
			// Dialogs.
			'full_title'        => __( '重新导入全部内容？', 'notion-to-wordpress' ),
			'full_text'         => __( '所有页面都会重新读取并更新，页面较多时需要较长时间。', 'notion-to-wordpress' ),
			'full_yes'          => __( '完全同步', 'notion-to-wordpress' ),
			'clear_title'       => __( '清除所有日志？', 'notion-to-wordpress' ),
			'clear_text'        => __( '此操作无法撤销。', 'notion-to-wordpress' ),
			'clear_yes'         => __( '清除', 'notion-to-wordpress' ),
			'reset_title'       => __( '重新接收令牌？', 'notion-to-wordpress' ),
			'reset_text'        => __( '当前令牌会失效。收到新令牌之前，不接收变更通知。', 'notion-to-wordpress' ),
			'reset_yes'         => __( '重新接收', 'notion-to-wordpress' ),
			// Status.
			'never'             => __( '从未', 'notion-to-wordpress' ),
			'off'               => __( '已关闭', 'notion-to-wordpress' ),
			'just_now'          => __( '刚刚', 'notion-to-wordpress' ),
			'soon'              => __( '即将', 'notion-to-wordpress' ),
			'status_ready'      => __( '准备就绪', 'notion-to-wordpress' ),
			'status_ready_text' => __( '开始同步，把 Notion 中的内容发布到这里。', 'notion-to-wordpress' ),
			'status_running'    => __( '正在同步', 'notion-to-wordpress' ),
			'status_completed'  => __( '内容已是最新', 'notion-to-wordpress' ),
			/* translators: %1$s: number of pages. */
			'status_errors'     => __( '%1$s 个页面未能同步', 'notion-to-wordpress' ),
			'status_aborted'    => __( '同步未能完成', 'notion-to-wordpress' ),
			'status_cancelled'  => __( '同步已停止', 'notion-to-wordpress' ),
			'status_retry'      => __( '下次同步时会自动重试。', 'notion-to-wordpress' ),
			'listing'           => __( '正在读取页面列表…', 'notion-to-wordpress' ),
			/* translators: 1: number of finished pages, 2: number of pages. */
			'progress'          => __( '第 %1$s 个页面，共 %2$s 个', 'notion-to-wordpress' ),
			/* translators: 1: number of the current database, 2: number of databases. */
			'database'          => __( '第 %1$s 个数据库，共 %2$s 个', 'notion-to-wordpress' ),
			'background'        => __( '可以离开此页面，同步会在后台继续。', 'notion-to-wordpress' ),
			'waiting'           => __( '连接中断，正在重试…', 'notion-to-wordpress' ),
			'cancelling'        => __( '正在停止…', 'notion-to-wordpress' ),
			// Results.
			'no_changes'        => __( '没有变化', 'notion-to-wordpress' ),
			/* translators: %1$s: number of pages. */
			'imported'          => __( '新增 %1$s', 'notion-to-wordpress' ),
			/* translators: %1$s: number of pages. */
			'updated'           => __( '更新 %1$s', 'notion-to-wordpress' ),
			/* translators: %1$s: number of pages. */
			'deleted'           => __( '移除 %1$s', 'notion-to-wordpress' ),
			/* translators: %1$s: number of pages. */
			'failed'            => __( '失败 %1$s', 'notion-to-wordpress' ),
			'aborted'           => __( '未能完成', 'notion-to-wordpress' ),
			'cancelled'         => __( '已停止', 'notion-to-wordpress' ),
			'trigger_manual'    => __( '手动同步', 'notion-to-wordpress' ),
			'trigger_cron'      => __( '定时同步', 'notion-to-wordpress' ),
			'trigger_webhook'   => __( '变更通知', 'notion-to-wordpress' ),
			'trigger_post'      => __( '单篇更新', 'notion-to-wordpress' ),
			'trigger_cli'       => __( '命令行', 'notion-to-wordpress' ),
			// Databases and properties.
			'checking'          => __( '正在连接…', 'notion-to-wordpress' ),
			/* translators: %1$s: number of properties. */
			'connected'         => __( '已连接，%1$s 个属性', 'notion-to-wordpress' ),
			'new_database'      => __( '新数据库', 'notion-to-wordpress' ),
			'reading'           => __( '正在读取属性…', 'notion-to-wordpress' ),
			'no_properties'     => __( '无法读取数据库的属性，请检查“连接”。', 'notion-to-wordpress' ),
			'no_match'          => __( '数据库中没有', 'notion-to-wordpress' ),
			'not_synced'        => __( '不同步', 'notion-to-wordpress' ),
		);
	}
}
