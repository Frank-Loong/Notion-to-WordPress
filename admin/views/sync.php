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

$form->open( __( '自动同步', 'notion-to-wordpress' ) );
$form->select(
	'sync_schedule',
	__( '频率', 'notion-to-wordpress' ),
	array(
		'ntwp_ten_minutes' => __( '每 10 分钟', 'notion-to-wordpress' ),
		'hourly'           => __( '每小时', 'notion-to-wordpress' ),
		'twicedaily'       => __( '每天两次', 'notion-to-wordpress' ),
		'daily'            => __( '每天一次', 'notion-to-wordpress' ),
		'weekly'           => __( '每周一次', 'notion-to-wordpress' ),
		'biweekly'         => __( '每两周一次', 'notion-to-wordpress' ),
		'monthly'          => __( '每月一次', 'notion-to-wordpress' ),
		'manual'           => __( '仅手动', 'notion-to-wordpress' ),
	)
);
$form->toggle( 'cron_incremental_sync', __( '只处理有变化的页面', 'notion-to-wordpress' ), __( '建议保持开启。关闭后，每次都会重新导入所有页面。', 'notion-to-wordpress' ) );
$form->close();

$form->open( __( '删除内容', 'notion-to-wordpress' ) );
$form->toggle( 'cron_check_deletions', __( '同步删除', 'notion-to-wordpress' ), __( '页面在 Notion 中移入回收站后，处理对应的文章。', 'notion-to-wordpress' ) );
$form->segments(
	'deletion_action',
	__( '处理方式', 'notion-to-wordpress' ),
	array(
		'trash' => __( '移入回收站', 'notion-to-wordpress' ),
		'draft' => __( '改为草稿', 'notion-to-wordpress' ),
	)
);
$form->close( __( '读取失败或取消授权不算删除，文章会保留。在 Notion 中恢复页面后，文章也会恢复。', 'notion-to-wordpress' ) );

$webhook_url = Webhook::url();
$form->open( __( '即时更新', 'notion-to-wordpress' ) );
$form->toggle( 'webhook_enabled', __( '接收 Notion 的变更通知', 'notion-to-wordpress' ), __( '在 Notion 中修改后马上更新，不必等下一次定时同步。打开后立即生效，不用保存。', 'notion-to-wordpress' ) );
?>
<div id="ntwp-webhook" class="ntwp-subrows" hidden>
	<ol class="ntwp-steps">
		<li>
			<label for="webhook_url"><?php esc_html_e( '在 Notion 中打开你的集成，在 Webhooks 页面新建订阅，粘贴这个地址：', 'notion-to-wordpress' ); ?></label>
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
				Form::icon_button( __( '复制', 'notion-to-wordpress' ), 'copy', array( 'data-copy' => 'webhook_url' ) );
				?>
			</div>
			<?php if ( 0 !== strpos( $webhook_url, 'https://' ) ) : ?>
				<p class="ntwp-help is-warning"><?php esc_html_e( 'Notion 只接受 https:// 开头的公开地址，请先为网站启用 HTTPS。', 'notion-to-wordpress' ); ?></p>
			<?php endif; ?>
			<p class="ntwp-help"><?php Form::link( __( '打开 Notion 集成页面', 'notion-to-wordpress' ), 'https://www.notion.so/my-integrations' ); ?></p>
		</li>
		<li>
			<label for="verification_token"><?php esc_html_e( 'Notion 会立即发来验证令牌，收到后自动显示在这里。把它粘贴回 Notion：', 'notion-to-wordpress' ); ?></label>
			<div class="ntwp-input-group">
				<?php
				Form::input(
					array(
						'type'     => 'text',
						'id'       => 'verification_token',
						'readonly' => '',
					)
				);
				Form::icon_button( __( '复制', 'notion-to-wordpress' ), 'copy', array( 'data-copy' => 'verification_token' ) );
				Form::button( __( '重新接收', 'notion-to-wordpress' ), 'ntwp-reset-token' );
				?>
			</div>
			<p class="ntwp-help" id="ntwp-webhook-status" role="status"></p>
		</li>
	</ol>
	<?php
	$form->toggle( 'webhook_signature_verification', __( '验证签名', 'notion-to-wordpress' ), __( '只接受确实来自 Notion 的通知。建议保持开启。', 'notion-to-wordpress' ) );
	$form->toggle( 'webhook_incremental_sync', __( '只处理有变化的页面', 'notion-to-wordpress' ) );
	$form->toggle( 'webhook_check_deletions', __( '同步删除', 'notion-to-wordpress' ) );
	$form->text( 'webhook_ip_whitelist', __( '只允许这些 IP', 'notion-to-wordpress' ), __( '可选，用英文逗号分隔。网站位于反向代理之后时，这里看到的是代理的 IP。', 'notion-to-wordpress' ), array( 'placeholder' => '203.0.113.10, 198.51.100.0/24' ) );
	?>
</div>
<?php
$form->close();
