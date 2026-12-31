<?php
declare(strict_types=1);

/**
 * Key and databases.
 *
 * @var \NTWP\Admin\Form     $form
 * @var array<string, mixed> $settings
 */

use NTWP\Admin\Form;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$form->open( __( 'Notion 密钥', 'notion-to-wordpress' ) );
$form->open_row( __( '内部集成的密钥', 'notion-to-wordpress' ), 'notion_api_key', '', true );
?>
<div class="ntwp-input-group">
	<?php
	Form::input(
		array(
			'type'         => 'password',
			'id'           => 'notion_api_key',
			'name'         => 'notion_api_key',
			'autocomplete' => 'off',
			'placeholder'  => 'ntn_…',
		)
	);
	Form::icon_button(
		__( '显示密钥', 'notion-to-wordpress' ),
		'eye',
		array(
			'id'           => 'ntwp-toggle-key',
			'aria-pressed' => 'false',
		)
	);
	Form::button( __( '移除', 'notion-to-wordpress' ), 'ntwp-remove-key', 'is-danger' );
	?>
</div>
<input type="checkbox" id="clear_api_key" name="clear_api_key" value="1" hidden>
<?php
$form->close_row();
$form->close();
?>
<p class="ntwp-group-text"><?php esc_html_e( '密钥保存在你的网站上，只用来读取 Notion。', 'notion-to-wordpress' ); ?> <?php Form::link( __( '获取密钥', 'notion-to-wordpress' ), 'https://www.notion.so/my-integrations' ); ?></p>
<?php
$form->open( __( 'Notion 数据库', 'notion-to-wordpress' ) );
$form->repeater( 'databases', array( $form, 'database_row' ), $settings['databases'], __( '添加数据库', 'notion-to-wordpress' ) );
$form->close( __( '数据库需要先在 Notion 中授权：打开数据库，在“···”菜单的“连接”中选择你的集成。', 'notion-to-wordpress' ) );
