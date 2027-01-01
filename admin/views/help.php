<?php
/**
 * Questions, links and the version.
 *
 * @var \Foldship\Admin\Form $form
 */

declare(strict_types=1);

use Foldship\Admin\Form;
use Foldship\Utils\Helper;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$questions = array(
	__( 'Why does a page not appear in WordPress?', 'foldship' ) => __( 'Check on the Connection page whether the database can be read. Then check the status property: only pages set to “Published” or “已发布” become public, the others are saved as drafts. Pages that failed, and why, are listed on the Overview page.', 'foldship' ),
	__( 'What happens if I edit a post in WordPress?', 'foldship' ) => __( 'Notion is the only source. The next update overwrites the text and all mapped fields. Comments and fields without a mapping are kept.', 'foldship' ),
	__( 'What removes a post?', 'foldship' ) => __( 'A post moves to the WordPress trash only when Notion confirms that the page is in the trash. Network problems, rate limits or removed access never remove posts. To keep a post in any case, turn on “Keep when deleted in Notion” on its edit screen.', 'foldship' ),
	__( 'What about subpages and links between pages?', 'foldship' ) => __( 'Subpages are published as pages of their own and keep their hierarchy. Links to synced pages point to this site; links to other Notion pages still lead to Notion.', 'foldship' ),
	__( 'Where are images and attachments stored?', 'foldship' ) => __( 'Images and attachments uploaded to Notion are stored in the WordPress media library, each file once, up to 50 MB, because their addresses expire after about an hour. Images from other websites load from there, unless you choose to store them on the Content page. Featured images are always stored.', 'foldship' ),
);
$links     = array(
	__( 'Documentation and source code', 'foldship' ) => 'https://github.com/Frank-Loong/Foldship',
	__( 'Report a problem', 'foldship' )              => 'https://github.com/Frank-Loong/Foldship/issues',
	__( 'Improve a translation', 'foldship' )         => 'https://github.com/Frank-Loong/Foldship/tree/main/languages',
);
?>
<section class="foldship-group">
	<h3><?php esc_html_e( 'FAQ', 'foldship' ); ?></h3>
	<div class="foldship-rows">
		<?php foreach ( $questions as $question => $answer ) : ?>
			<details class="foldship-question"><summary><?php echo esc_html( $question ); ?><?php Form::icon( 'chevron' ); ?></summary><p><?php echo esc_html( $answer ); ?></p></details>
		<?php endforeach; ?>
	</div>
</section>

<section class="foldship-group">
	<h3><?php esc_html_e( 'Support', 'foldship' ); ?></h3>
	<div class="foldship-rows">
		<?php foreach ( $links as $label => $url ) : ?>
			<a class="foldship-row" href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener"><span class="foldship-label"><?php echo esc_html( $label ); ?></span><?php Form::icon( 'external' ); ?></a>
		<?php endforeach; ?>
	</div>
</section>

<section class="foldship-group">
	<h3><?php esc_html_e( 'About', 'foldship' ); ?></h3>
	<div class="foldship-rows">
		<?php
		// github:start
		$form->open_row( __( 'Version', 'foldship' ) . ' ' . FOLDSHIP_VERSION, '', __( 'WordPress looks for new versions twice a day.', 'foldship' ) );
		echo '<span class="foldship-help" id="foldship-update-status" role="status"></span>';
		Form::button( __( 'Check for updates', 'foldship' ), 'foldship-check-update' );
		echo '<a class="foldship-button is-primary" id="foldship-update" hidden>' . esc_html__( 'Update', 'foldship' ) . '</a>';
		$form->close_row();
		// github:end
		?>
		<div class="foldship-row foldship-author">
			<img src="<?php echo esc_url( Helper::plugin_url( 'assets/avatar.webp' ) ); ?>" width="40" height="40" loading="lazy" alt="">
			<div class="foldship-row-text">
				<span class="foldship-label">Frank-Loong</span>
				<p class="foldship-help"><?php esc_html_e( 'Just someone who likes to tinker and vibe code things.', 'foldship' ); ?></p>
			</div>
			<div class="foldship-control"><?php Form::link( 'GitHub', 'https://github.com/Frank-Loong' ); ?></div>
		</div>
	</div>
	<p class="foldship-group-text"><?php esc_html_e( 'Free software under the GPL. Not affiliated with Notion or WordPress.', 'foldship' ); ?></p>
</section>
