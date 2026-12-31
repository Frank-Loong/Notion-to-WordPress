<?php
declare(strict_types=1);

/**
 * Key and databases.
 *
 * @var \NTWP\Admin\Form     $form
 * @var array<string, mixed> $settings
 */

use NTWP\Admin\Form;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$form->open( __( 'Notion key', 'notion-to-wordpress' ) );
$form->open_row( __( 'Internal integration secret', 'notion-to-wordpress' ), 'notion_api_key', '', true );
?>
<div class="ntwp-input-group">
	<?php
	Form::input(
		array(
			'type'         => 'password',
			'id'           => 'notion_api_key',
			'name'         => 'notion_api_key',
			'autocomplete' => 'off',
			'placeholder'  => 'ntn_…',
		)
	);
	Form::icon_button(
		__( 'Show key', 'notion-to-wordpress' ),
		'eye',
		array(
			'id'           => 'ntwp-toggle-key',
			'aria-pressed' => 'false',
		)
	);
	Form::button( __( 'Remove', 'notion-to-wordpress' ), 'ntwp-remove-key', 'is-danger' );
	?>
</div>
<input type="checkbox" id="clear_api_key" name="clear_api_key" value="1" hidden>
<?php
$form->close_row();
$form->close();
?>
<p class="ntwp-group-text"><?php esc_html_e( 'The key stays on your site and is only used to read from Notion.', 'notion-to-wordpress' ); ?> <?php Form::link( __( 'Get a key', 'notion-to-wordpress' ), 'https://www.notion.so/my-integrations' ); ?></p>
<?php
$form->open( __( 'Notion databases', 'notion-to-wordpress' ) );
$form->repeater( 'databases', array( $form, 'database_row' ), $settings['databases'], __( 'Add database', 'notion-to-wordpress' ) );
$form->close( __( 'Give access in Notion first: open the database and choose your integration under “Connections” in the “···” menu.', 'notion-to-wordpress' ) );
