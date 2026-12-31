<?php
declare(strict_types=1);

/**
 * Overview. The page script fills in the state of the sync.
 *
 * @var \NTWP\Admin\Form $form
 */

use NTWP\Admin\Form;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="ntwp-setup" id="ntwp-setup" hidden>
	<div class="ntwp-hero">
		<span class="ntwp-badge is-blue"><?php Form::icon( 'link' ); ?></span>
		<div>
			<h3><?php esc_html_e( 'Connect to Notion', 'notion-to-wordpress' ); ?></h3>
			<p><?php esc_html_e( 'Write in Notion, publish here. All it takes is a key and a database link.', 'notion-to-wordpress' ); ?></p>
		</div>
	</div>
	<ol class="ntwp-steps">
		<li>
			<label for="ntwp-setup-key"><?php esc_html_e( 'Paste the Notion key', 'notion-to-wordpress' ); ?></label>
			<p class="ntwp-help"><?php esc_html_e( 'Create an internal integration in Notion, then copy its secret.', 'notion-to-wordpress' ); ?> <?php Form::link( __( 'Open Notion integrations', 'notion-to-wordpress' ), 'https://www.notion.so/my-integrations' ); ?></p>
			<?php
			Form::input(
				array(
					'type'         => 'password',
					'id'           => 'ntwp-setup-key',
					'placeholder'  => 'ntn_…',
					'autocomplete' => 'off',
				)
			);
			?>
		</li>
		<li>
			<label for="ntwp-setup-database"><?php esc_html_e( 'Paste the database link', 'notion-to-wordpress' ); ?></label>
			<p class="ntwp-help"><?php esc_html_e( 'Open the database to publish, choose the integration under “Connections” in the “···” menu, then copy the link.', 'notion-to-wordpress' ); ?></p>
			<?php
			Form::input(
				array(
					'type'        => 'text',
					'id'          => 'ntwp-setup-database',
					'placeholder' => 'https://www.notion.so/…',
				)
			);
			?>
		</li>
	</ol>
	<?php Form::button( __( 'Connect and sync', 'notion-to-wordpress' ), 'ntwp-setup-start', 'is-primary is-large' ); ?>
</div>

<div class="ntwp-status" id="ntwp-status" hidden>
	<div class="ntwp-hero">
		<span class="ntwp-badge" id="ntwp-status-badge"><?php Form::icon( 'check' ); ?></span>
		<div role="status">
			<h3 id="ntwp-status-title"></h3>
			<p id="ntwp-status-text"></p>
		</div>
		<div class="ntwp-actions">
			<?php
			Form::button( __( 'Sync now', 'notion-to-wordpress' ), 'ntwp-sync-smart', 'is-primary' );
			Form::button( __( 'Stop', 'notion-to-wordpress' ), 'ntwp-sync-cancel', '', '', array( 'hidden' => '' ) );
			?>
		</div>
	</div>
	<progress id="ntwp-progress" aria-labelledby="ntwp-status-title" hidden></progress>
	<details class="ntwp-errors" id="ntwp-errors" hidden>
		<summary><?php Form::icon( 'chevron' ); ?><?php esc_html_e( 'Show details', 'notion-to-wordpress' ); ?></summary>
		<ul></ul>
	</details>
</div>

<div class="ntwp-callout" id="ntwp-schedule-late" hidden>
	<span class="ntwp-badge is-orange"><?php Form::icon( 'alert' ); ?></span>
	<div>
		<strong><?php esc_html_e( 'Scheduled tasks are late', 'notion-to-wordpress' ); ?></strong>
		<p><?php esc_html_e( 'WordPress runs scheduled tasks when someone visits the site. If there are few visits, or DISABLE_WP_CRON is set, let the server request this address every 5 minutes:', 'notion-to-wordpress' ); ?></p>
		<code><?php echo esc_html( site_url( 'wp-cron.php?doing_wp_cron' ) ); ?></code>
	</div>
</div>

<dl class="ntwp-stats">
	<div><dt><?php esc_html_e( 'Published', 'notion-to-wordpress' ); ?></dt><dd data-count="published"></dd></div>
	<div><dt><?php esc_html_e( 'All content', 'notion-to-wordpress' ); ?></dt><dd data-count="imported"></dd></div>
	<div><dt><?php esc_html_e( 'Last sync', 'notion-to-wordpress' ); ?></dt><dd data-time="last_sync"></dd></div>
	<div><dt><?php esc_html_e( 'Next sync', 'notion-to-wordpress' ); ?></dt><dd data-time="next_run"></dd></div>
</dl>

<section class="ntwp-group" id="ntwp-history" hidden>
	<h3><?php esc_html_e( 'Recent syncs', 'notion-to-wordpress' ); ?></h3>
	<ul class="ntwp-rows"></ul>
	<p class="ntwp-group-text"><?php esc_html_e( 'Scheduled syncs without changes are not listed.', 'notion-to-wordpress' ); ?></p>
</section>

<section class="ntwp-group" id="ntwp-full" hidden>
	<div class="ntwp-rows">
		<?php
		$form->open_row( __( 'Import everything again', 'notion-to-wordpress' ), '', __( 'Not needed normally. Use it after changing the theme, restoring a backup, or when content looks wrong.', 'notion-to-wordpress' ) );
		Form::button( __( 'Full sync…', 'notion-to-wordpress' ), 'ntwp-sync-full' );
		$form->close_row();
		?>
	</div>
</section>
