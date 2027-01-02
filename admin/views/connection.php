<?php
declare(strict_types=1);

/**
 * Key and databases.
 *
 * @var \Foldship\Admin\Form     $form
 * @var array<string, mixed> $settings
 */

use Foldship\Admin\Form;
use Foldship\Core\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$form->open( __( 'Notion key', 'foldship' ) );
$form->open_row( __( 'API token', 'foldship' ), 'notion_api_key', Settings::has_fixed_key() ? __( 'Set by FOLDSHIP_API_KEY in wp-config.php.', 'foldship' ) : '', true );
?>
<div class="foldship-input-group">
	<?php
	Form::input(
		array(
			'type'         => 'password',
			'id'           => 'notion_api_key',
			'name'         => 'notion_api_key',
			'autocomplete' => 'off',
			'placeholder'  => 'ntn_…',
			'disabled'     => Settings::has_fixed_key() ? '' : null,
		)
	);
	Form::icon_button(
		__( 'Show key', 'foldship' ),
		'eye',
		array(
			'id'           => 'foldship-toggle-key',
			'aria-pressed' => 'false',
		)
	);
	Form::button( __( 'Remove', 'foldship' ), 'foldship-remove-key', 'is-danger' );
	?>
</div>
<input type="checkbox" id="clear_api_key" name="clear_api_key" value="1" hidden>
<?php
$form->close_row();
$form->close();
?>
<p class="foldship-group-text"><?php esc_html_e( 'The key stays on your site and is only sent to Notion.', 'foldship' ); ?> <?php Form::link( __( 'Get a key', 'foldship' ), 'https://app.notion.com/developers/connections' ); ?></p>
<?php
$form->open( __( 'Databases and pages', 'foldship' ) );
$form->repeater( 'databases', array( $form, 'database_row' ), $settings['databases'], __( 'Add database or page', 'foldship' ) );
$form->close( __( 'Give access in Notion first: open your connection and choose the databases or pages under “Content access”.', 'foldship' ) );
?>
<section class="foldship-group" id="foldship-more-sources" hidden>
	<h3><?php esc_html_e( 'Also shared with the connection', 'foldship' ); ?></h3>
	<div class="foldship-sources"></div>
</section>
