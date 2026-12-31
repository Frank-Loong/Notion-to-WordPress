<?php
declare(strict_types=1);

/**
 * Settings page.
 *
 * @var Notion_To_WordPress_Admin $this
 * @var array<string, mixed>      $options Settings including defaults.
 * @var array<string, mixed>      $state   See Notion_To_WordPress_Admin::state().
 */

use NTWP\Core\Logger;
use NTWP\Utils\Config_Simplifier;
use NTWP\Utils\Database_Index_Manager;
use NTWP\Utils\Helper;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$database_lines = array_map(
	static function ( $database ): string {
		$database = is_array( $database ) ? $database : array( 'id' => (string) $database );
		return ( ! empty( $database['name'] ) ? $database['name'] . '|' : '' ) . ( $database['id'] ?? '' );
	},
	(array) $options['notion_databases']
);
$pair_lines     = static fn( $pairs ): string => implode( "\n", array_map( static fn( $key, $value ): string => $key . '|' . $value, array_keys( (array) $pairs ), (array) $pairs ) );
$has_key        = '' !== (string) $options['notion_api_key'];
$mapping_fields = array(
	'title'          => array( __( '文章标题', 'notion-to-wordpress' ), __( '留空时使用 Notion 的标题属性。', 'notion-to-wordpress' ) ),
	'status'         => array( __( '状态', 'notion-to-wordpress' ), __( '“Published”“已发布”等值会发布文章，“Private”“私密”设为私密，其他值或留空保存为草稿。', 'notion-to-wordpress' ) ),
	'post_type'      => array( __( '文章类型', 'notion-to-wordpress' ), __( '例如 Post、Page 或自定义文章类型的名称。', 'notion-to-wordpress' ) ),
	'date'           => array( __( '发布日期', 'notion-to-wordpress' ), '' ),
	'excerpt'        => array( __( '摘要', 'notion-to-wordpress' ), '' ),
	'featured_image' => array( __( '特色图片', 'notion-to-wordpress' ), __( '文件或 URL 类型的属性。', 'notion-to-wordpress' ) ),
	'categories'     => array( __( '分类', 'notion-to-wordpress' ), '' ),
	'tags'           => array( __( '标签', 'notion-to-wordpress' ), '' ),
	'password'       => array( __( '访问密码', 'notion-to-wordpress' ), __( '有值时，访客需要输入密码才能阅读。', 'notion-to-wordpress' ) ),
);
$tabs           = array(
	'overview'   => array( 'dashboard', __( '概览', 'notion-to-wordpress' ) ),
	'connection' => array( 'admin-links', __( '连接与同步', 'notion-to-wordpress' ) ),
	'mapping'    => array( 'editor-table', __( '字段映射', 'notion-to-wordpress' ) ),
	'content'    => array( 'admin-appearance', __( '内容显示', 'notion-to-wordpress' ) ),
	'advanced'   => array( 'admin-tools', __( '高级与日志', 'notion-to-wordpress' ) ),
	'help'       => array( 'editor-help', __( '帮助', 'notion-to-wordpress' ) ),
);
?>
<div class="wrap ntwp" id="ntwp-app">
	<header class="ntwp-header">
		<img src="<?php echo esc_url( Helper::plugin_url( 'assets/icon.webp' ) ); ?>" width="92" height="44" alt="">
		<div>
			<h1>Notion to WordPress</h1>
			<p><?php esc_html_e( '在 Notion 写作，在 WordPress 发布。', 'notion-to-wordpress' ); ?></p>
		</div>
		<span class="ntwp-version">v<?php echo esc_html( NOTION_TO_WORDPRESS_VERSION ); ?></span>
	</header>
	<hr class="wp-header-end">
	<?php settings_errors( 'notion_wp_messages' ); ?>

	<div class="ntwp-layout">
		<nav class="ntwp-tabs" role="tablist" aria-orientation="vertical" aria-label="<?php esc_attr_e( '插件设置', 'notion-to-wordpress' ); ?>">
			<?php foreach ( $tabs as $tab => list( $icon, $label ) ) : ?>
				<button type="button" class="ntwp-tab" role="tab" id="ntwp-tab-<?php echo esc_attr( $tab ); ?>" data-tab="<?php echo esc_attr( $tab ); ?>" aria-controls="ntwp-panel-<?php echo esc_attr( $tab ); ?>" aria-selected="<?php echo 'overview' === $tab ? 'true' : 'false'; ?>"<?php echo 'overview' === $tab ? '' : ' tabindex="-1"'; ?>>
					<span class="dashicons dashicons-<?php echo esc_attr( $icon ); ?>" aria-hidden="true"></span><?php echo esc_html( $label ); ?>
				</button>
			<?php endforeach; ?>
		</nav>

		<form class="ntwp-main" id="ntwp-settings" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" novalidate>
			<input type="hidden" name="action" value="notion_to_wordpress_options">
			<?php wp_nonce_field( 'notion_to_wordpress_options_update', 'notion_to_wordpress_options_nonce' ); ?>

			<!-- Overview -->
			<section class="ntwp-panel is-active" role="tabpanel" tabindex="-1" id="ntwp-panel-overview" aria-labelledby="ntwp-tab-overview">
				<div class="ntwp-card ntwp-setup" id="ntwp-setup"<?php echo $state['configured'] ? ' hidden' : ''; ?>>
					<h2><?php esc_html_e( '三步开始同步', 'notion-to-wordpress' ); ?></h2>
					<ol class="ntwp-steps">
						<li><strong><?php esc_html_e( '创建 Notion 集成', 'notion-to-wordpress' ); ?></strong><span><?php esc_html_e( '在 Notion 的集成页面新建一个内部集成，复制它的密钥。', 'notion-to-wordpress' ); ?> <a href="https://www.notion.so/my-integrations" target="_blank" rel="noopener"><?php esc_html_e( '打开集成页面', 'notion-to-wordpress' ); ?></a></span></li>
						<li><strong><?php esc_html_e( '授权数据库', 'notion-to-wordpress' ); ?></strong><span><?php esc_html_e( '打开要发布的数据库，在“···”菜单的“连接”中添加该集成，然后复制数据库链接。', 'notion-to-wordpress' ); ?></span></li>
						<li><strong><?php esc_html_e( '填写并同步', 'notion-to-wordpress' ); ?></strong><span><?php esc_html_e( '把密钥和链接填到“连接与同步”，保存后回到这里开始同步。', 'notion-to-wordpress' ); ?></span></li>
					</ol>
					<button type="button" class="button button-primary button-hero" data-goto="connection"><?php esc_html_e( '填写连接信息', 'notion-to-wordpress' ); ?></button>
				</div>

				<div class="ntwp-card" id="ntwp-sync"<?php echo $state['configured'] ? '' : ' hidden'; ?>>
					<div class="ntwp-sync-head">
						<div>
							<h2><?php esc_html_e( '同步', 'notion-to-wordpress' ); ?></h2>
							<p class="ntwp-help"><?php esc_html_e( '智能同步只处理有变化的页面；完全同步会重新导入所有页面。', 'notion-to-wordpress' ); ?></p>
						</div>
						<div class="ntwp-actions">
							<button type="button" class="button button-primary button-large" id="ntwp-sync-smart"><span class="dashicons dashicons-update" aria-hidden="true"></span><?php esc_html_e( '智能同步', 'notion-to-wordpress' ); ?></button>
							<button type="button" class="button button-large" id="ntwp-sync-full"><?php esc_html_e( '完全同步', 'notion-to-wordpress' ); ?></button>
							<button type="button" class="button button-large" id="ntwp-sync-cancel" hidden><?php esc_html_e( '停止', 'notion-to-wordpress' ); ?></button>
						</div>
					</div>
					<div class="ntwp-progress" id="ntwp-progress" hidden>
						<progress id="ntwp-progress-bar" aria-labelledby="ntwp-progress-text"></progress>
						<p><span id="ntwp-progress-text"></span><span id="ntwp-progress-detail"></span></p>
						<p class="ntwp-help"><?php esc_html_e( '可以离开此页面，同步会在后台继续。', 'notion-to-wordpress' ); ?></p>
					</div>
					<div class="ntwp-result" id="ntwp-result" role="status" hidden>
						<p><strong id="ntwp-result-title"></strong> <time id="ntwp-result-time"></time></p>
						<p id="ntwp-result-text"></p>
						<details id="ntwp-result-errors" hidden>
							<summary><?php esc_html_e( '查看失败原因', 'notion-to-wordpress' ); ?></summary>
							<ul></ul>
						</details>
					</div>
				</div>

				<div class="notice notice-warning inline ntwp-notice" id="ntwp-schedule-late"<?php echo $state['schedule_late'] ? '' : ' hidden'; ?>>
					<p><strong><?php esc_html_e( '定时任务没有按时运行。', 'notion-to-wordpress' ); ?></strong> <?php esc_html_e( 'WordPress 的定时任务依赖网站访问。访问量较少或设置了 DISABLE_WP_CRON 时，请让服务器每 5 分钟请求一次以下地址：', 'notion-to-wordpress' ); ?></p>
					<p><code><?php echo esc_html( site_url( 'wp-cron.php?doing_wp_cron' ) ); ?></code></p>
				</div>

				<dl class="ntwp-stats">
					<?php
					$cards = array(
						'published' => array( __( '已发布', 'notion-to-wordpress' ), (string) $state['published'] ),
						'imported'  => array( __( '已同步的内容', 'notion-to-wordpress' ), (string) $state['imported'] ),
						'last_sync' => array( __( '上次同步', 'notion-to-wordpress' ), $state['last_sync'] ),
						'next_run'  => array( __( '下次定时同步', 'notion-to-wordpress' ), $state['next_run'] ),
					);
					foreach ( $cards as $key => list( $label, $value ) ) :
						?>
						<div class="ntwp-card"><dt><?php echo esc_html( $label ); ?></dt><dd data-stat="<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $value ); ?></dd></div>
					<?php endforeach; ?>
				</dl>
			</section>

			<!-- Connection -->
			<section class="ntwp-panel" role="tabpanel" tabindex="-1" id="ntwp-panel-connection" aria-labelledby="ntwp-tab-connection">
				<div class="ntwp-card">
					<h2><?php esc_html_e( '连接 Notion', 'notion-to-wordpress' ); ?></h2>
					<div class="ntwp-field">
						<label for="notion_to_wordpress_api_key"><?php esc_html_e( 'API 密钥', 'notion-to-wordpress' ); ?></label>
						<div class="ntwp-input-group">
							<?php /* translators: %s: last characters of the saved key. */ ?>
							<input type="password" id="notion_to_wordpress_api_key" name="notion_to_wordpress_api_key" autocomplete="off" spellcheck="false" placeholder="<?php echo esc_attr( $has_key ? sprintf( __( '已保存（尾号 %s），输入新密钥可替换', 'notion-to-wordpress' ), substr( (string) $options['notion_api_key'], -4 ) ) : 'ntn_…' ); ?>">
							<button type="button" class="button ntwp-icon-button" id="ntwp-toggle-key" aria-pressed="false" aria-label="<?php esc_attr_e( '显示密钥', 'notion-to-wordpress' ); ?>"><span class="dashicons dashicons-visibility" aria-hidden="true"></span></button>
						</div>
						<p class="ntwp-help"><?php esc_html_e( '来自 Notion 的内部集成。', 'notion-to-wordpress' ); ?> <a href="https://www.notion.so/my-integrations" target="_blank" rel="noopener"><?php esc_html_e( '获取密钥', 'notion-to-wordpress' ); ?></a></p>
						<?php
						if ( $has_key ) {
							$this->checkbox( 'clear_api_key', false, __( '删除已保存的密钥', 'notion-to-wordpress' ) );
						}
						?>
					</div>
					<div class="ntwp-field">
						<label for="notion_to_wordpress_database_id"><?php esc_html_e( '数据库', 'notion-to-wordpress' ); ?></label>
						<div class="ntwp-input-group">
							<input type="text" id="notion_to_wordpress_database_id" name="notion_to_wordpress_database_id" value="<?php echo esc_attr( (string) $options['notion_database_id'] ); ?>" spellcheck="false" placeholder="https://www.notion.so/…">
							<button type="button" class="button" id="ntwp-test"><?php esc_html_e( '测试连接', 'notion-to-wordpress' ); ?></button>
						</div>
						<p class="ntwp-help"><?php esc_html_e( '直接粘贴数据库链接，或填写 32 位 ID。数据库需要先在 Notion 中授权给该集成。', 'notion-to-wordpress' ); ?></p>
					</div>
					<div class="ntwp-field">
						<label for="additional_databases"><?php esc_html_e( '更多数据库（可选）', 'notion-to-wordpress' ); ?></label>
						<textarea id="additional_databases" name="additional_databases" rows="3" spellcheck="false" placeholder="<?php esc_attr_e( '每行一个：链接、ID，或“名称|链接”', 'notion-to-wordpress' ); ?>"><?php echo esc_textarea( implode( "\n", $database_lines ) ); ?></textarea>
					</div>
				</div>

				<div class="ntwp-card">
					<h2><?php esc_html_e( '自动同步', 'notion-to-wordpress' ); ?></h2>
					<div class="ntwp-field">
						<label for="sync_schedule"><?php esc_html_e( '频率', 'notion-to-wordpress' ); ?></label>
						<?php $this->select( 'sync_schedule', $this->schedules(), (string) $options['sync_schedule'] ); ?>
					</div>
					<?php
					$this->checkbox( 'cron_incremental_sync', ! empty( $options['cron_incremental_sync'] ), __( '只处理有变化的页面', 'notion-to-wordpress' ), __( '建议保持开启。关闭后，每次定时同步都会检查所有页面。', 'notion-to-wordpress' ) );
					$this->checkbox( 'cron_check_deletions', ! empty( $options['cron_check_deletions'] ), __( '同步删除', 'notion-to-wordpress' ), __( '仅在 Notion 确认页面已进入回收站时处理。读取失败或取消授权不会影响已发布的文章。', 'notion-to-wordpress' ) );
					?>
					<div class="ntwp-field">
						<label for="deletion_action"><?php esc_html_e( 'Notion 页面删除后', 'notion-to-wordpress' ); ?></label>
						<?php $this->select( 'deletion_action', array( 'trash' => __( '把文章移入回收站', 'notion-to-wordpress' ), 'draft' => __( '把文章改为草稿', 'notion-to-wordpress' ) ), (string) $options['deletion_action'] ); ?>
						<p class="ntwp-help"><?php esc_html_e( '在 Notion 中恢复页面后，文章也会自动恢复。', 'notion-to-wordpress' ); ?></p>
					</div>
				</div>

				<div class="ntwp-card">
					<h2><?php esc_html_e( '即时更新（Webhook）', 'notion-to-wordpress' ); ?></h2>
					<?php $this->checkbox( 'webhook_enabled', ! empty( $options['webhook_enabled'] ), __( '接收 Notion 的变更通知', 'notion-to-wordpress' ), __( '页面变化后很快更新，不必等待下一次定时同步。网站需要能从互联网访问。', 'notion-to-wordpress' ) ); ?>
					<div id="ntwp-webhook" class="ntwp-subsection"<?php echo empty( $options['webhook_enabled'] ) ? ' hidden' : ''; ?>>
						<div class="ntwp-field">
							<label for="webhook_url"><?php esc_html_e( '1. 保存设置后，把此地址添加到 Notion 集成的 Webhook', 'notion-to-wordpress' ); ?></label>
							<div class="ntwp-input-group">
								<input type="text" id="webhook_url" value="<?php echo esc_url( $this->webhook_url( (string) $options['webhook_token'] ) ); ?>" readonly>
								<button type="button" class="button" data-copy="webhook_url"><?php esc_html_e( '复制', 'notion-to-wordpress' ); ?></button>
							</div>
						</div>
						<div class="ntwp-field">
							<label for="verification_token"><?php esc_html_e( '2. 把收到的验证令牌填回 Notion', 'notion-to-wordpress' ); ?></label>
							<div class="ntwp-input-group">
								<input type="text" id="verification_token" value="<?php echo esc_attr( (string) ( $options['webhook_verify_token'] ?? '' ) ); ?>" readonly placeholder="<?php esc_attr_e( '等待 Notion 发送…', 'notion-to-wordpress' ); ?>">
								<button type="button" class="button" id="ntwp-refresh-token"><?php esc_html_e( '刷新', 'notion-to-wordpress' ); ?></button>
								<button type="button" class="button" data-copy="verification_token"><?php esc_html_e( '复制', 'notion-to-wordpress' ); ?></button>
								<button type="button" class="button" id="ntwp-reset-token"><?php esc_html_e( '重新接收', 'notion-to-wordpress' ); ?></button>
							</div>
						</div>
						<?php
						$this->checkbox( 'webhook_signature_verification', ! empty( $options['webhook_signature_verification'] ), __( '验证签名（推荐）', 'notion-to-wordpress' ), __( '只接受确实来自 Notion 的通知。需要先完成上面的令牌验证。', 'notion-to-wordpress' ) );
						$this->checkbox( 'webhook_incremental_sync', ! empty( $options['webhook_incremental_sync'] ), __( '数据库变化时，只处理有变化的页面', 'notion-to-wordpress' ) );
						$this->checkbox( 'webhook_check_deletions', ! empty( $options['webhook_check_deletions'] ), __( '数据库变化时，同步删除', 'notion-to-wordpress' ) );
						?>
						<div class="ntwp-field">
							<label for="webhook_ip_whitelist"><?php esc_html_e( '允许的 IP（可选）', 'notion-to-wordpress' ); ?></label>
							<input type="text" id="webhook_ip_whitelist" name="webhook_ip_whitelist" value="<?php echo esc_attr( (string) $options['webhook_ip_whitelist'] ); ?>" placeholder="203.0.113.10, 198.51.100.0/24">
							<p class="ntwp-help"><?php esc_html_e( '留空表示不限制。网站位于反向代理之后时，此处看到的是代理的 IP。', 'notion-to-wordpress' ); ?></p>
						</div>
					</div>
				</div>
			</section>

			<!-- Mapping -->
			<section class="ntwp-panel" role="tabpanel" tabindex="-1" id="ntwp-panel-mapping" aria-labelledby="ntwp-tab-mapping">
				<div class="ntwp-card">
					<h2><?php esc_html_e( '字段映射', 'notion-to-wordpress' ); ?></h2>
					<p class="ntwp-help"><?php esc_html_e( '填写 Notion 数据库中的属性名称。多个备选名称用英文逗号分隔，使用第一个存在的属性；留空表示不同步该字段，由 WordPress 管理。', 'notion-to-wordpress' ); ?></p>
					<div class="ntwp-field">
						<label for="field_template"><?php esc_html_e( '模板', 'notion-to-wordpress' ); ?></label>
						<?php $this->select( 'field_template', Config_Simplifier::get_available_field_templates(), (string) $options['field_template'] ); ?>
					</div>
					<div class="ntwp-mapping">
						<?php foreach ( $mapping_fields as $key => list( $label, $help ) ) : ?>
							<div class="ntwp-field">
								<label for="mapping_<?php echo esc_attr( $key ); ?>"><?php echo esc_html( $label ); ?></label>
								<input type="text" id="mapping_<?php echo esc_attr( $key ); ?>" name="field_mapping[<?php echo esc_attr( $key ); ?>]" data-mapping="<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( (string) ( $options['field_mapping'][ $key ] ?? '' ) ); ?>">
								<?php if ( '' !== $help ) : ?>
									<p class="ntwp-help"><?php echo esc_html( $help ); ?></p>
								<?php endif; ?>
							</div>
						<?php endforeach; ?>
					</div>
				</div>

				<div class="ntwp-card">
					<h2><?php esc_html_e( '自定义字段', 'notion-to-wordpress' ); ?></h2>
					<p class="ntwp-help"><?php esc_html_e( '把其他 Notion 属性保存到 WordPress 自定义字段，供主题或其他插件使用。', 'notion-to-wordpress' ); ?></p>
					<div id="ntwp-custom-fields">
						<?php
						foreach ( array_values( (array) $options['custom_field_mappings'] ) as $index => $mapping ) {
							$this->custom_field_row( (string) $index, (array) $mapping );
						}
						?>
					</div>
					<template id="ntwp-custom-field-template"><?php $this->custom_field_row( '__index__', array() ); ?></template>
					<button type="button" class="button" id="ntwp-add-field"><span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span><?php esc_html_e( '添加字段', 'notion-to-wordpress' ); ?></button>
				</div>
			</section>

			<!-- Content -->
			<section class="ntwp-panel" role="tabpanel" tabindex="-1" id="ntwp-panel-content" aria-labelledby="ntwp-tab-content">
				<div class="ntwp-card">
					<h2><?php esc_html_e( '正文', 'notion-to-wordpress' ); ?></h2>
					<div class="ntwp-field">
						<label for="output_format"><?php esc_html_e( '保存格式', 'notion-to-wordpress' ); ?></label>
						<?php $this->select( 'output_format', array( 'classic' => __( 'HTML（推荐）', 'notion-to-wordpress' ), 'gutenberg' => __( '区块编辑器的区块', 'notion-to-wordpress' ) ), (string) $options['output_format'] ); ?>
						<p class="ntwp-help"><?php esc_html_e( '两种格式在前台显示相同。Notion 是内容来源，下次同步会覆盖在 WordPress 中对正文的修改。', 'notion-to-wordpress' ); ?></p>
					</div>
					<div class="ntwp-field">
						<label for="iframe_whitelist"><?php esc_html_e( '允许嵌入的网站', 'notion-to-wordpress' ); ?></label>
						<textarea id="iframe_whitelist" name="iframe_whitelist" rows="3" spellcheck="false"><?php echo esc_textarea( (string) $options['iframe_whitelist'] ); ?></textarea>
						<p class="ntwp-help"><?php esc_html_e( '用英文逗号分隔域名。其他网站显示为链接卡片。填写 * 允许所有网站（不推荐）。', 'notion-to-wordpress' ); ?></p>
					</div>
				</div>

				<div class="ntwp-card">
					<h2><?php esc_html_e( '内嵌数据库', 'notion-to-wordpress' ); ?></h2>
					<div class="ntwp-field">
						<label for="embedded_database_view"><?php esc_html_e( '默认视图', 'notion-to-wordpress' ); ?></label>
						<?php
						$this->select(
							'embedded_database_view',
							array(
								'auto'    => __( '跟随 Notion 的视图', 'notion-to-wordpress' ),
								'table'   => __( '表格', 'notion-to-wordpress' ),
								'gallery' => __( '画廊', 'notion-to-wordpress' ),
								'list'    => __( '列表', 'notion-to-wordpress' ),
								'board'   => __( '看板', 'notion-to-wordpress' ),
							),
							(string) $options['embedded_database_view']
						);
						?>
						<p class="ntwp-help"><?php esc_html_e( '更改后，下次同步会更新已有文章。', 'notion-to-wordpress' ); ?></p>
					</div>
					<details>
						<summary><?php esc_html_e( '为单个数据库指定视图', 'notion-to-wordpress' ); ?></summary>
						<div class="ntwp-field">
							<label for="embedded_database_views"><?php esc_html_e( '显示方式', 'notion-to-wordpress' ); ?></label>
							<textarea id="embedded_database_views" name="embedded_database_views" rows="3" spellcheck="false" placeholder="<?php esc_attr_e( '数据库ID|画廊', 'notion-to-wordpress' ); ?>"><?php echo esc_textarea( $pair_lines( $options['embedded_database_views'] ?? array() ) ); ?></textarea>
							<p class="ntwp-help"><?php esc_html_e( '每行一项：数据库ID|表格、画廊、列表或看板。', 'notion-to-wordpress' ); ?></p>
						</div>
						<div class="ntwp-field">
							<label for="embedded_database_view_ids"><?php esc_html_e( '来源视图', 'notion-to-wordpress' ); ?></label>
							<textarea id="embedded_database_view_ids" name="embedded_database_view_ids" rows="3" spellcheck="false" placeholder="<?php esc_attr_e( '数据库ID|视图ID', 'notion-to-wordpress' ); ?>"><?php echo esc_textarea( $pair_lines( $options['embedded_database_view_ids'] ?? array() ) ); ?></textarea>
							<p class="ntwp-help"><?php esc_html_e( '视图 ID 是 Notion 视图链接中 v= 后面的值，决定筛选、排序和显示哪些属性。留空使用第一个视图。', 'notion-to-wordpress' ); ?></p>
						</div>
					</details>
				</div>

				<div class="ntwp-card">
					<h2><?php esc_html_e( '公式和图表', 'notion-to-wordpress' ); ?></h2>
					<p class="ntwp-help"><?php esc_html_e( 'KaTeX 和 Mermaid 只在包含公式或图表的页面加载，默认来自本站。', 'notion-to-wordpress' ); ?></p>
					<?php $this->checkbox( 'enable_cdn', ! empty( $options['enable_cdn'] ), __( '从 CDN 加载', 'notion-to-wordpress' ), __( 'CDN 无法访问时自动改用本站的文件。', 'notion-to-wordpress' ) ); ?>
					<div id="ntwp-cdn" class="ntwp-subsection"<?php echo empty( $options['enable_cdn'] ) ? ' hidden' : ''; ?>>
						<div class="ntwp-field">
							<label for="cdn_provider"><?php esc_html_e( 'CDN', 'notion-to-wordpress' ); ?></label>
							<?php $this->select( 'cdn_provider', array( 'jsdelivr' => 'jsDelivr', 'unpkg' => 'UNPKG', 'cdnjs' => 'cdnjs', 'custom' => __( '自定义', 'notion-to-wordpress' ) ), (string) ( $options['cdn_provider'] ?? 'jsdelivr' ) ); ?>
						</div>
						<div class="ntwp-field" id="ntwp-custom-cdn"<?php echo 'custom' === ( $options['cdn_provider'] ?? '' ) ? '' : ' hidden'; ?>>
							<label for="custom_cdn_url"><?php esc_html_e( '地址', 'notion-to-wordpress' ); ?></label>
							<input type="url" id="custom_cdn_url" name="custom_cdn_url" value="<?php echo esc_attr( (string) ( $options['custom_cdn_url'] ?? '' ) ); ?>" placeholder="https://cdn.example.com">
							<p class="ntwp-help"><?php esc_html_e( '与 jsDelivr 使用相同路径的镜像。', 'notion-to-wordpress' ); ?></p>
						</div>
					</div>
				</div>
			</section>

			<!-- Advanced -->
			<section class="ntwp-panel" role="tabpanel" tabindex="-1" id="ntwp-panel-advanced" aria-labelledby="ntwp-tab-advanced">
				<div class="ntwp-card">
					<h2><?php esc_html_e( '运行', 'notion-to-wordpress' ); ?></h2>
					<div class="ntwp-field">
						<label for="concurrent_requests"><?php esc_html_e( '同时进行的请求数', 'notion-to-wordpress' ); ?></label>
						<input type="number" id="concurrent_requests" name="concurrent_requests" min="1" max="10" value="<?php echo esc_attr( (string) $options['concurrent_requests'] ); ?>">
						<p class="ntwp-help"><?php esc_html_e( '1–10，默认 5。遇到 Notion 限流时会自动降低。', 'notion-to-wordpress' ); ?></p>
					</div>
					<div class="ntwp-field">
						<label for="plugin_language"><?php esc_html_e( '插件语言', 'notion-to-wordpress' ); ?></label>
						<?php $this->select( 'plugin_language', array( 'auto' => __( '跟随 WordPress', 'notion-to-wordpress' ), 'zh_CN' => '简体中文', 'en_US' => 'English' ), (string) $options['plugin_language'] ); ?>
					</div>
					<div class="ntwp-field">
						<span class="ntwp-label"><?php esc_html_e( '数据库索引', 'notion-to-wordpress' ); ?></span>
						<?php $has_index = Database_Index_Manager::has_recommended_indexes(); ?>
						<div>
							<button type="button" class="button" id="ntwp-create-index"<?php echo $has_index ? ' hidden' : ''; ?>><?php esc_html_e( '创建索引', 'notion-to-wordpress' ); ?></button>
							<button type="button" class="button" id="ntwp-remove-index"<?php echo $has_index ? '' : ' hidden'; ?>><?php esc_html_e( '删除索引', 'notion-to-wordpress' ); ?></button>
						</div>
						<p class="ntwp-help"><?php esc_html_e( '可选。文章有数万篇时，可以更快地找到 Notion 页面对应的文章。', 'notion-to-wordpress' ); ?></p>
					</div>
				</div>

				<div class="ntwp-card" id="debug">
					<h2><?php esc_html_e( '日志', 'notion-to-wordpress' ); ?></h2>
					<div class="ntwp-field">
						<label for="debug_level"><?php esc_html_e( '记录内容', 'notion-to-wordpress' ); ?></label>
						<?php
						$this->select(
							'debug_level',
							array(
								(string) Logger::DEBUG_LEVEL_NONE    => __( '不记录', 'notion-to-wordpress' ),
								(string) Logger::DEBUG_LEVEL_ERROR   => __( '错误（推荐）', 'notion-to-wordpress' ),
								(string) Logger::DEBUG_LEVEL_WARNING => __( '警告和错误', 'notion-to-wordpress' ),
								(string) Logger::DEBUG_LEVEL_INFO    => __( '每次同步的结果、警告和错误', 'notion-to-wordpress' ),
								(string) Logger::DEBUG_LEVEL_DEBUG   => __( '全部（排查问题时使用）', 'notion-to-wordpress' ),
							),
							(string) $options['debug_level']
						);
						?>
					</div>
					<div class="ntwp-field">
						<label for="log_retention_days"><?php esc_html_e( '保留时间', 'notion-to-wordpress' ); ?></label>
						<?php
						$this->select(
							'log_retention_days',
							array(
								'7'  => __( '7 天', 'notion-to-wordpress' ),
								'14' => __( '14 天', 'notion-to-wordpress' ),
								'30' => __( '30 天', 'notion-to-wordpress' ),
								'60' => __( '60 天', 'notion-to-wordpress' ),
								'0'  => __( '不自动删除', 'notion-to-wordpress' ),
							),
							(string) $options['log_retention_days']
						);
						?>
					</div>
					<?php $log_files = Logger::get_log_files(); ?>
					<div class="ntwp-field"<?php echo $log_files ? '' : ' hidden'; ?> id="ntwp-logs">
						<label for="ntwp-log-file"><?php esc_html_e( '日志文件', 'notion-to-wordpress' ); ?></label>
						<div class="ntwp-input-group">
							<select id="ntwp-log-file">
								<?php foreach ( $log_files as $file ) : ?>
									<option value="<?php echo esc_attr( $file ); ?>"><?php echo esc_html( $file ); ?></option>
								<?php endforeach; ?>
							</select>
							<button type="button" class="button" id="ntwp-view-log"><?php esc_html_e( '查看', 'notion-to-wordpress' ); ?></button>
							<button type="button" class="button" id="ntwp-clear-logs"><?php esc_html_e( '全部清除', 'notion-to-wordpress' ); ?></button>
						</div>
						<pre class="ntwp-log" id="ntwp-log" tabindex="0" hidden></pre>
					</div>
				</div>

				<div class="ntwp-card ntwp-danger">
					<h2><?php esc_html_e( '卸载', 'notion-to-wordpress' ); ?></h2>
					<?php $this->checkbox( 'delete_on_uninstall', ! empty( $options['delete_on_uninstall'] ), __( '删除插件时，永久删除所有同步的文章、页面和附件', 'notion-to-wordpress' ), __( '默认保留内容，重新安装后可以继续同步。此操作无法撤销。', 'notion-to-wordpress' ) ); ?>
				</div>
			</section>

			<!-- Help -->
			<section class="ntwp-panel" role="tabpanel" tabindex="-1" id="ntwp-panel-help" aria-labelledby="ntwp-tab-help">
				<div class="ntwp-card">
					<h2><?php esc_html_e( '常见问题', 'notion-to-wordpress' ); ?></h2>
					<details>
						<summary><?php esc_html_e( '页面没有出现在 WordPress 中', 'notion-to-wordpress' ); ?></summary>
						<p><?php esc_html_e( '先点击“测试连接”。如果连接成功，请检查状态属性：值为“Published”或“已发布”的页面才会公开，其他页面保存为草稿。导入失败的页面及原因显示在“概览”中。', 'notion-to-wordpress' ); ?></p>
					</details>
					<details>
						<summary><?php esc_html_e( '在 WordPress 中修改文章会怎样', 'notion-to-wordpress' ); ?></summary>
						<p><?php esc_html_e( 'Notion 是唯一的内容来源，下次更新会覆盖正文和已映射的字段。作者、评论，以及没有映射的字段会保留。', 'notion-to-wordpress' ); ?></p>
					</details>
					<details>
						<summary><?php esc_html_e( '哪些操作会移除文章', 'notion-to-wordpress' ); ?></summary>
						<p><?php esc_html_e( '只有 Notion 明确返回“页面已在回收站”时，文章才会移入 WordPress 回收站。网络故障、限流或取消授权都会保留文章。给文章添加自定义字段 _notion_protect_from_deletion，值为 yes，可以避免它被移除。', 'notion-to-wordpress' ); ?></p>
					</details>
					<details>
						<summary><?php esc_html_e( '子页面和页面之间的链接', 'notion-to-wordpress' ); ?></summary>
						<p><?php esc_html_e( '子页面会作为独立页面发布，并保留上下级关系。指向已同步页面的链接会自动改为本站链接；其他 Notion 页面仍链接到 Notion。', 'notion-to-wordpress' ); ?></p>
					</details>
					<details>
						<summary><?php esc_html_e( '图片和附件保存在哪里', 'notion-to-wordpress' ); ?></summary>
						<p><?php esc_html_e( '保存在 WordPress 媒体库，每个文件只保存一次，最大 50 MB。Notion 的文件链接约一小时后失效，所以不会直接使用。', 'notion-to-wordpress' ); ?></p>
					</details>
				</div>
				<div class="ntwp-card">
					<h2><?php esc_html_e( '支持', 'notion-to-wordpress' ); ?></h2>
					<p><a href="https://github.com/Frank-Loong/Notion-to-WordPress" target="_blank" rel="noopener"><?php esc_html_e( '文档与源代码', 'notion-to-wordpress' ); ?></a> · <a href="https://github.com/Frank-Loong/Notion-to-WordPress/issues" target="_blank" rel="noopener"><?php esc_html_e( '报告问题', 'notion-to-wordpress' ); ?></a></p>
				</div>
				<div class="ntwp-card ntwp-author">
					<img src="<?php echo esc_url( Helper::plugin_url( 'assets/avatar.webp' ) ); ?>" width="72" height="72" loading="lazy" alt="">
					<div>
						<h2>Frank-Loong</h2>
						<p><?php esc_html_e( '科技爱好者 & AI玩家', 'notion-to-wordpress' ); ?></p>
						<p><a href="https://frankloong.com" target="_blank" rel="noopener"><?php esc_html_e( '个人网站', 'notion-to-wordpress' ); ?></a> · <a href="mailto:frankloong@qq.com"><?php esc_html_e( '联系邮箱', 'notion-to-wordpress' ); ?></a></p>
						<p class="ntwp-help"><?php esc_html_e( '开发时参考了这些开源项目：', 'notion-to-wordpress' ); ?> <a href="https://github.com/tangly1024/NotionNext" target="_blank" rel="noopener">NotionNext</a>, <a href="https://github.com/LetTTGACO/elog" target="_blank" rel="noopener">Elog</a>, <a href="https://github.com/pchang78/notion-content" target="_blank" rel="noopener">notion-content</a></p>
						<p class="ntwp-help"><?php esc_html_e( '许可证：GPL-3.0-or-later', 'notion-to-wordpress' ); ?></p>
					</div>
				</div>
			</section>

			<div class="ntwp-savebar">
				<button type="submit" class="button button-primary button-large" id="ntwp-save"><?php esc_html_e( '保存设置', 'notion-to-wordpress' ); ?></button>
				<span id="ntwp-save-status" role="status"></span>
			</div>
		</form>
	</div>
</div>
