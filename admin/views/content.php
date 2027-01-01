<?php
declare(strict_types=1);

/**
 * How content is stored and shown.
 *
 * @var \Foldship\Admin\Form     $form
 * @var array<string, mixed> $settings
 */

use Foldship\Admin\Form;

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

$form->open( __( 'Body', 'foldship' ) );
$form->segments(
	'output_format',
	__( 'Save as', 'foldship' ),
	array(
		'classic'   => 'HTML',
		'gutenberg' => __( 'Blocks', 'foldship' ),
	),
	__( 'Visitors see the same. Blocks can be viewed and adjusted one by one in the block editor.', 'foldship' )
);
$form->toggle( 'store_external_images', __( 'Store images from other websites, too', 'foldship' ), __( 'Images uploaded to Notion are always stored, because their addresses expire. By default, images from other websites load from there.', 'foldship' ) );
$form->toggle( 'compress_images', __( 'Reduce the size of new images', 'foldship' ), __( 'Converts JPEG and PNG to WebP, and limits the width to 1920 pixels. The original is not kept. Images that are already in the media library stay as they are.', 'foldship' ) );
$form->toggle( 'cover_images', __( 'Make covers for posts without an image', 'foldship' ), __( 'With the title, the category and the color of your theme, 1200 × 630 pixels, as the featured image. The font for your language is downloaded from Google Fonts once (up to 11 MB) and stays on your site.', 'foldship' ) );
$form->text(
	'file_store',
	__( 'Store new files in Cloudflare R2', 'foldship' ),
	__( 'File address of your foldship-edge Worker. New images and attachments go there instead of the uploads folder, and the media library still lists them. Leave empty to keep them on your server.', 'foldship' ),
	array(
		'type'        => 'url',
		'placeholder' => 'https://foldship-edge.example.workers.dev/…/files',
	)
);
$form->open_row( __( 'Websites allowed in embeds', 'foldship' ), 'iframe_whitelist', __( 'Separate with commas. Websites that WordPress itself supports, such as X and Spotify, need no entry; all others are shown as link cards. Enter * to allow every website (not recommended).', 'foldship' ), true );
?>
<textarea id="iframe_whitelist" name="iframe_whitelist" rows="3" spellcheck="false"><?php echo esc_textarea( (string) $settings['iframe_whitelist'] ); ?></textarea>
<?php
$form->close_row();
$form->close( __( 'Notion is the source. The next update overwrites changes made to the text in WordPress.', 'foldship' ) );

$form->open( __( 'Inline databases', 'foldship' ) );
$form->select( 'embedded_database_view', __( 'Default view', 'foldship' ), array( 'auto' => __( 'Same as Notion', 'foldship' ) ) + Form::database_views() );
$form->toggle( 'embedded_database_tabs', __( 'Show all views', 'foldship' ), __( 'With tabs, as in Notion. When off, only the first view is shown.', 'foldship' ) );
$form->repeater( 'embedded-views', array( $form, 'embedded_view_row' ), $views, __( 'Choose a view for individual databases', 'foldship' ) );
$form->close( __( 'Paste the link of a view to use its filters, sorting and properties.', 'foldship' ) );

$form->open( __( 'Databases on your own pages', 'foldship' ) );
$form->repeater( 'placed-databases', array( $form, 'placed_database_row' ), (array) $settings['placed_databases'], __( 'Add a database', 'foldship' ) );
$form->close( __( 'Paste the link of a database or of one of its views, save, and put its shortcode into any page or widget. Everybody who can see the page sees all rows of the view. Every sync updates them.', 'foldship' ) );

// github:start
$form->open( __( 'Formulas and diagrams', 'foldship' ) );
$form->toggle( 'enable_cdn', __( 'Load from a CDN', 'foldship' ), __( 'KaTeX and Mermaid come from your site by default. If the CDN cannot be reached, the files on your site are used.', 'foldship' ) );
?>
<div id="foldship-cdn" class="foldship-subrows" hidden>
	<?php
	$form->select(
		'cdn_provider',
		__( 'Provider', 'foldship' ),
		array(
			'jsdelivr' => 'jsDelivr',
			'unpkg'    => 'UNPKG',
			'cdnjs'    => 'cdnjs',
			'custom'   => __( 'Custom', 'foldship' ),
		)
	);
	?>
	<div id="foldship-custom-cdn" hidden>
		<?php
		$form->text(
			'custom_cdn_url',
			__( 'Address', 'foldship' ),
			__( 'A mirror with the same paths as jsDelivr.', 'foldship' ),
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
// github:end
