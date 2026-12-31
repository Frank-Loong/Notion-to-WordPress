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
			<h3><?php esc_html_e( '连接 Notion', 'notion-to-wordpress' ); ?></h3>
			<p><?php esc_html_e( '在 Notion 写作，在这里发布。只需要一个密钥和一个数据库链接。', 'notion-to-wordpress' ); ?></p>
		</div>
	</div>
	<ol class="ntwp-steps">
		<li>
			<label for="ntwp-setup-key"><?php esc_html_e( '粘贴 Notion 密钥', 'notion-to-wordpress' ); ?></label>
			<p class="ntwp-help"><?php esc_html_e( '在 Notion 中新建一个内部集成，然后复制它的密钥。', 'notion-to-wordpress' ); ?> <?php Form::link( __( '打开 Notion 集成页面', 'notion-to-wordpress' ), 'https://www.notion.so/my-integrations' ); ?></p>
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
			<label for="ntwp-setup-database"><?php esc_html_e( '粘贴数据库链接', 'notion-to-wordpress' ); ?></label>
			<p class="ntwp-help"><?php esc_html_e( '打开要发布的数据库，在“···”菜单的“连接”中选择刚才的集成，再复制链接。', 'notion-to-wordpress' ); ?></p>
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
	<?php Form::button( __( '连接并开始同步', 'notion-to-wordpress' ), 'ntwp-setup-start', 'is-primary is-large' ); ?>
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
			Form::button( __( '立即同步', 'notion-to-wordpress' ), 'ntwp-sync-smart', 'is-primary' );
			Form::button( __( '停止', 'notion-to-wordpress' ), 'ntwp-sync-cancel', '', '', array( 'hidden' => '' ) );
			?>
		</div>
	</div>
	<progress id="ntwp-progress" aria-labelledby="ntwp-status-title" hidden></progress>
	<details class="ntwp-errors" id="ntwp-errors" hidden>
		<summary><?php Form::icon( 'chevron' ); ?><?php esc_html_e( '查看原因', 'notion-to-wordpress' ); ?></summary>
		<ul></ul>
	</details>
</div>

<div class="ntwp-callout" id="ntwp-schedule-late" hidden>
	<span class="ntwp-badge is-orange"><?php Form::icon( 'alert' ); ?></span>
	<div>
		<strong><?php esc_html_e( '定时任务没有按时运行', 'notion-to-wordpress' ); ?></strong>
		<p><?php esc_html_e( 'WordPress 的定时任务依赖网站访问。访问量较少，或设置了 DISABLE_WP_CRON 时，请让服务器每 5 分钟请求一次以下地址：', 'notion-to-wordpress' ); ?></p>
		<code><?php echo esc_html( site_url( 'wp-cron.php?doing_wp_cron' ) ); ?></code>
	</div>
</div>

<dl class="ntwp-stats">
	<div><dt><?php esc_html_e( '已发布', 'notion-to-wordpress' ); ?></dt><dd data-count="published"></dd></div>
	<div><dt><?php esc_html_e( '全部内容', 'notion-to-wordpress' ); ?></dt><dd data-count="imported"></dd></div>
	<div><dt><?php esc_html_e( '上次同步', 'notion-to-wordpress' ); ?></dt><dd data-time="last_sync"></dd></div>
	<div><dt><?php esc_html_e( '下次同步', 'notion-to-wordpress' ); ?></dt><dd data-time="next_run"></dd></div>
</dl>

<section class="ntwp-group" id="ntwp-history" hidden>
	<h3><?php esc_html_e( '最近的同步', 'notion-to-wordpress' ); ?></h3>
	<ul class="ntwp-rows"></ul>
	<p class="ntwp-group-text"><?php esc_html_e( '没有变化的定时同步不会列出。', 'notion-to-wordpress' ); ?></p>
</section>

<section class="ntwp-group" id="ntwp-full" hidden>
	<div class="ntwp-rows">
		<?php
		$form->open_row( __( '重新导入全部内容', 'notion-to-wordpress' ), '', __( '平时不需要。更换主题、恢复备份，或内容显示不正确时使用。', 'notion-to-wordpress' ) );
		Form::button( __( '完全同步…', 'notion-to-wordpress' ), 'ntwp-sync-full' );
		$form->close_row();
		?>
	</div>
</section>
