<?php
declare(strict_types=1);

/**
 * Performance, language, logs and removal.
 *
 * @var \NTWP\Admin\Form     $form
 * @var array<string, mixed> $settings
 */

use NTWP\Admin\Form;
use NTWP\Core\Logger;
use NTWP\Utils\Database_Index_Manager;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$form->open();
$form->select(
	'plugin_language',
	__( 'Plugin language', 'notion-to-wordpress' ),
	array(
		'auto'  => __( 'Same as WordPress', 'notion-to-wordpress' ),
		'zh_CN' => '简体中文',
		'en_US' => 'English',
	)
);
$form->close();

$form->open( __( 'Performance', 'notion-to-wordpress' ) );
$form->open_row( __( 'Simultaneous requests', 'notion-to-wordpress' ), 'concurrent_requests', __( 'Slows down by itself when Notion limits requests.', 'notion-to-wordpress' ) );
?>
<div class="ntwp-range">
	<?php
	Form::input(
		array(
			'type'  => 'range',
			'id'    => 'concurrent_requests',
			'name'  => 'concurrent_requests',
			'min'   => '1',
			'max'   => '10',
			'value' => (string) $settings['concurrent_requests'],
		)
	);
	?>
	<output for="concurrent_requests"><?php echo esc_html( (string) $settings['concurrent_requests'] ); ?></output>
</div>
<?php
$form->close_row();
$has_index = Database_Index_Manager::has_recommended_indexes();
$form->open_row( __( 'Database index', 'notion-to-wordpress' ), '', __( 'Finds the post of a Notion page faster on sites with tens of thousands of posts.', 'notion-to-wordpress' ) );
Form::button( __( 'Create', 'notion-to-wordpress' ), 'ntwp-create-index', '', '', $has_index ? array( 'hidden' => '' ) : array() );
Form::button( __( 'Delete', 'notion-to-wordpress' ), 'ntwp-remove-index', '', '', $has_index ? array() : array( 'hidden' => '' ) );
$form->close_row();
$form->close();

$log_files = Logger::get_log_files();
$form->open( __( 'Logs', 'notion-to-wordpress' ) );
$form->select(
	'debug_level',
	__( 'Record', 'notion-to-wordpress' ),
	array(
		Logger::DEBUG_LEVEL_NONE    => __( 'Nothing', 'notion-to-wordpress' ),
		Logger::DEBUG_LEVEL_ERROR   => __( 'Errors', 'notion-to-wordpress' ),
		Logger::DEBUG_LEVEL_WARNING => __( 'Errors and warnings', 'notion-to-wordpress' ),
		Logger::DEBUG_LEVEL_INFO    => __( 'Results of every sync', 'notion-to-wordpress' ),
		Logger::DEBUG_LEVEL_DEBUG   => __( 'Everything (for troubleshooting)', 'notion-to-wordpress' ),
	)
);
$form->select(
	'log_retention_days',
	__( 'Keep for', 'notion-to-wordpress' ),
	array(
		7  => __( '7 days', 'notion-to-wordpress' ),
		14 => __( '14 days', 'notion-to-wordpress' ),
		30 => __( '30 days', 'notion-to-wordpress' ),
		60 => __( '60 days', 'notion-to-wordpress' ),
		0  => __( 'Forever', 'notion-to-wordpress' ),
	)
);
?>
<div id="ntwp-logs"<?php echo $log_files ? '' : ' hidden'; ?>>
	<?php $form->open_row( __( 'Log file', 'notion-to-wordpress' ), 'ntwp-log-file', '', true ); ?>
	<div class="ntwp-input-group">
		<select id="ntwp-log-file">
			<?php foreach ( $log_files as $file ) : ?>
				<option value="<?php echo esc_attr( $file ); ?>"><?php echo esc_html( (string) preg_replace( '/^debug-|-[a-f0-9]{16}|-001(?=\.log)|\.log$/', '', $file ) ); ?></option>
			<?php endforeach; ?>
		</select>
		<?php
		Form::button( __( 'View', 'notion-to-wordpress' ), 'ntwp-view-log' );
		Form::button( __( 'Clear all', 'notion-to-wordpress' ), 'ntwp-clear-logs', 'is-danger' );
		?>
	</div>
	<pre class="ntwp-log" id="ntwp-log" tabindex="0" hidden></pre>
	<?php $form->close_row(); ?>
</div>
<?php
$form->close();

$form->open( __( 'Uninstall', 'notion-to-wordpress' ) );
$form->toggle( 'delete_on_uninstall', __( 'Delete all content with the plugin', 'notion-to-wordpress' ), __( 'Permanently deletes all synced posts, pages and attachments. This cannot be undone. By default they are kept, and syncing continues after a new installation.', 'notion-to-wordpress' ) );
$form->close();
