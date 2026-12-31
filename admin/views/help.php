<?php
/** Questions, links and credits. */

declare(strict_types=1);

use NTWP\Admin\Form;
use NTWP\Utils\Helper;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$questions = array(
	__( '页面没有出现在 WordPress 中', 'notion-to-wordpress' )  => __( '先查看“连接”中的数据库是否可以访问。然后检查状态属性：值为“Published”或“已发布”的页面才会公开，其他页面保存为草稿。导入失败的页面及原因显示在“概览”中。', 'notion-to-wordpress' ),
	__( '在 WordPress 中修改文章会怎样', 'notion-to-wordpress' ) => __( 'Notion 是唯一的内容来源，下次更新会覆盖正文和已对应的字段。评论，以及没有对应的字段会保留。', 'notion-to-wordpress' ),
	__( '哪些操作会移除文章', 'notion-to-wordpress' )            => __( '只有 Notion 明确返回“页面已在回收站”时，文章才会移入 WordPress 回收站。网络故障、限流或取消授权都会保留文章。要始终保留某篇文章，请在它的编辑页面打开“在 Notion 中删除后仍保留”。', 'notion-to-wordpress' ),
	__( '子页面和页面之间的链接', 'notion-to-wordpress' )          => __( '子页面会作为独立页面发布，并保留上下级关系。指向已同步页面的链接会自动改为本站链接；其他 Notion 页面仍链接到 Notion。', 'notion-to-wordpress' ),
	__( '图片和附件保存在哪里', 'notion-to-wordpress' )           => __( '上传到 Notion 的图片和附件保存在 WordPress 媒体库，每个文件只保存一次，最大 50 MB，因为 Notion 的文件链接约一小时后失效。其他网站的图片直接引用原地址，也可以在“内容”中改为保存。特色图片总是保存。', 'notion-to-wordpress' ),
);
$links     = array(
	__( '文档与源代码', 'notion-to-wordpress' ) => 'https://github.com/Frank-Loong/Notion-to-WordPress',
	__( '报告问题', 'notion-to-wordpress' )   => 'https://github.com/Frank-Loong/Notion-to-WordPress/issues',
);
?>
<section class="ntwp-group">
	<h3><?php esc_html_e( '常见问题', 'notion-to-wordpress' ); ?></h3>
	<div class="ntwp-rows">
		<?php foreach ( $questions as $question => $answer ) : ?>
			<details class="ntwp-question"><summary><?php echo esc_html( $question ); ?><?php Form::icon( 'chevron' ); ?></summary><p><?php echo esc_html( $answer ); ?></p></details>
		<?php endforeach; ?>
	</div>
</section>

<section class="ntwp-group">
	<h3><?php esc_html_e( '支持', 'notion-to-wordpress' ); ?></h3>
	<div class="ntwp-rows">
		<?php foreach ( $links as $label => $url ) : ?>
			<a class="ntwp-row" href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener"><span class="ntwp-label"><?php echo esc_html( $label ); ?></span><?php Form::icon( 'external' ); ?></a>
		<?php endforeach; ?>
	</div>
</section>

<section class="ntwp-group ntwp-author">
	<h3><?php esc_html_e( '关于', 'notion-to-wordpress' ); ?></h3>
	<div class="ntwp-rows">
		<div class="ntwp-row">
			<img src="<?php echo esc_url( Helper::plugin_url( 'assets/avatar.webp' ) ); ?>" width="48" height="48" loading="lazy" alt="">
			<div class="ntwp-row-text">
				<span class="ntwp-label">Frank-Loong</span>
				<p class="ntwp-help"><?php esc_html_e( '科技爱好者 & AI 玩家', 'notion-to-wordpress' ); ?></p>
			</div>
			<div class="ntwp-control"><?php Form::link( __( '个人网站', 'notion-to-wordpress' ), 'https://frankloong.com' ); ?> <a href="mailto:frankloong@qq.com"><?php esc_html_e( '联系邮箱', 'notion-to-wordpress' ); ?></a></div>
		</div>
	</div>
	<p class="ntwp-group-text"><?php esc_html_e( '开发时参考了这些开源项目：', 'notion-to-wordpress' ); ?> <?php Form::link( 'NotionNext', 'https://github.com/tangly1024/NotionNext' ); ?>, <?php Form::link( 'Elog', 'https://github.com/LetTTGACO/elog' ); ?>, <?php Form::link( 'notion-content', 'https://github.com/pchang78/notion-content' ); ?>. <?php esc_html_e( '许可证：GPL-3.0-or-later', 'notion-to-wordpress' ); ?></p>
	<p class="ntwp-group-text"><?php esc_html_e( 'Foldship 独立开发，与 Notion 和 WordPress 官方没有关联。', 'notion-to-wordpress' ); ?></p>
</section>
