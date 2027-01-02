<?php
declare(strict_types=1);

/**
 * Schedule, deletions and webhook.
 *
 * @var \Foldship\Admin\Form     $form
 * @var array<string, mixed> $settings
 */

use Foldship\Admin\Form;
use Foldship\Handlers\Webhook;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$form->open( __( 'Automatic sync', 'foldship' ) );
$form->select(
	'sync_schedule',
	__( 'Frequency', 'foldship' ),
	array(
		'foldship_ten_minutes' => __( 'Every 10 minutes', 'foldship' ),
		'hourly'               => __( 'Hourly', 'foldship' ),
		'twicedaily'           => __( 'Twice daily', 'foldship' ),
		'daily'                => __( 'Daily', 'foldship' ),
		'weekly'               => __( 'Weekly', 'foldship' ),
		'biweekly'             => __( 'Every two weeks', 'foldship' ),
		'monthly'              => __( 'Monthly', 'foldship' ),
		'manual'               => __( 'Manual only', 'foldship' ),
	)
);
$form->toggle( 'cron_incremental_sync', __( 'Only process changed pages', 'foldship' ), __( 'Best left on. When off, every sync imports all pages again.', 'foldship' ) );
$form->toggle(
	'failure_mail',
	__( 'Email when syncing stops working', 'foldship' ),
	/* translators: %s: email address. */
	sprintf( __( 'One message to %s when Notion could not be read for a day.', 'foldship' ), (string) get_option( 'admin_email' ) )
);
$form->close();

$form->open( __( 'Notifications', 'foldship' ) );
$form->open_row( __( 'Send messages to', 'foldship' ), 'notify_url', __( 'Webhook address of a channel in Slack, Discord, Lark, WeCom, DingTalk or Telegram, or an address of your own. Leave empty to send nothing.', 'foldship' ), true );
?>
<div class="foldship-input-group">
	<?php
	Form::input(
		array(
			'type'        => 'url',
			'id'          => 'notify_url',
			'name'        => 'notify_url',
			'value'       => (string) $settings['notify_url'],
			'placeholder' => 'https://hooks.slack.com/services/…',
		)
	);
	Form::button( __( 'Send a test', 'foldship' ), 'foldship-test-notification' );
	?>
</div>
<?php
$form->close_row();
$form->toggle( 'notify_published', __( 'When posts are published', 'foldship' ), __( 'One message per sync, with titles and links.', 'foldship' ) );
$form->toggle( 'notify_failed', __( 'When something could not be synced', 'foldship' ), __( 'One message, and no more until a scheduled sync has worked again.', 'foldship' ) );
$form->close();

$form->open( __( 'Deletions', 'foldship' ) );
$form->toggle( 'cron_check_deletions', __( 'Sync deletions', 'foldship' ), __( 'Handles the post when its page is moved to the trash in Notion.', 'foldship' ) );
$form->segments(
	'deletion_action',
	__( 'What to do', 'foldship' ),
	array(
		'trash' => __( 'Move to trash', 'foldship' ),
		'draft' => __( 'Make draft', 'foldship' ),
	)
);
$form->close( __( 'Failed reads and removed access do not count as deleted, so posts are kept. Restoring a page in Notion restores its post.', 'foldship' ) );

$webhook_url = Webhook::url();
$form->open( __( 'Instant updates', 'foldship' ) );
$form->toggle( 'webhook_enabled', __( 'Receive change notifications from Notion', 'foldship' ), __( 'Changes in Notion show up right away instead of with the next scheduled sync. The switch takes effect at once, without saving.', 'foldship' ) );
?>
<div id="foldship-webhook" class="foldship-subrows" hidden>
	<ol class="foldship-steps">
		<li>
			<label for="webhook_url"><?php esc_html_e( 'Open your connection in Notion, create a subscription under “Webhooks”, and paste this address:', 'foldship' ); ?></label>
			<div class="foldship-input-group">
				<?php
				Form::input(
					array(
						'type'     => 'text',
						'id'       => 'webhook_url',
						'value'    => $webhook_url,
						'readonly' => '',
					)
				);
				Form::icon_button( __( 'Copy', 'foldship' ), 'copy', array( 'data-copy' => 'webhook_url' ) );
				?>
			</div>
			<?php if ( 0 !== strpos( $webhook_url, 'https://' ) ) : ?>
				<p class="foldship-help is-warning"><?php esc_html_e( 'Notion only accepts public addresses that start with https://. Turn on HTTPS for your site first.', 'foldship' ); ?></p>
			<?php endif; ?>
			<p class="foldship-help"><?php Form::link( __( 'Open developer connections', 'foldship' ), 'https://app.notion.com/developers/connections' ); ?></p>
		</li>
		<li>
			<label for="verification_token"><?php esc_html_e( 'Notion sends a verification token right away, and it appears here by itself. Paste it back into Notion:', 'foldship' ); ?></label>
			<div class="foldship-input-group">
				<?php
				Form::input(
					array(
						'type'     => 'text',
						'id'       => 'verification_token',
						'readonly' => '',
					)
				);
				Form::icon_button( __( 'Copy', 'foldship' ), 'copy', array( 'data-copy' => 'verification_token' ) );
				Form::button( __( 'Receive a new one', 'foldship' ), 'foldship-reset-token' );
				?>
			</div>
			<p class="foldship-help" id="foldship-webhook-status" role="status"></p>
		</li>
	</ol>
	<?php
	$form->toggle( 'webhook_signature_verification', __( 'Verify signatures', 'foldship' ), __( 'Accepts only notifications that really come from Notion. Best left on.', 'foldship' ) );
	$form->toggle( 'webhook_incremental_sync', __( 'Only process changed pages', 'foldship' ) );
	$form->toggle( 'webhook_check_deletions', __( 'Sync deletions', 'foldship' ) );
	$form->text( 'webhook_ip_whitelist', __( 'Allow only these IPs', 'foldship' ), __( 'Optional, separate with commas. Behind a reverse proxy, the site sees the IP of the proxy.', 'foldship' ), array( 'placeholder' => '203.0.113.10, 198.51.100.0/24' ) );
	?>
</div>
<?php
$form->close();
