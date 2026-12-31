<?php
declare(strict_types=1);

/**
 * Settings page: a sidebar, and one pane per topic in a single form.
 *
 * @var array<string, mixed> $settings
 */

use NTWP\Admin\Form;
use NTWP\Utils\Helper;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$form  = new Form( $settings );
$panes = array(
	'overview'   => array( 'overview', 'blue', __( 'Overview', 'notion-to-wordpress' ), '' ),
	'connection' => array( 'link', 'graphite', __( 'Connection', 'notion-to-wordpress' ), __( 'Choose the Notion databases to publish.', 'notion-to-wordpress' ) ),
	'sync'       => array( 'sync', 'green', __( 'Sync', 'notion-to-wordpress' ), __( 'When to update, and what happens when something is deleted in Notion.', 'notion-to-wordpress' ) ),
	'mapping'    => array( 'fields', 'orange', __( 'Fields', 'notion-to-wordpress' ), __( 'Which Notion property fills which WordPress field.', 'notion-to-wordpress' ) ),
	'content'    => array( 'document', 'indigo', __( 'Content', 'notion-to-wordpress' ), __( 'How text, inline databases and formulas are shown.', 'notion-to-wordpress' ) ),
	'advanced'   => array( 'sliders', 'gray', __( 'Advanced', 'notion-to-wordpress' ), __( 'Performance, language, logs and uninstalling.', 'notion-to-wordpress' ) ),
	'help'       => array( 'help', 'teal', __( 'Help', 'notion-to-wordpress' ), __( 'Common questions and support.', 'notion-to-wordpress' ) ),
);
?>
<div class="ntwp" id="ntwp-app" data-tab="overview">
	<?php Form::icon_sprite(); ?>
	<h1 class="screen-reader-text">Foldship</h1>

	<aside class="ntwp-sidebar">
		<div class="ntwp-brand">
			<img src="<?php echo esc_url( Helper::plugin_url( 'assets/icon.svg' ) ); ?>" width="36" height="36" alt="">
			<div>
				<strong>Foldship</strong>
				<span><?php echo esc_html( NOTION_TO_WORDPRESS_VERSION ); ?></span>
			</div>
		</div>
		<nav class="ntwp-tabs" role="tablist" aria-orientation="vertical" aria-label="<?php esc_attr_e( 'Plugin settings', 'notion-to-wordpress' ); ?>">
			<?php foreach ( $panes as $pane => list( $icon, $color, $label ) ) : ?>
				<button type="button" class="ntwp-tab" role="tab" id="ntwp-tab-<?php echo esc_attr( $pane ); ?>" data-tab="<?php echo esc_attr( $pane ); ?>" aria-controls="ntwp-panel-<?php echo esc_attr( $pane ); ?>" aria-selected="<?php echo 'overview' === $pane ? 'true' : 'false'; ?>"<?php echo 'overview' === $pane ? '' : ' tabindex="-1"'; ?>>
					<span class="ntwp-tile is-<?php echo esc_attr( $color ); ?>"><?php Form::icon( $icon ); ?></span><span><?php echo esc_html( $label ); ?></span>
				</button>
			<?php endforeach; ?>
		</nav>
	</aside>

	<form class="ntwp-main" id="ntwp-settings" novalidate>
		<?php wp_nonce_field( 'notion_to_wordpress_options_update', 'notion_to_wordpress_options_nonce', false ); ?>
		<div class="ntwp-toolbar">
			<span class="ntwp-toolbar-title" id="ntwp-title" aria-hidden="true"></span>
			<span class="ntwp-save-status" id="ntwp-save-status" role="status"></span>
			<button type="submit" class="ntwp-button is-primary" id="ntwp-save" disabled><span><?php esc_html_e( 'Save', 'notion-to-wordpress' ); ?></span></button>
		</div>

		<div class="ntwp-content">
			<hr class="wp-header-end">
			<?php foreach ( $panes as $pane => list( $icon, $color, $label, $description ) ) : ?>
				<div class="ntwp-panel<?php echo 'overview' === $pane ? ' is-active' : ''; ?>" role="tabpanel" tabindex="-1" id="ntwp-panel-<?php echo esc_attr( $pane ); ?>" aria-labelledby="ntwp-tab-<?php echo esc_attr( $pane ); ?>">
					<div class="ntwp-pane-header">
						<h2><?php echo esc_html( $label ); ?></h2>
						<?php if ( '' !== $description ) : ?>
							<p><?php echo esc_html( $description ); ?></p>
						<?php endif; ?>
					</div>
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
				<button class="ntwp-button" value=""><span><?php esc_html_e( 'Cancel', 'notion-to-wordpress' ); ?></span></button>
				<button class="ntwp-button is-primary" value="yes" id="ntwp-dialog-yes"><span></span></button>
			</div>
		</form>
	</dialog>
</div>
