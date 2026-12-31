<?php
declare(strict_types=1);

/**
 * Schedule, deletions and webhook.
 *
 * @var \NTWP\Admin\Form     $form
 * @var array<string, mixed> $settings
 */

use NTWP\Admin\Form;
use NTWP\Handlers\Webhook;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$form->open( __( 'Automatic sync', 'notion-to-wordpress' ) );
$form->select(
	'sync_schedule',
	__( 'Frequency', 'notion-to-wordpress' ),
	array(
		'ntwp_ten_minutes' => __( 'Every 10 minutes', 'notion-to-wordpress' ),
		'hourly'           => __( 'Hourly', 'notion-to-wordpress' ),
		'twicedaily'       => __( 'Twice daily', 'notion-to-wordpress' ),
		'daily'            => __( 'Daily', 'notion-to-wordpress' ),
		'weekly'           => __( 'Weekly', 'notion-to-wordpress' ),
		'biweekly'         => __( 'Every two weeks', 'notion-to-wordpress' ),
		'monthly'          => __( 'Monthly', 'notion-to-wordpress' ),
		'manual'           => __( 'Manual only', 'notion-to-wordpress' ),
	)
);
$form->toggle( 'cron_incremental_sync', __( 'Only process changed pages', 'notion-to-wordpress' ), __( 'Best left on. When off, every sync imports all pages again.', 'notion-to-wordpress' ) );
$form->close();

$form->open( __( 'Deletions', 'notion-to-wordpress' ) );
$form->toggle( 'cron_check_deletions', __( 'Sync deletions', 'notion-to-wordpress' ), __( 'Handles the post when its page is moved to the trash in Notion.', 'notion-to-wordpress' ) );
$form->segments(
	'deletion_action',
	__( 'What to do', 'notion-to-wordpress' ),
	array(
		'trash' => __( 'Move to trash', 'notion-to-wordpress' ),
		'draft' => __( 'Make draft', 'notion-to-wordpress' ),
	)
);
$form->close( __( 'Failed reads and removed access do not count as deleted, so posts are kept. Restoring a page in Notion restores its post.', 'notion-to-wordpress' ) );

$webhook_url = Webhook::url();
$form->open( __( 'Instant updates', 'notion-to-wordpress' ) );
$form->toggle( 'webhook_enabled', __( 'Receive change notifications from Notion', 'notion-to-wordpress' ), __( 'Changes in Notion show up right away instead of with the next scheduled sync. The switch takes effect at once, without saving.', 'notion-to-wordpress' ) );
?>
<div id="ntwp-webhook" class="ntwp-subrows" hidden>
	<ol class="ntwp-steps">
		<li>
			<label for="webhook_url"><?php esc_html_e( 'Open your integration in Notion, create a subscription on its Webhooks page, and paste this address:', 'notion-to-wordpress' ); ?></label>
			<div class="ntwp-input-group">
				<?php
				Form::input(
					array(
						'type'     => 'text',
						'id'       => 'webhook_url',
						'value'    => $webhook_url,
						'readonly' => '',
					)
				);
				Form::icon_button( __( 'Copy', 'notion-to-wordpress' ), 'copy', array( 'data-copy' => 'webhook_url' ) );
				?>
			</div>
			<?php if ( 0 !== strpos( $webhook_url, 'https://' ) ) : ?>
				<p class="ntwp-help is-warning"><?php esc_html_e( 'Notion only accepts public addresses that start with https://. Turn on HTTPS for your site first.', 'notion-to-wordpress' ); ?></p>
			<?php endif; ?>
			<p class="ntwp-help"><?php Form::link( __( 'Open Notion integrations', 'notion-to-wordpress' ), 'https://www.notion.so/my-integrations' ); ?></p>
		</li>
		<li>
			<label for="verification_token"><?php esc_html_e( 'Notion sends a verification token right away, and it appears here by itself. Paste it back into Notion:', 'notion-to-wordpress' ); ?></label>
			<div class="ntwp-input-group">
				<?php
				Form::input(
					array(
						'type'     => 'text',
						'id'       => 'verification_token',
						'readonly' => '',
					)
				);
				Form::icon_button( __( 'Copy', 'notion-to-wordpress' ), 'copy', array( 'data-copy' => 'verification_token' ) );
				Form::button( __( 'Receive a new one', 'notion-to-wordpress' ), 'ntwp-reset-token' );
				?>
			</div>
			<p class="ntwp-help" id="ntwp-webhook-status" role="status"></p>
		</li>
	</ol>
	<?php
	$form->toggle( 'webhook_signature_verification', __( 'Verify signatures', 'notion-to-wordpress' ), __( 'Accepts only notifications that really come from Notion. Best left on.', 'notion-to-wordpress' ) );
	$form->toggle( 'webhook_incremental_sync', __( 'Only process changed pages', 'notion-to-wordpress' ) );
	$form->toggle( 'webhook_check_deletions', __( 'Sync deletions', 'notion-to-wordpress' ) );
	$form->text( 'webhook_ip_whitelist', __( 'Allow only these IPs', 'notion-to-wordpress' ), __( 'Optional, separate with commas. Behind a reverse proxy, the site sees the IP of the proxy.', 'notion-to-wordpress' ), array( 'placeholder' => '203.0.113.10, 198.51.100.0/24' ) );
	?>
</div>
<?php
$form->close();
