<?php
declare(strict_types=1);

/**
 * Which Notion property fills which field.
 *
 * @var \Foldship\Admin\Form     $form
 * @var array<string, mixed> $settings
 */

use Foldship\Admin\Form;
use Foldship\Core\Settings;
use Foldship\Handlers\Field_Writer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$seo_plugin = Field_Writer::seo_plugin()['name'] ?? '';
$groups     = array(
	array(
		__( 'Post', 'foldship' ),
		array(
			'title'     => array( __( 'Title', 'foldship' ), '' ),
			'status'    => array( __( 'Status', 'foldship' ), __( '“Published” publishes the page and “Private” makes it private. Any other value saves a draft.', 'foldship' ) ),
			'post_type' => array( __( 'Type', 'foldship' ), __( 'Post, Page, or the name of a custom post type.', 'foldship' ) ),
			'date'      => array( __( 'Publish date', 'foldship' ), '' ),
			'slug'      => array( __( 'Slug', 'foldship' ), '' ),
			'author'    => array( __( 'Author', 'foldship' ), __( 'Finds the WordPress user by email, username or display name.', 'foldship' ) ),
			'password'  => array( __( 'Password', 'foldship' ), '' ),
		),
		'',
	),
	array(
		__( 'Presentation and organization', 'foldship' ),
		array(
			'excerpt'        => array( __( 'Excerpt', 'foldship' ), '' ),
			'featured_image' => array( __( 'Featured image', 'foldship' ), __( 'Without an image, the cover of the page is used. Leave the name blank to use neither.', 'foldship' ) ),
			'categories'     => array( __( 'Categories', 'foldship' ), '' ),
			'tags'           => array( __( 'Tags', 'foldship' ), '' ),
		),
		'',
	),
	array(
		__( 'Search engines', 'foldship' ),
		array(
			'seo_title'       => array( __( 'SEO title', 'foldship' ), '' ),
			'seo_description' => array( __( 'SEO description', 'foldship' ), '' ),
			'seo_keyword'     => array( __( 'Focus keyword', 'foldship' ), '' ),
		),
		'' !== $seo_plugin
			/* translators: %s: name of the active SEO plugin. */
			? sprintf( __( 'Saved to %s.', 'foldship' ), $seo_plugin )
			: __( 'Needs Yoast SEO, Rank Math, SEOPress or The SEO Framework.', 'foldship' ),
	),
);
?>
<div class="foldship-callout is-quiet" id="foldship-properties-status" role="status" hidden></div>
<datalist id="foldship-properties"></datalist>
<?php
foreach ( $groups as $index => list( $heading, $fields, $footnote ) ) {
	$form->open( $heading, 0 === $index ? __( 'Enter property names. Separate alternatives with commas: the first one that exists is used. Leave a field empty to manage it in WordPress.', 'foldship' ) : '' );
	foreach ( $fields as $field => list( $label, $help ) ) {
		$form->open_row( $label, 'mapping_' . $field, $help );
		?>
		<div class="foldship-mapping">
			<?php
			Form::input(
				array(
					'type'         => 'text',
					'id'           => 'mapping_' . $field,
					'name'         => 'field_mapping[' . $field . ']',
					'value'        => (string) ( $settings['field_mapping'][ $field ] ?? '' ),
					'list'         => 'foldship-properties',
					'data-mapping' => Settings::FIELD_NAMES[ $field ],
				)
			);
			?>
			<span class="foldship-match" data-match></span>
		</div>
		<?php
		$form->close_row();
	}
	$form->close( $footnote );
}

$form->open( __( 'Custom fields', 'foldship' ) );
$form->repeater( 'custom-fields', array( $form, 'custom_field_row' ), $settings['custom_field_mappings'], __( 'Add field', 'foldship' ) );
$form->close( __( 'Saved as WordPress custom fields. Advanced Custom Fields is supported. For the type “Taxonomy”, enter the name of the taxonomy, for example product_cat.', 'foldship' ) );
?>
<section class="foldship-group">
	<div class="foldship-rows"><div class="foldship-row"><?php Form::button( __( 'Restore default names', 'foldship' ), 'foldship-reset-mapping', 'is-plain' ); ?></div></div>
</section>
