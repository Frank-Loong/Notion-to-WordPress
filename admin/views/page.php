<?php
declare(strict_types=1);

/**
 * Settings page: a sidebar, and one pane per topic in a single form.
 *
 * @var array<string, mixed> $settings
 */

use NTWP\Admin\Form;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$form  = new Form( $settings );
$panes = array(
	'overview'   => array( 'overview', 'blue', __( '概览', 'notion-to-wordpress' ), '' ),
	'connection' => array( 'link', 'graphite', __( '连接', 'notion-to-wordpress' ), __( '选择要发布的 Notion 数据库。', 'notion-to-wordpress' ) ),
	'sync'       => array( 'sync', 'green', __( '同步', 'notion-to-wordpress' ), __( '决定何时更新，以及 Notion 中的内容被删除后怎么办。', 'notion-to-wordpress' ) ),
	'mapping'    => array( 'fields', 'orange', __( '字段', 'notion-to-wordpress' ), __( '把 Notion 属性对应到 WordPress 的字段。', 'notion-to-wordpress' ) ),
	'content'    => array( 'document', 'indigo', __( '内容', 'notion-to-wordpress' ), __( '决定正文、内嵌数据库和公式的显示方式。', 'notion-to-wordpress' ) ),
	'advanced'   => array( 'sliders', 'gray', __( '高级', 'notion-to-wordpress' ), __( '性能、语言、日志和卸载。', 'notion-to-wordpress' ) ),
	'help'       => array( 'help', 'teal', __( '帮助', 'notion-to-wordpress' ), __( '常见问题和支持。', 'notion-to-wordpress' ) ),
);
?>
<div class="ntwp" id="ntwp-app" data-tab="overview">
	<?php Form::icon_sprite(); ?>
	<h1 class="screen-reader-text">Notion to WordPress</h1>

	<aside class="ntwp-sidebar">
		<div class="ntwp-brand">
			<svg viewBox="0 0 20 20" aria-hidden="true"><path d="M4.6 4.2h3.1l5 7.4V6.1l-1.5-.3V4.2h4.3v1.6l-1.2.3v9.7h-2.2L6.5 7.7v6.2l1.6.3v1.6H4.6v-1.6l.7-.3V6.1l-.7-.3Z"/></svg>
			<div>
				<strong>Notion to WordPress</strong>
				<span><?php echo esc_html( NOTION_TO_WORDPRESS_VERSION ); ?></span>
			</div>
		</div>
		<nav class="ntwp-tabs" role="tablist" aria-orientation="vertical" aria-label="<?php esc_attr_e( '插件设置', 'notion-to-wordpress' ); ?>">
			<?php foreach ( $panes as $pane => list( $icon, $color, $label ) ) : ?>
				<button type="button" class="ntwp-tab" role="tab" id="ntwp-tab-<?php echo esc_attr( $pane ); ?>" data-tab="<?php echo esc_attr( $pane ); ?>" aria-controls="ntwp-panel-<?php echo esc_attr( $pane ); ?>" aria-selected="<?php echo 'overview' === $pane ? 'true' : 'false'; ?>"<?php echo 'overview' === $pane ? '' : ' tabindex="-1"'; ?>>
					<span class="ntwp-tile is-<?php echo esc_attr( $color ); ?>"><?php Form::icon( $icon ); ?></span><span><?php echo esc_html( $label ); ?></span>
				</button>
			<?php endforeach; ?>
		</nav>
	</aside>

	<form class="ntwp-main" id="ntwp-settings" novalidate>
		<?php wp_nonce_field( 'notion_to_wordpress_options_update', 'notion_to_wordpress_options_nonce', false ); ?>
		<header class="ntwp-toolbar">
			<span class="ntwp-toolbar-title" id="ntwp-title" aria-hidden="true"></span>
			<span class="ntwp-save-status" id="ntwp-save-status" role="status"></span>
			<button type="submit" class="ntwp-button is-primary" id="ntwp-save" disabled><span><?php esc_html_e( '保存', 'notion-to-wordpress' ); ?></span></button>
		</header>

		<div class="ntwp-content">
			<hr class="wp-header-end">
			<?php foreach ( $panes as $pane => list( $icon, $color, $label, $description ) ) : ?>
				<div class="ntwp-panel<?php echo 'overview' === $pane ? ' is-active' : ''; ?>" role="tabpanel" tabindex="-1" id="ntwp-panel-<?php echo esc_attr( $pane ); ?>" aria-labelledby="ntwp-tab-<?php echo esc_attr( $pane ); ?>">
					<header class="ntwp-pane-header">
						<h2><?php echo esc_html( $label ); ?></h2>
						<?php if ( '' !== $description ) : ?>
							<p><?php echo esc_html( $description ); ?></p>
						<?php endif; ?>
					</header>
					<?php require __DIR__ . '/' . $pane . '.php'; ?>
				</div>
			<?php endforeach; ?>
		</div>
	</form>

	<dialog class="ntwp-dialog" id="ntwp-dialog" aria-labelledby="ntwp-dialog-title" aria-describedby="ntwp-dialog-text">
		<form method="dialog">
			<h2 id="ntwp-dialog-title"></h2>
			<p id="ntwp-dialog-text"></p>
			<div>
				<button class="ntwp-button" value=""><span><?php esc_html_e( '取消', 'notion-to-wordpress' ); ?></span></button>
				<button class="ntwp-button is-primary" value="yes" id="ntwp-dialog-yes"><span></span></button>
			</div>
		</form>
	</dialog>
</div>
