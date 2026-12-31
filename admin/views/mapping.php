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
		__( 'Post', 'notion-to-wordpress' ),
		array(
			'title'     => array( __( 'Title', 'notion-to-wordpress' ), '' ),
			'status'    => array( __( 'Status', 'notion-to-wordpress' ), __( '“Published” publishes the page and “Private” makes it private. Any other value saves a draft.', 'notion-to-wordpress' ) ),
			'post_type' => array( __( 'Type', 'notion-to-wordpress' ), __( 'Post, Page, or the name of a custom post type.', 'notion-to-wordpress' ) ),
			'date'      => array( __( 'Publish date', 'notion-to-wordpress' ), '' ),
			'slug'      => array( __( 'Slug', 'notion-to-wordpress' ), '' ),
			'author'    => array( __( 'Author', 'notion-to-wordpress' ), __( 'Finds the WordPress user by email, username or display name.', 'notion-to-wordpress' ) ),
			'password'  => array( __( 'Password', 'notion-to-wordpress' ), '' ),
		),
		'',
	),
	array(
		__( 'Presentation and organization', 'notion-to-wordpress' ),
		array(
			'excerpt'        => array( __( 'Excerpt', 'notion-to-wordpress' ), '' ),
			'featured_image' => array( __( 'Featured image', 'notion-to-wordpress' ), __( 'Without an image, the cover of the page is used. Leave the name blank to use neither.', 'notion-to-wordpress' ) ),
			'categories'     => array( __( 'Categories', 'notion-to-wordpress' ), '' ),
			'tags'           => array( __( 'Tags', 'notion-to-wordpress' ), '' ),
		),
		'',
	),
	array(
		__( 'Search engines', 'notion-to-wordpress' ),
		array(
			'seo_title'       => array( __( 'SEO title', 'notion-to-wordpress' ), '' ),
			'seo_description' => array( __( 'SEO description', 'notion-to-wordpress' ), '' ),
			'seo_keyword'     => array( __( 'Focus keyword', 'notion-to-wordpress' ), '' ),
		),
		'' !== $seo_plugin
			/* translators: %s: name of the active SEO plugin. */
			? sprintf( __( 'Saved to %s.', 'notion-to-wordpress' ), $seo_plugin )
			: __( 'Needs Yoast SEO, Rank Math, SEOPress or The SEO Framework.', 'notion-to-wordpress' ),
	),
);
?>
<div class="ntwp-callout is-quiet" id="ntwp-properties-status" role="status" hidden></div>
<datalist id="ntwp-properties"></datalist>
<?php
foreach ( $groups as $index => list( $heading, $fields, $footnote ) ) {
	$form->open( $heading, 0 === $index ? __( 'Enter property names. Separate alternatives with commas: the first one that exists is used. Leave a field empty to manage it in WordPress.', 'notion-to-wordpress' ) : '' );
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

$form->open( __( 'Custom fields', 'notion-to-wordpress' ) );
$form->repeater( 'custom-fields', array( $form, 'custom_field_row' ), $settings['custom_field_mappings'], __( 'Add field', 'notion-to-wordpress' ) );
$form->close( __( 'Saved as WordPress custom fields. Advanced Custom Fields is supported. For the type “Taxonomy”, enter the name of the taxonomy, for example product_cat.', 'notion-to-wordpress' ) );
?>
<section class="ntwp-group">
	<div class="ntwp-rows"><div class="ntwp-row"><?php Form::button( __( 'Restore default names', 'notion-to-wordpress' ), 'ntwp-reset-mapping', 'is-plain' ); ?></div></div>
</section>
