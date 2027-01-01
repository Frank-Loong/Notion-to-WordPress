<?php
declare(strict_types=1);

/**
 * Overview. The page script fills in the state of the sync.
 *
 * @var \Foldship\Admin\Form $form
 */

use Foldship\Admin\Form;
use Foldship\Core\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="foldship-setup" id="foldship-setup" hidden>
	<div class="foldship-hero">
		<span class="foldship-badge is-blue"><?php Form::icon( 'link' ); ?></span>
		<div>
			<h3><?php esc_html_e( 'Connect to Notion', 'foldship' ); ?></h3>
			<p><?php esc_html_e( 'Write in Notion, publish here. All it takes is a key, and a database or page.', 'foldship' ); ?></p>
		</div>
	</div>
	<ol class="foldship-steps">
		<li>
			<label for="foldship-setup-key"><?php esc_html_e( 'Paste the Notion key', 'foldship' ); ?></label>
			<p class="foldship-help"><?php esc_html_e( 'Create an internal integration in Notion, then copy its secret.', 'foldship' ); ?> <?php Form::link( __( 'Open Notion integrations', 'foldship' ), 'https://www.notion.so/my-integrations' ); ?></p>
			<?php
			Form::input(
				array(
					'type'         => 'password',
					'id'           => 'foldship-setup-key',
					'placeholder'  => Settings::has_fixed_key() ? 'wp-config.php' : 'ntn_…',
					'autocomplete' => 'off',
					'disabled'     => Settings::has_fixed_key() ? '' : null,
				)
			);
			?>
		</li>
		<li>
			<label for="foldship-setup-database"><?php esc_html_e( 'Choose what to publish', 'foldship' ); ?></label>
			<p class="foldship-help" id="foldship-setup-help" role="status"><?php esc_html_e( 'In Notion, open the database or page and choose the integration under “Connections” in the “···” menu. It then appears here. You can also paste its link.', 'foldship' ); ?></p>
			<div class="foldship-sources" id="foldship-setup-sources" hidden></div>
			<?php Form::button( __( 'Look again', 'foldship' ), 'foldship-setup-refresh', 'is-plain', 'sync', array( 'hidden' => '' ) ); ?>
			<?php
			Form::input(
				array(
					'type'        => 'text',
					'id'          => 'foldship-setup-database',
					'placeholder' => 'https://www.notion.so/…',
				)
			);
			?>
		</li>
	</ol>
	<?php Form::button( __( 'Connect and sync', 'foldship' ), 'foldship-setup-start', 'is-primary is-large' ); ?>
</div>

<div class="foldship-status" id="foldship-status" hidden>
	<div class="foldship-hero">
		<span class="foldship-badge" id="foldship-status-badge"><?php Form::icon( 'check' ); ?></span>
		<div role="status">
			<h3 id="foldship-status-title"></h3>
			<p id="foldship-status-text"></p>
		</div>
		<div class="foldship-actions">
			<?php
			Form::button( __( 'Sync now', 'foldship' ), 'foldship-sync-smart', 'is-primary' );
			Form::button( __( 'Stop', 'foldship' ), 'foldship-sync-cancel', '', '', array( 'hidden' => '' ) );
			?>
		</div>
	</div>
	<progress id="foldship-progress" aria-labelledby="foldship-status-title" hidden></progress>
	<details class="foldship-errors" id="foldship-errors" hidden>
		<summary><?php Form::icon( 'chevron' ); ?><?php esc_html_e( 'Show details', 'foldship' ); ?></summary>
		<ul></ul>
	</details>
</div>

<div class="foldship-callout" id="foldship-schedule-late" hidden>
	<span class="foldship-badge is-orange"><?php Form::icon( 'alert' ); ?></span>
	<div>
		<strong><?php esc_html_e( 'Scheduled tasks are late', 'foldship' ); ?></strong>
		<p><?php esc_html_e( 'WordPress runs scheduled tasks when someone visits the site. If there are few visits, or DISABLE_WP_CRON is set, let the server request this address every 5 minutes:', 'foldship' ); ?></p>
		<code><?php echo esc_html( site_url( 'wp-cron.php?doing_wp_cron' ) ); ?></code>
	</div>
</div>

<dl class="foldship-stats">
	<div><dt><?php esc_html_e( 'Published', 'foldship' ); ?></dt><dd data-count="published"></dd></div>
	<div><dt><?php esc_html_e( 'All content', 'foldship' ); ?></dt><dd data-count="imported"></dd></div>
	<div><dt><?php esc_html_e( 'Last sync', 'foldship' ); ?></dt><dd data-time="last_sync"></dd></div>
	<div><dt><?php esc_html_e( 'Next sync', 'foldship' ); ?></dt><dd data-time="next_run"></dd></div>
</dl>

<section class="foldship-group" id="foldship-history" hidden>
	<h3><?php esc_html_e( 'Recent syncs', 'foldship' ); ?></h3>
	<ul class="foldship-rows"></ul>
	<p class="foldship-group-text"><?php esc_html_e( 'Scheduled syncs without changes are not listed.', 'foldship' ); ?></p>
</section>

<section class="foldship-group" id="foldship-full" hidden>
	<div class="foldship-rows">
		<?php
		$form->open_row( __( 'See what a sync would do', 'foldship' ), '', __( 'Lists new and changed pages. Nothing is changed yet.', 'foldship' ) );
		Form::button( __( 'Preview', 'foldship' ), 'foldship-sync-preview' );
		$form->close_row();
		?>
		<div class="foldship-preview" id="foldship-preview" hidden>
			<p role="status"></p>
			<ul></ul>
		</div>
		<?php
		$form->open_row( __( 'Import everything again', 'foldship' ), '', __( 'Not needed normally. Use it after changing the theme, restoring a backup, or when content looks wrong.', 'foldship' ) );
		Form::button( __( 'Full sync…', 'foldship' ), 'foldship-sync-full' );
		$form->close_row();
		?>
	</div>
</section>
