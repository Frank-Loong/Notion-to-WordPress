<?php
declare(strict_types=1);

namespace Foldship\Admin;

use Foldship\Services\Database_Config;
use Foldship\Services\Sync_Manager;
use WP_Admin_Bar;
use WP_Post;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Links between a post and its Notion page: in the list of posts, in the editor, and on the site itself. */
final class Post_Screens {

	private const ACTION   = 'foldship_sync_posts';
	private const NONCE    = 'foldship_post_settings';
	private const KEEP_KEY = '_notion_protect_from_deletion';

	public function register(): void {
		add_filter( 'post_row_actions', array( $this, 'add_row_actions' ), 10, 2 );
		add_filter( 'page_row_actions', array( $this, 'add_row_actions' ), 10, 2 );
		add_action( 'admin_init', array( $this, 'register_bulk_actions' ) );
		add_action( 'admin_post_' . self::ACTION, array( $this, 'sync_one' ) );
		add_action( 'admin_notices', array( $this, 'show_result' ) );
		add_action( 'add_meta_boxes', array( $this, 'add_meta_box' ), 10, 2 );
		add_action( 'save_post', array( $this, 'save_meta_box' ) );
	}

	/**
	 * @param array<string, string> $actions
	 * @param WP_Post               $post
	 * @return array<string, string>
	 */
	public function add_row_actions( $actions, $post ): array {
		$url = self::notion_url( $post->ID );
		if ( '' === $url || 'trash' === $post->post_status || ! current_user_can( 'edit_post', $post->ID ) ) {
			return $actions;
		}
		return array_merge(
			$actions,
			array(
				'foldship_open' => '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html__( 'Open in Notion', 'foldship' ) . '</a>',
				'foldship_sync' => '<a href="' . esc_url( self::sync_url( $post->ID ) ) . '">' . esc_html__( 'Update from Notion', 'foldship' ) . '</a>',
			)
		);
	}

	public function register_bulk_actions(): void {
		foreach ( get_post_types( array( 'show_ui' => true ) ) as $post_type ) {
			add_filter( "bulk_actions-edit-$post_type", array( $this, 'add_bulk_action' ) );
			add_filter( "handle_bulk_actions-edit-$post_type", array( $this, 'sync_many' ), 10, 3 );
		}
	}

	/**
	 * @param array<string, string> $actions
	 * @return array<string, string>
	 */
	public function add_bulk_action( $actions ): array {
		$actions[ self::ACTION ] = __( 'Update from Notion', 'foldship' );
		return $actions;
	}

	/**
	 * WordPress has checked the nonce of the list.
	 *
	 * @param string          $redirect
	 * @param string          $action
	 * @param array<int, int> $post_ids
	 */
	public function sync_many( $redirect, $action, $post_ids ): string {
		if ( self::ACTION !== $action ) {
			return $redirect;
		}
		self::remember( self::sync( array_filter( array_map( 'intval', $post_ids ), static fn( int $id ): bool => current_user_can( 'edit_post', $id ) ) ) );
		return $redirect;
	}

	public function sync_one(): void {
		$post_id = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0;
		check_admin_referer( self::ACTION . $post_id );
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			wp_die( esc_html__( 'You do not have permission to do this', 'foldship' ), '', array( 'response' => 403 ) );
		}
		$notice = self::sync( array( $post_id ) );
		$back   = wp_get_referer();
		if ( isset( $_GET['view'] ) ) {
			// Themes have no place for messages. The new content shows that it worked.
			if ( 'success' !== $notice[0] ) {
				wp_die( esc_html( $notice[1] ), 'Foldship', array( 'back_link' => true ) );
			}
			$back = get_permalink( $post_id );
		} else {
			self::remember( $notice );
		}
		wp_safe_redirect( $back ? $back : admin_url( 'edit.php' ) );
		exit;
	}

	/**
	 * @param array<int, int> $post_ids
	 * @return array{0: string, 1: string} Kind of notice, and its text.
	 */
	private static function sync( array $post_ids ): array {
		$result = Sync_Manager::sync_posts( $post_ids );
		if ( is_wp_error( $result ) ) {
			return array( 'error', $result->get_error_message() );
		}
		if ( $result['failed'] > 0 ) {
			return array( 'error', implode( ' ', array_column( $result['errors'], 'message' ) ) );
		}
		$changed = $result['imported'] + $result['updated'] + $result['deleted'];
		return $changed > 0
			/* translators: %d: number of posts. */
			? array( 'success', sprintf( __( 'Items updated from Notion: %d.', 'foldship' ), $changed ) )
			: array( 'warning', __( 'The Notion page could not be read. The content was left as it is.', 'foldship' ) );
	}

	/** @param array{0: string, 1: string} $notice For the next page of the dashboard. */
	private static function remember( array $notice ): void {
		set_transient( 'foldship_notice_' . get_current_user_id(), $notice, MINUTE_IN_SECONDS );
	}

	public function show_result(): void {
		$notice = get_transient( 'foldship_notice_' . get_current_user_id() );
		if ( is_array( $notice ) ) {
			delete_transient( 'foldship_notice_' . get_current_user_id() );
			echo '<div class="notice notice-' . esc_attr( $notice[0] ) . ' is-dismissible"><p>' . esc_html( $notice[1] ) . '</p></div>';
		}
	}

	// ==================== Site ====================

	/** @param WP_Admin_Bar $bar */
	public static function add_to_admin_bar( $bar ): void {
		$post_id = is_admin() || ! is_singular() ? 0 : (int) get_queried_object_id();
		$url     = $post_id > 0 ? self::notion_url( $post_id ) : '';
		if ( '' === $url || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$bar->add_node(
			array(
				'id'    => 'foldship',
				'title' => esc_html__( 'Edit in Notion', 'foldship' ),
				'href'  => $url,
				'meta'  => array(
					'target' => '_blank',
					'rel'    => 'noopener',
				),
			)
		);
		$bar->add_node(
			array(
				'parent' => 'foldship',
				'id'     => 'foldship-sync',
				'title'  => esc_html__( 'Update from Notion', 'foldship' ),
				'href'   => add_query_arg( 'view', '1', self::sync_url( $post_id ) ),
			)
		);
	}

	// ==================== Editor ====================

	/**
	 * @param string $post_type
	 * @param mixed  $post
	 */
	public function add_meta_box( $post_type, $post ): void {
		if ( $post instanceof WP_Post && '' !== self::notion_url( $post->ID ) ) {
			add_meta_box( 'foldship', 'Notion', array( $this, 'print_meta_box' ), $post_type, 'side', 'high' );
		}
	}

	/** @param WP_Post $post */
	public function print_meta_box( $post ): void {
		wp_nonce_field( self::NONCE, self::NONCE, false );
		?>
		<p><?php esc_html_e( 'This content comes from Notion. Edit it there: the next update overwrites changes made here.', 'foldship' ); ?></p>
		<p>
			<a class="button button-primary" href="<?php echo esc_url( self::notion_url( $post->ID ) ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Edit in Notion', 'foldship' ); ?></a>
			<a class="button" href="<?php echo esc_url( self::sync_url( $post->ID ) ); ?>"><?php esc_html_e( 'Update now', 'foldship' ); ?></a>
		</p>
		<p><label><input type="checkbox" name="<?php echo esc_attr( self::KEEP_KEY ); ?>" value="yes"<?php checked( get_post_meta( $post->ID, self::KEEP_KEY, true ), 'yes' ); ?>> <?php esc_html_e( 'Keep when deleted in Notion', 'foldship' ); ?></label></p>
		<?php
	}

	/** @param int $post_id */
	public function save_meta_box( $post_id ): void {
		$nonce = isset( $_POST[ self::NONCE ] ) ? sanitize_key( $_POST[ self::NONCE ] ) : '';
		if ( ! wp_verify_nonce( $nonce, self::NONCE ) || wp_is_post_revision( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		if ( isset( $_POST[ self::KEEP_KEY ] ) ) {
			update_post_meta( $post_id, self::KEEP_KEY, 'yes' );
		} else {
			delete_post_meta( $post_id, self::KEEP_KEY );
		}
	}

	// ==================== Addresses ====================

	/** Address of the Notion page, or nothing for posts from elsewhere. */
	private static function notion_url( int $post_id ): string {
		$page_id = Database_Config::normalize_hex_id( (string) get_post_meta( $post_id, '_notion_page_id', true ) );
		return '' === $page_id ? '' : 'https://www.notion.so/' . $page_id;
	}

	private static function sync_url( int $post_id ): string {
		return wp_nonce_url( admin_url( 'admin-post.php?action=' . self::ACTION . '&post=' . $post_id ), self::ACTION . $post_id );
	}
}
