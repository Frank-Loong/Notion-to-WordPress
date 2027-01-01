<?php
declare(strict_types=1);

/**
 * Settings page: a sidebar, and one pane per topic in a single form.
 *
 * @var array<string, mixed> $settings
 */

use Foldship\Admin\Form;
use Foldship\Framework\I18n;
use Foldship\Utils\Helper;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$form  = new Form( $settings );
$panes = array(
	'overview'   => array( 'overview', 'blue', __( 'Overview', 'foldship' ), '' ),
	'connection' => array( 'link', 'graphite', __( 'Connection', 'foldship' ), __( 'Choose what to publish from Notion.', 'foldship' ) ),
	'sync'       => array( 'sync', 'green', __( 'Sync', 'foldship' ), __( 'When to update, and what happens when something is deleted in Notion.', 'foldship' ) ),
	'mapping'    => array( 'fields', 'orange', __( 'Fields', 'foldship' ), __( 'Which Notion property fills which WordPress field.', 'foldship' ) ),
	'content'    => array( 'document', 'indigo', __( 'Content', 'foldship' ), __( 'How text, inline databases and formulas are shown.', 'foldship' ) ),
	'advanced'   => array( 'sliders', 'gray', __( 'Advanced', 'foldship' ), __( 'Performance, language, logs and uninstalling.', 'foldship' ) ),
	'help'       => array( 'help', 'teal', __( 'Help', 'foldship' ), __( 'Common questions and support.', 'foldship' ) ),
);
?>
<div class="foldship" id="foldship-app" data-tab="overview" lang="<?php echo esc_attr( str_replace( '_', '-', I18n::locale() ) ); ?>" dir="<?php echo esc_attr( I18n::direction() ); ?>">
	<?php Form::icon_sprite(); ?>
	<h1 class="screen-reader-text">Foldship</h1>

	<aside class="foldship-sidebar">
		<div class="foldship-brand">
			<img src="<?php echo esc_url( Helper::plugin_url( 'assets/icon.svg' ) ); ?>" width="36" height="36" alt="">
			<div>
				<strong>Foldship</strong>
				<span><?php echo esc_html( FOLDSHIP_VERSION ); ?></span>
			</div>
		</div>
		<nav class="foldship-tabs" role="tablist" aria-orientation="vertical" aria-label="<?php esc_attr_e( 'Plugin settings', 'foldship' ); ?>">
			<?php foreach ( $panes as $pane => list( $icon, $color, $label ) ) : ?>
				<button type="button" class="foldship-tab" role="tab" id="foldship-tab-<?php echo esc_attr( $pane ); ?>" data-tab="<?php echo esc_attr( $pane ); ?>" aria-controls="foldship-panel-<?php echo esc_attr( $pane ); ?>" aria-selected="<?php echo 'overview' === $pane ? 'true' : 'false'; ?>"<?php echo 'overview' === $pane ? '' : ' tabindex="-1"'; ?>>
					<span class="foldship-tile is-<?php echo esc_attr( $color ); ?>"><?php Form::icon( $icon ); ?></span><span><?php echo esc_html( $label ); ?></span>
				</button>
			<?php endforeach; ?>
		</nav>
	</aside>

	<form class="foldship-main" id="foldship-settings" novalidate>
		<?php wp_nonce_field( 'foldship_options_update', 'foldship_options_nonce', false ); ?>
		<div class="foldship-toolbar">
			<span class="foldship-toolbar-title" id="foldship-title" aria-hidden="true"></span>
			<span class="foldship-save-status" id="foldship-save-status" role="status"></span>
			<button type="submit" class="foldship-button is-primary" id="foldship-save" disabled><span><?php esc_html_e( 'Save', 'foldship' ); ?></span></button>
		</div>

		<div class="foldship-content">
			<hr class="wp-header-end">
			<?php foreach ( $panes as $pane => list( $icon, $color, $label, $description ) ) : ?>
				<div class="foldship-panel<?php echo 'overview' === $pane ? ' is-active' : ''; ?>" role="tabpanel" tabindex="-1" id="foldship-panel-<?php echo esc_attr( $pane ); ?>" aria-labelledby="foldship-tab-<?php echo esc_attr( $pane ); ?>">
					<div class="foldship-pane-header">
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

	<dialog class="foldship-dialog" id="foldship-dialog" aria-labelledby="foldship-dialog-title" aria-describedby="foldship-dialog-text">
		<form method="dialog">
			<h2 id="foldship-dialog-title"></h2>
			<p id="foldship-dialog-text"></p>
			<div>
				<button class="foldship-button" value=""><span><?php esc_html_e( 'Cancel', 'foldship' ); ?></span></button>
				<button class="foldship-button is-primary" value="yes" id="foldship-dialog-yes"><span></span></button>
			</div>
		</form>
	</dialog>
</div>
