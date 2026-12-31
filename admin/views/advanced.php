<?php
declare(strict_types=1);

/**
 * Performance, language, logs and removal.
 *
 * @var \NTWP\Admin\Form     $form
 * @var array<string, mixed> $settings
 */

use NTWP\Admin\Form;
use NTWP\Core\Logger;
use NTWP\Utils\Database_Index_Manager;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$form->open();
$form->select(
	'plugin_language',
	__( '插件语言', 'notion-to-wordpress' ),
	array(
		'auto'  => __( '跟随 WordPress', 'notion-to-wordpress' ),
		'zh_CN' => '简体中文',
		'en_US' => 'English',
	)
);
$form->close();

$form->open( __( '性能', 'notion-to-wordpress' ) );
$form->open_row( __( '同时进行的请求', 'notion-to-wordpress' ), 'concurrent_requests', __( '遇到 Notion 限流时会自动降低。', 'notion-to-wordpress' ) );
?>
<div class="ntwp-range">
	<?php
	Form::input(
		array(
			'type'  => 'range',
			'id'    => 'concurrent_requests',
			'name'  => 'concurrent_requests',
			'min'   => '1',
			'max'   => '10',
			'value' => (string) $settings['concurrent_requests'],
		)
	);
	?>
	<output for="concurrent_requests"><?php echo esc_html( (string) $settings['concurrent_requests'] ); ?></output>
</div>
<?php
$form->close_row();
$has_index = Database_Index_Manager::has_recommended_indexes();
$form->open_row( __( '数据库索引', 'notion-to-wordpress' ), '', __( '网站有数万篇文章时，可以更快地找到 Notion 页面对应的文章。', 'notion-to-wordpress' ) );
Form::button( __( '创建', 'notion-to-wordpress' ), 'ntwp-create-index', '', '', $has_index ? array( 'hidden' => '' ) : array() );
Form::button( __( '删除', 'notion-to-wordpress' ), 'ntwp-remove-index', '', '', $has_index ? array() : array( 'hidden' => '' ) );
$form->close_row();
$form->close();

$log_files = Logger::get_log_files();
$form->open( __( '日志', 'notion-to-wordpress' ) );
$form->select(
	'debug_level',
	__( '记录内容', 'notion-to-wordpress' ),
	array(
		Logger::DEBUG_LEVEL_NONE    => __( '不记录', 'notion-to-wordpress' ),
		Logger::DEBUG_LEVEL_ERROR   => __( '错误', 'notion-to-wordpress' ),
		Logger::DEBUG_LEVEL_WARNING => __( '错误和警告', 'notion-to-wordpress' ),
		Logger::DEBUG_LEVEL_INFO    => __( '每次同步的结果', 'notion-to-wordpress' ),
		Logger::DEBUG_LEVEL_DEBUG   => __( '全部（排查问题）', 'notion-to-wordpress' ),
	)
);
$form->select(
	'log_retention_days',
	__( '保留时间', 'notion-to-wordpress' ),
	array(
		7  => __( '7 天', 'notion-to-wordpress' ),
		14 => __( '14 天', 'notion-to-wordpress' ),
		30 => __( '30 天', 'notion-to-wordpress' ),
		60 => __( '60 天', 'notion-to-wordpress' ),
		0  => __( '一直保留', 'notion-to-wordpress' ),
	)
);
?>
<div id="ntwp-logs"<?php echo $log_files ? '' : ' hidden'; ?>>
	<?php $form->open_row( __( '日志文件', 'notion-to-wordpress' ), 'ntwp-log-file', '', true ); ?>
	<div class="ntwp-input-group">
		<select id="ntwp-log-file">
			<?php foreach ( $log_files as $file ) : ?>
				<option value="<?php echo esc_attr( $file ); ?>"><?php echo esc_html( (string) preg_replace( '/^debug-|-[a-f0-9]{16}(?=\.)|\.log$/', '', $file ) ); ?></option>
			<?php endforeach; ?>
		</select>
		<?php
		Form::button( __( '查看', 'notion-to-wordpress' ), 'ntwp-view-log' );
		Form::button( __( '全部清除', 'notion-to-wordpress' ), 'ntwp-clear-logs', 'is-danger' );
		?>
	</div>
	<pre class="ntwp-log" id="ntwp-log" tabindex="0" hidden></pre>
	<?php $form->close_row(); ?>
</div>
<?php
$form->close();

$form->open( __( '卸载', 'notion-to-wordpress' ) );
$form->toggle( 'delete_on_uninstall', __( '删除插件时，同时删除全部内容', 'notion-to-wordpress' ), __( '永久删除所有同步的文章、页面和附件，无法撤销。默认保留，重新安装后可以继续同步。', 'notion-to-wordpress' ) );
$form->close();
