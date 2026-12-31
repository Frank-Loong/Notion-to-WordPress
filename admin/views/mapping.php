<?php
declare(strict_types=1);

/**
 * Which Notion property fills which field.
 *
 * @var \NTWP\Admin\Form     $form
 * @var array<string, mixed> $settings
 */

use NTWP\Admin\Form;
use NTWP\Core\Settings;
use NTWP\Handlers\Field_Writer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$seo_plugin = Field_Writer::seo_plugin()['name'] ?? '';
$groups     = array(
	array(
		__( '文章', 'notion-to-wordpress' ),
		array(
			'title'     => array( __( '标题', 'notion-to-wordpress' ), '' ),
			'status'    => array( __( '状态', 'notion-to-wordpress' ), __( '“Published”“已发布”会发布，“Private”“私密”设为私密，其他值保存为草稿。', 'notion-to-wordpress' ) ),
			'post_type' => array( __( '类型', 'notion-to-wordpress' ), __( 'Post、Page，或自定义文章类型的名称。', 'notion-to-wordpress' ) ),
			'date'      => array( __( '发布日期', 'notion-to-wordpress' ), '' ),
			'slug'      => array( __( '网址别名', 'notion-to-wordpress' ), '' ),
			'author'    => array( __( '作者', 'notion-to-wordpress' ), __( '按邮箱、用户名或显示名称匹配 WordPress 用户。', 'notion-to-wordpress' ) ),
			'password'  => array( __( '访问密码', 'notion-to-wordpress' ), '' ),
		),
		'',
	),
	array(
		__( '展示和归类', 'notion-to-wordpress' ),
		array(
			'excerpt'        => array( __( '摘要', 'notion-to-wordpress' ), '' ),
			'featured_image' => array( __( '特色图片', 'notion-to-wordpress' ), __( '没有图片时使用页面的封面。清空名称则两者都不使用。', 'notion-to-wordpress' ) ),
			'categories'     => array( __( '分类', 'notion-to-wordpress' ), '' ),
			'tags'           => array( __( '标签', 'notion-to-wordpress' ), '' ),
		),
		'',
	),
	array(
		__( '搜索引擎', 'notion-to-wordpress' ),
		array(
			'seo_title'       => array( __( 'SEO 标题', 'notion-to-wordpress' ), '' ),
			'seo_description' => array( __( 'SEO 描述', 'notion-to-wordpress' ), '' ),
			'seo_keyword'     => array( __( '焦点关键词', 'notion-to-wordpress' ), '' ),
		),
		'' !== $seo_plugin
			/* translators: %s: name of the active SEO plugin. */
			? sprintf( __( '保存到 %s。', 'notion-to-wordpress' ), $seo_plugin )
			: __( '需要启用 Yoast SEO、Rank Math、SEOPress 或 The SEO Framework。', 'notion-to-wordpress' ),
	),
);
?>
<div class="ntwp-callout is-quiet" id="ntwp-properties-status" role="status" hidden></div>
<datalist id="ntwp-properties"></datalist>
<?php
foreach ( $groups as $index => list( $heading, $fields, $footnote ) ) {
	$form->open( $heading, 0 === $index ? __( '填写属性名称。多个备选名称用英文逗号分隔，使用第一个存在的属性。留空则不同步，由 WordPress 管理。', 'notion-to-wordpress' ) : '' );
	foreach ( $fields as $field => list( $label, $help ) ) {
		$form->open_row( $label, 'mapping_' . $field, $help );
		?>
		<div class="ntwp-mapping">
			<?php
			Form::input(
				array(
					'type'         => 'text',
					'id'           => 'mapping_' . $field,
					'name'         => 'field_mapping[' . $field . ']',
					'value'        => (string) ( $settings['field_mapping'][ $field ] ?? '' ),
					'list'         => 'ntwp-properties',
					'data-mapping' => Settings::FIELD_NAMES[ $field ],
				)
			);
			?>
			<span class="ntwp-match" data-match></span>
		</div>
		<?php
		$form->close_row();
	}
	$form->close( $footnote );
}

$form->open( __( '自定义字段', 'notion-to-wordpress' ) );
$form->repeater( 'custom-fields', array( $form, 'custom_field_row' ), $settings['custom_field_mappings'], __( '添加字段', 'notion-to-wordpress' ) );
$form->close( __( '保存到 WordPress 自定义字段，也支持 Advanced Custom Fields。类型为“分类法”时，填写分类法的名称，例如 product_cat。', 'notion-to-wordpress' ) );
?>
<section class="ntwp-group">
	<div class="ntwp-rows"><div class="ntwp-row"><?php Form::button( __( '恢复默认名称', 'notion-to-wordpress' ), 'ntwp-reset-mapping', 'is-plain' ); ?></div></div>
</section>
