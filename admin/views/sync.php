<?php
declare(strict_types=1);

/**
 * Schedule, deletions and webhook.
 *
 * @var \NTWP\Admin\Form     $form
 * @var array<string, mixed> $settings
 */

use NTWP\Admin\Form;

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

$form->open( __( '即时更新', 'notion-to-wordpress' ) );
$form->toggle( 'webhook_enabled', __( '接收 Notion 的变更通知', 'notion-to-wordpress' ), __( '修改后很快更新，不必等待下一次定时同步。网站需要能从互联网访问。', 'notion-to-wordpress' ) );
?>
<div id="ntwp-webhook" class="ntwp-subrows" hidden>
	<?php $form->open_row( __( '接收地址', 'notion-to-wordpress' ), 'webhook_url', __( '保存后，在 Notion 集成的 Webhook 页面添加此地址。', 'notion-to-wordpress' ), true ); ?>
	<div class="ntwp-input-group">
		<?php
		Form::input(
			array(
				'type'     => 'text',
				'id'       => 'webhook_url',
				'value'    => rest_url( 'notion-to-wordpress/v1/webhook/' . rawurlencode( (string) $settings['webhook_token'] ) ),
				'readonly' => '',
			)
		);
		Form::icon_button( __( '复制', 'notion-to-wordpress' ), 'copy', array( 'data-copy' => 'webhook_url' ) );
		?>
	</div>
	<?php
	$form->close_row();
	$form->open_row( __( '验证令牌', 'notion-to-wordpress' ), 'verification_token', __( 'Notion 会把令牌发送到上面的地址。收到后，把它填回 Notion。', 'notion-to-wordpress' ), true );
	?>
	<div class="ntwp-input-group">
		<?php
		Form::input(
			array(
				'type'        => 'text',
				'id'          => 'verification_token',
				'value'       => (string) $settings['webhook_verify_token'],
				'readonly'    => '',
				'placeholder' => __( '等待 Notion 发送…', 'notion-to-wordpress' ),
			)
		);
		Form::icon_button( __( '复制', 'notion-to-wordpress' ), 'copy', array( 'data-copy' => 'verification_token' ) );
		Form::icon_button( __( '刷新', 'notion-to-wordpress' ), 'sync', array( 'id' => 'ntwp-refresh-token' ) );
		Form::button( __( '重新接收', 'notion-to-wordpress' ), 'ntwp-reset-token' );
		?>
	</div>
	<?php
	$form->close_row();
	$form->toggle( 'webhook_signature_verification', __( '验证签名', 'notion-to-wordpress' ), __( '只接受确实来自 Notion 的通知。建议保持开启。', 'notion-to-wordpress' ) );
	$form->toggle( 'webhook_incremental_sync', __( '只处理有变化的页面', 'notion-to-wordpress' ) );
	$form->toggle( 'webhook_check_deletions', __( '同步删除', 'notion-to-wordpress' ) );
	$form->text( 'webhook_ip_whitelist', __( '只允许这些 IP', 'notion-to-wordpress' ), __( '可选，用英文逗号分隔。网站位于反向代理之后时，这里看到的是代理的 IP。', 'notion-to-wordpress' ), array( 'placeholder' => '203.0.113.10, 198.51.100.0/24' ) );
	?>
</div>
<?php
$form->close();
