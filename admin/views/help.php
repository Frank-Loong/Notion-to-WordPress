<?php
/** Questions, links and credits. */

declare(strict_types=1);

use NTWP\Admin\Form;
use NTWP\Utils\Helper;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$questions = array(
	__( 'Why does a page not appear in WordPress?', 'notion-to-wordpress' ) => __( 'Check on the Connection page whether the database can be read. Then check the status property: only pages set to “Published” or “已发布” become public, the others are saved as drafts. Pages that failed, and why, are listed on the Overview page.', 'notion-to-wordpress' ),
	__( 'What happens if I edit a post in WordPress?', 'notion-to-wordpress' ) => __( 'Notion is the only source. The next update overwrites the text and all mapped fields. Comments and fields without a mapping are kept.', 'notion-to-wordpress' ),
	__( 'What removes a post?', 'notion-to-wordpress' ) => __( 'A post moves to the WordPress trash only when Notion confirms that the page is in the trash. Network problems, rate limits or removed access never remove posts. To keep a post in any case, turn on “Keep when deleted in Notion” on its edit screen.', 'notion-to-wordpress' ),
	__( 'What about subpages and links between pages?', 'notion-to-wordpress' ) => __( 'Subpages are published as pages of their own and keep their hierarchy. Links to synced pages point to this site; links to other Notion pages still lead to Notion.', 'notion-to-wordpress' ),
	__( 'Where are images and attachments stored?', 'notion-to-wordpress' ) => __( 'Images and attachments uploaded to Notion are stored in the WordPress media library, each file once, up to 50 MB, because their addresses expire after about an hour. Images from other websites load from there, unless you choose to store them on the Content page. Featured images are always stored.', 'notion-to-wordpress' ),
);
$links     = array(
	__( 'Documentation and source code', 'notion-to-wordpress' ) => 'https://github.com/Frank-Loong/Notion-to-WordPress',
	__( 'Report a problem', 'notion-to-wordpress' ) => 'https://github.com/Frank-Loong/Notion-to-WordPress/issues',
);
?>
<section class="ntwp-group">
	<h3><?php esc_html_e( 'FAQ', 'notion-to-wordpress' ); ?></h3>
	<div class="ntwp-rows">
		<?php foreach ( $questions as $question => $answer ) : ?>
			<details class="ntwp-question"><summary><?php echo esc_html( $question ); ?><?php Form::icon( 'chevron' ); ?></summary><p><?php echo esc_html( $answer ); ?></p></details>
		<?php endforeach; ?>
	</div>
</section>

<section class="ntwp-group">
	<h3><?php esc_html_e( 'Support', 'notion-to-wordpress' ); ?></h3>
	<div class="ntwp-rows">
		<?php foreach ( $links as $label => $url ) : ?>
			<a class="ntwp-row" href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener"><span class="ntwp-label"><?php echo esc_html( $label ); ?></span><?php Form::icon( 'external' ); ?></a>
		<?php endforeach; ?>
	</div>
</section>

<section class="ntwp-group ntwp-author">
	<h3><?php esc_html_e( 'About', 'notion-to-wordpress' ); ?></h3>
	<div class="ntwp-rows">
		<div class="ntwp-row">
			<img src="<?php echo esc_url( Helper::plugin_url( 'assets/avatar.webp' ) ); ?>" width="48" height="48" loading="lazy" alt="">
			<div class="ntwp-row-text">
				<span class="ntwp-label">Frank-Loong</span>
				<p class="ntwp-help"><?php esc_html_e( 'Tech enthusiast & AI player', 'notion-to-wordpress' ); ?></p>
			</div>
			<div class="ntwp-control"><?php Form::link( __( 'Website', 'notion-to-wordpress' ), 'https://frankloong.com' ); ?> <a href="mailto:frankloong@qq.com"><?php esc_html_e( 'Email', 'notion-to-wordpress' ); ?></a></div>
		</div>
	</div>
	<p class="ntwp-group-text"><?php esc_html_e( 'Open source projects consulted during development:', 'notion-to-wordpress' ); ?> <?php Form::link( 'NotionNext', 'https://github.com/tangly1024/NotionNext' ); ?>, <?php Form::link( 'Elog', 'https://github.com/LetTTGACO/elog' ); ?>, <?php Form::link( 'notion-content', 'https://github.com/pchang78/notion-content' ); ?>. <?php esc_html_e( 'License: GPL-3.0-or-later', 'notion-to-wordpress' ); ?></p>
	<p class="ntwp-group-text"><?php esc_html_e( 'Foldship is an independent project, not affiliated with Notion or WordPress.', 'notion-to-wordpress' ); ?></p>
</section>
