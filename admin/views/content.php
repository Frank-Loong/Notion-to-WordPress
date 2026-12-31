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

$form->open( __( 'Body', 'notion-to-wordpress' ) );
$form->segments(
	'output_format',
	__( 'Save as', 'notion-to-wordpress' ),
	array(
		'classic'   => 'HTML',
		'gutenberg' => __( 'Blocks', 'notion-to-wordpress' ),
	),
	__( 'Visitors see the same. Blocks can be viewed and adjusted one by one in the block editor.', 'notion-to-wordpress' )
);
$form->toggle( 'store_external_images', __( 'Store images from other websites, too', 'notion-to-wordpress' ), __( 'Images uploaded to Notion are always stored, because their addresses expire. By default, images from other websites load from there.', 'notion-to-wordpress' ) );
$form->open_row( __( 'Websites allowed in embeds', 'notion-to-wordpress' ), 'iframe_whitelist', __( 'Separate with commas. Websites that WordPress itself supports, such as X and Spotify, need no entry; all others are shown as link cards. Enter * to allow every website (not recommended).', 'notion-to-wordpress' ), true );
?>
<textarea id="iframe_whitelist" name="iframe_whitelist" rows="3" spellcheck="false"><?php echo esc_textarea( (string) $settings['iframe_whitelist'] ); ?></textarea>
<?php
$form->close_row();
$form->close( __( 'Notion is the source. The next update overwrites changes made to the text in WordPress.', 'notion-to-wordpress' ) );

$form->open( __( 'Inline databases', 'notion-to-wordpress' ) );
$form->select( 'embedded_database_view', __( 'Default view', 'notion-to-wordpress' ), array( 'auto' => __( 'Same as Notion', 'notion-to-wordpress' ) ) + Form::database_views() );
$form->toggle( 'embedded_database_tabs', __( 'Show all views', 'notion-to-wordpress' ), __( 'With tabs, as in Notion. When off, only the first view is shown.', 'notion-to-wordpress' ) );
$form->repeater( 'embedded-views', array( $form, 'embedded_view_row' ), $views, __( 'Choose a view for individual databases', 'notion-to-wordpress' ) );
$form->close( __( 'Paste the link of a view to use its filters, sorting and properties.', 'notion-to-wordpress' ) );

// github:start
$form->open( __( 'Formulas and diagrams', 'notion-to-wordpress' ) );
$form->toggle( 'enable_cdn', __( 'Load from a CDN', 'notion-to-wordpress' ), __( 'KaTeX and Mermaid come from your site by default. If the CDN cannot be reached, the files on your site are used.', 'notion-to-wordpress' ) );
?>
<div id="ntwp-cdn" class="ntwp-subrows" hidden>
	<?php
	$form->select(
		'cdn_provider',
		__( 'Provider', 'notion-to-wordpress' ),
		array(
			'jsdelivr' => 'jsDelivr',
			'unpkg'    => 'UNPKG',
			'cdnjs'    => 'cdnjs',
			'custom'   => __( 'Custom', 'notion-to-wordpress' ),
		)
	);
	?>
	<div id="ntwp-custom-cdn" hidden>
		<?php
		$form->text(
			'custom_cdn_url',
			__( 'Address', 'notion-to-wordpress' ),
			__( 'A mirror with the same paths as jsDelivr.', 'notion-to-wordpress' ),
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
