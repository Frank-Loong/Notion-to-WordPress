<?php
declare(strict_types=1);

/**
 * Performance, language, logs and removal.
 *
 * @var \Foldship\Admin\Form     $form
 * @var array<string, mixed> $settings
 */

use Foldship\Admin\Form;
use Foldship\Core\Logger;
use Foldship\Utils\Database_Index_Manager;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$form->open();
$form->select(
	'plugin_language',
	__( 'Plugin language', 'foldship' ),
	array(
		'auto'  => __( 'Same as WordPress', 'foldship' ),
		'zh_CN' => '简体中文',
		'en_US' => 'English',
	)
);
$form->close();

$form->open( __( 'Performance', 'foldship' ) );
$form->open_row( __( 'Simultaneous requests', 'foldship' ), 'concurrent_requests', __( 'Slows down by itself when Notion limits requests.', 'foldship' ) );
?>
<div class="foldship-range">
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
$form->open_row( __( 'Database index', 'foldship' ), '', __( 'Finds the post of a Notion page faster on sites with tens of thousands of posts.', 'foldship' ) );
Form::button( __( 'Create', 'foldship' ), 'foldship-create-index', '', '', $has_index ? array( 'hidden' => '' ) : array() );
Form::button( __( 'Delete', 'foldship' ), 'foldship-remove-index', '', '', $has_index ? array() : array( 'hidden' => '' ) );
$form->close_row();
$form->close();

$log_files = Logger::get_log_files();
$form->open( __( 'Logs', 'foldship' ) );
$form->select(
	'debug_level',
	__( 'Record', 'foldship' ),
	array(
		Logger::DEBUG_LEVEL_NONE    => __( 'Nothing', 'foldship' ),
		Logger::DEBUG_LEVEL_ERROR   => __( 'Errors', 'foldship' ),
		Logger::DEBUG_LEVEL_WARNING => __( 'Errors and warnings', 'foldship' ),
		Logger::DEBUG_LEVEL_INFO    => __( 'Results of every sync', 'foldship' ),
		Logger::DEBUG_LEVEL_DEBUG   => __( 'Everything (for troubleshooting)', 'foldship' ),
	)
);
$form->select(
	'log_retention_days',
	__( 'Keep for', 'foldship' ),
	array(
		7  => __( '7 days', 'foldship' ),
		14 => __( '14 days', 'foldship' ),
		30 => __( '30 days', 'foldship' ),
		60 => __( '60 days', 'foldship' ),
		0  => __( 'Forever', 'foldship' ),
	)
);
?>
<div id="foldship-logs"<?php echo $log_files ? '' : ' hidden'; ?>>
	<?php $form->open_row( __( 'Log file', 'foldship' ), 'foldship-log-file', '', true ); ?>
	<div class="foldship-input-group">
		<select id="foldship-log-file">
			<?php foreach ( $log_files as $file ) : ?>
				<option value="<?php echo esc_attr( $file ); ?>"><?php echo esc_html( (string) preg_replace( '/^debug-|-[a-f0-9]{16}|-001(?=\.log)|\.log$/', '', $file ) ); ?></option>
			<?php endforeach; ?>
		</select>
		<?php
		Form::button( __( 'View', 'foldship' ), 'foldship-view-log' );
		Form::button( __( 'Clear all', 'foldship' ), 'foldship-clear-logs', 'is-danger' );
		?>
	</div>
	<pre class="foldship-log" id="foldship-log" tabindex="0" hidden></pre>
	<?php $form->close_row(); ?>
</div>
<?php
$form->close();

$form->open( __( 'Uninstall', 'foldship' ) );
$form->toggle( 'delete_on_uninstall', __( 'Delete all content with the plugin', 'foldship' ), __( 'Permanently deletes all synced posts, pages and attachments. This cannot be undone. By default they are kept, and syncing continues after a new installation.', 'foldship' ) );
$form->close();
