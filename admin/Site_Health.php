<?php
declare(strict_types=1);

namespace NTWP\Admin;

use NTWP\Core\Settings;
use NTWP\Handlers\Field_Writer;
use NTWP\Services\Database_Config;
use NTWP\Services\Sync_Manager;
use NTWP\Utils\Database_Index_Manager;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Reports problems under Tools → Site Health, and what the plugin does with data in the privacy guide. */
final class Site_Health {

	public static function register(): void {
		add_filter( 'site_status_tests', array( self::class, 'add_test' ) );
		add_filter( 'debug_information', array( self::class, 'add_debug_information' ) );
		add_action( 'admin_init', array( self::class, 'add_privacy_text' ) );
	}

	/**
	 * @param array<string, array<string, array<string, mixed>>> $tests
	 * @return array<string, array<string, array<string, mixed>>>
	 */
	public static function add_test( $tests ): array {
		if ( Settings::is_configured() ) {
			$tests['direct']['notion_to_wordpress'] = array(
				'label' => 'Notion to WordPress',
				'test'  => array( self::class, 'test' ),
			);
		}
		return $tests;
	}

	/** @return array<string, mixed> */
	public static function test(): array {
		$job      = Sync_Manager::status();
		$next_run = (int) wp_next_scheduled( Sync_Manager::CRON_HOOK );
		$label    = __( 'Notion 内容正常同步', 'notion-to-wordpress' );
		$text     = __( '上次同步没有出现问题。', 'notion-to-wordpress' );
		$status   = 'good';
		if ( $next_run > 0 && $next_run < time() - HOUR_IN_SECONDS ) {
			$label  = __( 'Notion 定时同步没有按时运行', 'notion-to-wordpress' );
			$text   = __( 'WordPress 的定时任务依赖网站访问。访问量较少，或设置了 DISABLE_WP_CRON 时，请让服务器定期请求 wp-cron.php。', 'notion-to-wordpress' );
			$status = 'recommended';
		} elseif ( $job['stats']['aborted'] + $job['stats']['failed'] > 0 ) {
			$label  = __( '有 Notion 内容未能同步', 'notion-to-wordpress' );
			$text   = implode( ' ', array_unique( array_column( array_slice( $job['stats']['errors'], 0, 5 ), 'message' ) ) );
			$status = 'recommended';
		}
		return array(
			'label'       => $label,
			'status'      => $status,
			'badge'       => array(
				'label' => 'Notion',
				'color' => 'blue',
			),
			'description' => '<p>' . esc_html( $text ) . '</p>',
			'actions'     => '<p><a href="' . esc_url( Settings_Page::url() ) . '">' . esc_html__( '打开 Notion to WordPress', 'notion-to-wordpress' ) . '</a></p>',
			'test'        => 'notion_to_wordpress',
		);
	}

	/**
	 * @param array<string, array<string, mixed>> $sections
	 * @return array<string, array<string, mixed>>
	 */
	public static function add_debug_information( $sections ): array {
		$settings = Settings::all();
		$values   = array(
			'version'     => array( __( '版本', 'notion-to-wordpress' ), NOTION_TO_WORDPRESS_VERSION ),
			'databases'   => array( __( 'Notion 数据库', 'notion-to-wordpress' ), (string) count( Database_Config::all() ) ),
			'schedule'    => array( __( '频率', 'notion-to-wordpress' ), (string) $settings['sync_schedule'] ),
			'last_sync'   => array( __( '上次同步', 'notion-to-wordpress' ), Sync_Manager::last_success() > 0 ? gmdate( 'c', Sync_Manager::last_success() ) : '-' ),
			'webhook'     => array( 'Webhook', $settings['webhook_enabled'] ? 'on' : 'off' ),
			'format'      => array( __( '保存格式', 'notion-to-wordpress' ), (string) $settings['output_format'] ),
			'concurrency' => array( __( '同时进行的请求', 'notion-to-wordpress' ), (string) $settings['concurrent_requests'] ),
			'index'       => array( __( '数据库索引', 'notion-to-wordpress' ), Database_Index_Manager::has_recommended_indexes() ? 'yes' : 'no' ),
			'seo'         => array( 'SEO', Field_Writer::seo_plugin()['name'] ?? '-' ),
		);

		$sections['notion-to-wordpress'] = array(
			'label'  => 'Notion to WordPress',
			'fields' => array_map(
				static fn( array $value ): array => array(
					'label' => $value[0],
					'value' => $value[1],
				),
				$values
			),
		);
		return $sections;
	}

	public static function add_privacy_text(): void {
		wp_add_privacy_policy_content(
			'Notion to WordPress',
			'<p>' . esc_html__( '本插件把网站所有者的 Notion 内容发布到本站，不收集访客数据，也不使用 Cookie。图片和附件保存在本站。文章中嵌入的第三方内容（例如视频）由对应的网站提供，适用它们自己的隐私政策。如果在设置中选择从 CDN 加载公式和图表，访客的浏览器会连接到该 CDN。', 'notion-to-wordpress' ) . '</p>'
		);
	}
}
