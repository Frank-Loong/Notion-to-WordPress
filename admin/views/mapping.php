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
use Foldship\Handlers\Post_Languages;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$seo_plugin      = Field_Writer::seo_plugin()['name'] ?? '';
$language_plugin = Post_Languages::plugin();
$labels          = Form::field_labels();
$groups          = array(
	array(
		__( 'Post', 'foldship' ),
		array(
			'title'     => array( $labels['title'], '' ),
			'status'    => array( $labels['status'], __( 'A status, select or checkbox. A checked box publishes the page.', 'foldship' ) ),
			'post_type' => array( $labels['post_type'], __( 'Post, Page, or the name of a custom post type.', 'foldship' ) ),
			'date'      => array( $labels['date'], '' ),
			'slug'      => array( $labels['slug'], '' ),
			'author'    => array( $labels['author'], __( 'Finds the WordPress user by email, username or display name.', 'foldship' ) ),
			'password'  => array( $labels['password'], '' ),
			'sticky'    => array( $labels['sticky'], __( 'A checkbox.', 'foldship' ) ),
			'comments'  => array( $labels['comments'], __( 'A checkbox.', 'foldship' ) ),
		),
		'',
	),
	array(
		__( 'Presentation and organization', 'foldship' ),
		array(
			'excerpt'        => array( $labels['excerpt'], '' ),
			'featured_image' => array( $labels['featured_image'], __( 'Without an image, the cover of the page is used. Leave the name blank to use neither.', 'foldship' ) ),
			'categories'     => array( $labels['categories'], __( '“Recipes > Cakes” is the category “Cakes” in “Recipes”.', 'foldship' ) ),
			'tags'           => array( $labels['tags'], '' ),
		),
		'',
	),
	array(
		__( 'Languages', 'foldship' ),
		array(
			'language'     => array( $labels['language'], __( 'The name or code of a language, for example “English” or “en”.', 'foldship' ) ),
			'translations' => array( $labels['translations'], __( 'A relation to the same page in other languages.', 'foldship' ) ),
		),
		'' !== $language_plugin
			/* translators: %s: name of the active plugin. */
			? sprintf( __( 'Saved to %s.', 'foldship' ), $language_plugin )
			: __( 'Needs Polylang or WPML.', 'foldship' ),
	),
	array(
		__( 'Search engines', 'foldship' ),
		array(
			'seo_title'       => array( $labels['seo_title'], '' ),
			'seo_description' => array( $labels['seo_description'], '' ),
			'seo_keyword'     => array( $labels['seo_keyword'], '' ),
		),
		'' !== $seo_plugin
			/* translators: %s: name of the active plugin. */
			? sprintf( __( 'Saved to %s.', 'foldship' ), $seo_plugin )
			: __( 'Needs Yoast SEO, All in One SEO, Rank Math, SEOPress or The SEO Framework.', 'foldship' ),
	),
);
if ( isset( $labels['price'] ) ) {
	$groups[] = array(
		'WooCommerce',
		array(
			'price'      => array( $labels['price'], '' ),
			'sale_price' => array( $labels['sale_price'], '' ),
			'sku'        => array( $labels['sku'], '' ),
			'stock'      => array( $labels['stock'], __( 'A number, or a checkbox for “in stock”. Orders keep reducing the stock in the shop, until you change the number in Notion.', 'foldship' ) ),
			'gallery'    => array( $labels['gallery'], '' ),
		),
		__( 'For pages of the type “product”. Their categories and tags are those of the shop.', 'foldship' ),
	);
}
$statuses = array(
	'publish' => array( __( 'Published', 'foldship' ), __( 'Values that publish the page, separated by commas.', 'foldship' ) ),
	'pending' => array( __( 'Pending review', 'foldship' ), __( 'Values that wait for approval in WordPress.', 'foldship' ) ),
	'private' => array( __( 'Private', 'foldship' ), __( 'Values that make it private.', 'foldship' ) ),
);
?>
<div class="foldship-callout is-quiet" id="foldship-properties-status" role="status" hidden></div>
<datalist id="foldship-properties"></datalist>
<datalist id="foldship-statuses"></datalist>
<?php
/** A name to look for in Notion, and what was found there. */
$print_name = static function ( string $id, string $name, string $label, string $help, string $value, string $default_value, string $kind ) use ( $form ): void {
	$form->open_row( $label, $id, $help );
	echo '<div class="foldship-mapping">';
	Form::input(
		array(
			'type'          => 'text',
			'id'            => $id,
			'name'          => $name,
			'value'         => $value,
			'list'          => 'foldship-' . $kind,
			'data-' . $kind => '',
			'data-default'  => $default_value,
		)
	);
	echo '<span class="foldship-match" data-match></span></div>';
	$form->close_row();
};

foreach ( $groups as $index => list( $heading, $fields, $footnote ) ) {
	$form->open( $heading, 0 === $index ? __( 'Enter property names. Separate alternatives with commas: the first one that exists is used. Leave a field empty to manage it in WordPress.', 'foldship' ) : '' );
	foreach ( $fields as $field => list( $label, $help ) ) {
		$print_name( 'mapping_' . $field, 'field_mapping[' . $field . ']', $label, $help, (string) ( $settings['field_mapping'][ $field ] ?? '' ), Settings::FIELD_NAMES[ $field ], 'properties' );
	}
	$form->close( $footnote );
	if ( 0 === $index ) {
		$form->open( __( 'What the status means', 'foldship' ) );
		foreach ( $statuses as $value => list( $label, $help ) ) {
			$print_name( 'status_' . $value, 'status_names[' . $value . ']', $label, $help, (string) ( $settings['status_names'][ $value ] ?? '' ), Settings::STATUS_NAMES[ $value ], 'statuses' );
		}
		$form->segments(
			'unpublished_pages',
			__( 'All other pages', 'foldship' ),
			array(
				'draft' => __( 'Save as draft', 'foldship' ),
				'skip'  => __( 'Do not import', 'foldship' ),
			),
			__( 'A post that exists already becomes a draft either way.', 'foldship' )
		);
		$form->close();
		$form->open( __( 'Posts that exist already', 'foldship' ) );
		$form->toggle( 'adopt_posts', __( 'Take over posts with the same slug', 'foldship' ), __( 'A new page replaces the post that has its slug, instead of creating a second one. The former text stays in the revisions.', 'foldship' ) );
		$form->close();
	}
}

$form->open( __( 'Custom fields', 'foldship' ) );
$form->repeater( 'custom-fields', array( $form, 'custom_field_row' ), $settings['custom_field_mappings'], __( 'Add field', 'foldship' ) );
$form->close( __( 'Saved as WordPress custom fields. Advanced Custom Fields, Meta Box, Pods and JetEngine are supported. For the type “Taxonomy”, enter the name of the taxonomy, for example product_cat.', 'foldship' ) );

$form->open( __( 'Address in Notion', 'foldship' ) );
$print_name( 'address_property', 'address_property', __( 'Write the address of the post to', 'foldship' ), __( 'A property of the type URL or text. Leave it empty, and the plugin changes nothing in Notion.', 'foldship' ), (string) $settings['address_property'], '', 'properties' );
$form->close( __( 'The integration needs the capability to update content for this.', 'foldship' ) );
?>
<section class="foldship-group">
	<div class="foldship-rows"><div class="foldship-row"><?php Form::button( __( 'Restore default names', 'foldship' ), 'foldship-reset-mapping', 'is-plain' ); ?></div></div>
</section>
