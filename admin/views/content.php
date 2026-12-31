<?php
declare(strict_types=1);

/**
 * How content is stored and shown.
 *
 * @var \NTWP\Admin\Form     $form
 * @var array<string, mixed> $settings
 */

use NTWP\Admin\Form;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$views = array();
foreach ( $settings['embedded_database_views'] + array_fill_keys( array_keys( $settings['embedded_database_view_ids'] ), '' ) as $database_id => $view ) {
	$view_id = $settings['embedded_database_view_ids'][ $database_id ] ?? '';
	$views[] = array(
		'link' => '' !== $view_id ? 'https://www.notion.so/' . $database_id . '?v=' . $view_id : (string) $database_id,
		'view' => $view,
	);
}

$form->open( __( '正文', 'notion-to-wordpress' ) );
$form->segments(
	'output_format',
	__( '保存格式', 'notion-to-wordpress' ),
	array(
		'classic'   => 'HTML',
		'gutenberg' => __( '区块', 'notion-to-wordpress' ),
	),
	__( '前台显示相同。区块格式可以在区块编辑器中逐块查看和调整。', 'notion-to-wordpress' )
);
$form->toggle( 'store_external_images', __( '把外链图片也存到媒体库', 'notion-to-wordpress' ), __( '上传到 Notion 的图片总是保存到媒体库，因为它们的地址很快失效。其他网站的图片默认直接引用原地址。', 'notion-to-wordpress' ) );
$form->open_row( __( '允许嵌入的网站', 'notion-to-wordpress' ), 'iframe_whitelist', __( '用英文逗号分隔。WordPress 本身支持的网站（如 X、Spotify）不必填写，其他网站显示为链接卡片。填写 * 允许所有网站（不推荐）。', 'notion-to-wordpress' ), true );
?>
<textarea id="iframe_whitelist" name="iframe_whitelist" rows="3" spellcheck="false"><?php echo esc_textarea( (string) $settings['iframe_whitelist'] ); ?></textarea>
<?php
$form->close_row();
$form->close( __( 'Notion 是内容来源，下次更新会覆盖在 WordPress 中对正文的修改。', 'notion-to-wordpress' ) );

$form->open( __( '内嵌数据库', 'notion-to-wordpress' ) );
$form->select( 'embedded_database_view', __( '默认视图', 'notion-to-wordpress' ), array( 'auto' => __( '跟随 Notion', 'notion-to-wordpress' ) ) + Form::database_views() );
$form->toggle( 'embedded_database_tabs', __( '显示全部视图', 'notion-to-wordpress' ), __( '像 Notion 一样用标签切换。关闭时只显示第一个视图。', 'notion-to-wordpress' ) );
$form->repeater( 'embedded-views', array( $form, 'embedded_view_row' ), $views, __( '为单个数据库指定视图', 'notion-to-wordpress' ) );
$form->close( __( '粘贴某个视图的链接，会使用该视图的筛选、排序和属性。', 'notion-to-wordpress' ) );

$form->open( __( '公式和图表', 'notion-to-wordpress' ) );
$form->toggle( 'enable_cdn', __( '从 CDN 加载', 'notion-to-wordpress' ), __( 'KaTeX 和 Mermaid 默认来自本站。CDN 无法访问时，会自动改用本站的文件。', 'notion-to-wordpress' ) );
?>
<div id="ntwp-cdn" class="ntwp-subrows" hidden>
	<?php
	$form->select(
		'cdn_provider',
		__( '服务商', 'notion-to-wordpress' ),
		array(
			'jsdelivr' => 'jsDelivr',
			'unpkg'    => 'UNPKG',
			'cdnjs'    => 'cdnjs',
			'custom'   => __( '自定义', 'notion-to-wordpress' ),
		)
	);
	?>
	<div id="ntwp-custom-cdn" hidden>
		<?php
		$form->text(
			'custom_cdn_url',
			__( '地址', 'notion-to-wordpress' ),
			__( '与 jsDelivr 使用相同路径的镜像。', 'notion-to-wordpress' ),
			array(
				'type'        => 'url',
				'placeholder' => 'https://cdn.example.com',
			)
		);
		?>
	</div>
</div>
<?php
$form->close();
