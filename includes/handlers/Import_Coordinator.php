<?php
declare(strict_types=1);

namespace NTWP\Handlers;

use NTWP\Core\Logger;
use NTWP\Core\Security;
use NTWP\Core\Text_Processor;
use NTWP\Services\API;
use NTWP\Services\API_Exception;
use NTWP\Services\Attachment_Processor;
use NTWP\Services\Content_Converter;
use NTWP\Services\Database_Config;
use NTWP\Services\Incremental_Detector;
use NTWP\Services\Link_Preview;
use NTWP\Services\Metadata_Extractor;
use Throwable;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Imports the pages of one Notion database, including their child pages.
 *
 * A run is a plain array that moves through two phases: "list" compares the
 * database with the site and fills a queue, "import" works through that queue.
 * It can be stored after every step and continued by another request.
 */
class Import_Coordinator {

	/** Queue value of a page that disappeared from the listing and must be checked. */
	private const VERIFY = -1;

	private const PREFETCH            = 25;
	/** Pages whose content is read together. Few, because all of it is kept in memory. */
	private const PREFETCH_CONTENT    = 10;
	private const MAX_CACHED_PAGES    = 300;
	/** Pages without a sign of change that one scheduled sync looks at; the next one continues with others. */
	private const MAX_ROUTINE_CHECKS  = 100;
	private const MAX_MEDIA_ATTEMPTS  = 3;
	private const MAX_PAGE_CRASHES    = 2;
	private const MAX_FAILURES_IN_ROW = 3;
	private const MAX_LISTED_ERRORS   = 20;

	public API $notion_api;
	private string $database_id;
	/** @var array<string, mixed> */
	private array $field_mapping;
	/** @var array<int, array<string, string>>|null */
	private ?array $custom_field_mappings = null;

	/** @var array<string, array{page: array<string, mixed>|Throwable, read_at: int}> Pages read in this request. */
	private array $pages = array();
	/** @var array<string, array<int, array<string, mixed>>|Throwable> Blocks of the next pages of the queue. */
	private array $contents = array();
	/** @var array<string, array<string, mixed>>|null Imported posts by Notion ID. */
	private ?array $posts = null;
	/** @var array<string, string>|null */
	private ?array $skipped = null;

	/** @param array<string, mixed> $field_mapping */
	public function __construct( API $notion_api, string $database_id, array $field_mapping = array() ) {
		$this->notion_api    = $notion_api;
		$this->database_id   = $database_id;
		$this->field_mapping = $field_mapping;
	}

	/** @param array<int, array<string, string>> $mappings */
	public function set_custom_field_mappings( array $mappings ): void {
		$this->custom_field_mappings = $mappings;
	}

	/**
	 * Import the whole database in one go.
	 *
	 * @return array<string, mixed>|WP_Error Statistics.
	 */
	public function import_pages( bool $check_deletions = true, bool $incremental = true, bool $force_refresh = false ) {
		$run = self::new_run( $check_deletions, $incremental && ! $force_refresh );
		try {
			$this->advance( $run, static fn(): bool => true );
			return $run['stats'];
		} catch ( API_Exception $error ) {
			return new WP_Error( 'import_failed', $error->getMessage() );
		}
	}

	/** @return array<string, mixed> */
	public static function new_run( bool $check_deletions, bool $incremental ): array {
		return array(
			'phase'    => 'list',
			'full'     => $check_deletions || ! $incremental,
			'verify'   => $check_deletions,
			'force'    => ! $incremental,
			// Look at embedded databases and synced blocks again even if they were checked recently.
			'fresh'    => false,
			'started'  => time(),
			'since'    => '',
			'position' => null,
			'seen'     => array(),
			'queue'    => array(),
			'done'     => 0,
			'current'  => '',
			'crashes'  => 0,
			'failing'  => 0,
			'stats'    => array(
				'total'    => 0,
				'imported' => 0,
				'updated'  => 0,
				'skipped'  => 0,
				'deleted'  => 0,
				'failed'   => 0,
				'errors'   => array(),
			),
		);
	}

	/**
	 * A run for single pages, for example those named by a webhook.
	 *
	 * @param array<string, int> $pages Parent post ID by Notion ID.
	 * @return array<string, mixed>
	 */
	public static function new_page_run( array $pages ): array {
		return array_merge( self::new_run( false, true ), array( 'phase' => 'import', 'pages_only' => true, 'queue' => $pages ) );
	}

	/**
	 * Continue a run.
	 *
	 * @param array<string, mixed> $run
	 * @param callable             $checkpoint Called with the run in a state that can be continued later; returns false to pause.
	 * @return bool Whether the run is finished.
	 * @throws API_Exception When Notion cannot be read at all.
	 */
	public function advance( array &$run, callable $checkpoint ): bool {
		if ( 'list' === $run['phase'] && ! $this->list_pages( $run, $checkpoint ) ) {
			return false;
		}

		$retrying = '' !== $run['current'];
		while ( $run['queue'] ) {
			$id = (string) array_key_first( $run['queue'] );
			if ( $retrying && $run['current'] === $id ) {
				// The previous request died while importing this page.
				++$run['crashes'];
			} else {
				$run['crashes'] = 0;
			}
			$retrying       = false;
			$run['current'] = $id;
			if ( ! $checkpoint( $run ) ) {
				$run['current'] = '';
				return false;
			}

			$parent = (int) $run['queue'][ $id ];
			try {
				$this->prefetch( $run['queue'], $id );
				if ( $run['crashes'] > self::MAX_PAGE_CRASHES ) {
					$this->skip_page( $id );
					throw new \RuntimeException( __( '处理该页面时进程多次中断（内存或执行时间不足），已跳过。再次编辑该页面或执行完全同步时会重试。', 'notion-to-wordpress' ) );
				}
				$result         = $this->process_page( $id, $parent, $run );
				$run['failing'] = 0;
				if ( isset( $run['stats'][ $result ] ) ) {
					++$run['stats'][ $result ];
				}
			} catch ( Throwable $error ) {
				++$run['stats']['failed'];
				self::add_error( $run, $this->page_label( $id ), $error->getMessage() );
				Logger::error_log( sprintf( '页面 %s 导入失败: %s', $id, $error->getMessage() ), 'Page Import' );
				$run['failing'] = $error instanceof API_Exception && $error->is_retryable() ? $run['failing'] + 1 : 0;
				if ( $run['failing'] >= self::MAX_FAILURES_IN_ROW ) {
					throw $error;
				}
			}
			unset( $run['queue'][ $id ], $this->pages[ $id ] );
			$run['current'] = '';
			++$run['done'];
			if ( 0 === $run['done'] % 50 && function_exists( 'wp_cache_flush_runtime' ) ) {
				wp_cache_flush_runtime();
			}
		}

		$this->finish( $run );
		return true;
	}

	// ==================== Listing ====================

	/** @param array<string, mixed> $run */
	private function list_pages( array &$run, callable $checkpoint ): bool {
		$settings = $this->settings_hash();
		if ( null === $run['position'] && ! $run['full'] ) {
			$state = Database_Config::get_sync_state( $this->database_id );
			if ( '' !== $state['cursor'] && $state['settings'] === $settings ) {
				$run['since'] = gmdate( 'Y-m-d\TH:i:s\Z', (int) strtotime( $state['cursor'] ) - 2 * MINUTE_IN_SECONDS );
			}
		}

		$resumed = null !== $run['position'];
		while ( true ) {
			try {
				$batch = $this->notion_api->query_database( $this->database_id, $run['position'], $run['since'] );
			} catch ( API_Exception $error ) {
				if ( ! $resumed || 400 !== $error->getCode() ) {
					throw $error;
				}
				// The stored position has expired: list again, unchanged pages are skipped quickly.
				$run['position'] = null;
				$run['seen']     = array();
				$resumed         = false;
				continue;
			}
			$read_at = time();
			foreach ( $batch['results'] as $page ) {
				$id = Database_Config::normalize_hex_id( (string) ( $page['id'] ?? '' ) );
				if ( '' === $id || self::is_trashed( $page ) ) {
					continue;
				}
				if ( $run['full'] ) {
					$run['seen'][ $id ] = 1;
				}
				try {
					$needed = $this->needs_import( $id, $page, 0, $run );
				} catch ( Throwable $error ) {
					// One unreadable page must not stop the others; importing it reports the reason.
					$needed = true;
				}
				if ( $needed && ! isset( $run['queue'][ $id ] ) ) {
					$run['queue'][ $id ] = 0;
					if ( count( $this->pages ) < self::MAX_CACHED_PAGES ) {
						$this->pages[ $id ] = array( 'page' => $page, 'read_at' => $read_at );
					}
				}
			}
			$run['position'] = $batch['next'];
			if ( null === $run['position'] ) {
				break;
			}
			if ( ! $checkpoint( $run ) ) {
				return false;
			}
		}

		$this->queue_known_posts( $run );
		$run['seen']  = array();
		$run['phase'] = 'import';
		return true;
	}

	/**
	 * Queue what the listing cannot tell: rows that are gone, child pages, and pages
	 * that show content from elsewhere.
	 *
	 * @param array<string, mixed> $run
	 */
	private function queue_known_posts( array &$run ): void {
		$children = array();
		$missing  = array();
		foreach ( $this->posts() as $id => $post ) {
			if ( isset( $run['queue'][ $id ] ) || isset( $run['seen'][ $id ] ) || ( 'trash' === $post['status'] && ! $post['trashed'] ) ) {
				continue;
			}
			if ( $post['parent'] > 0 ) {
				$children[ $id ] = $post['parent'];
			} elseif ( $run['full'] && $run['verify'] && ! $post['trashed'] ) {
				$missing[ $id ] = self::VERIFY;
			} elseif ( ! $run['full'] && ! $post['trashed'] && ( $post['volatile'] || '' === $post['fingerprint'] ) ) {
				$run['queue'][ $id ] = 0;
			}
		}
		if ( ! $run['force'] && ! $run['fresh'] ) {
			$children = $this->routine_share( $children );
			$missing  = $this->routine_share( $missing );
		}
		// Parents are created before their children, so this order handles a parent first.
		asort( $children );
		$run['queue'] += $missing + $children;
	}

	/**
	 * Notion has no list of edited child pages, so each one costs a request. Large sites take turns.
	 *
	 * @param array<string, int> $pages
	 * @return array<string, int>
	 */
	private function routine_share( array $pages ): array {
		$shares = (int) ceil( count( $pages ) / self::MAX_ROUTINE_CHECKS );
		return $shares < 2 ? $pages : array_chunk( $pages, self::MAX_ROUTINE_CHECKS, true )[ Database_Config::get_sync_state( $this->database_id )['round'] % $shares ];
	}

	/**
	 * @param array<string, mixed> $page
	 * @param array<string, mixed> $run
	 */
	private function needs_import( string $id, array $page, int $parent, array $run ): bool {
		if ( ! $run['force'] && ( $this->skipped_pages()[ $id ] ?? '' ) === ( $page['last_edited_time'] ?? null ) ) {
			return false;
		}
		$post = $this->posts()[ $id ] ?? null;
		if ( null === $post ) {
			return true;
		}
		if ( 'trash' === $post['status'] && ! $post['trashed'] ) {
			// Someone trashed it in WordPress: respect that until the page is edited again.
			return '' !== $post['edited'] && $post['edited'] !== ( $page['last_edited_time'] ?? '' );
		}
		return $run['force'] || $post['trashed'] || ( $run['fresh'] && $post['volatile'] )
			|| $post['fingerprint'] !== $this->fingerprint( $page, $this->metadata( $page, $parent ), $parent, $post['volatile'] );
	}

	// ==================== Single page ====================

	/**
	 * Read the next pages of the queue together.
	 *
	 * @param array<string, int> $queue
	 */
	private function prefetch( array $queue, string $id ): void {
		if ( isset( $this->pages[ $id ] ) ) {
			return;
		}
		$ids = array();
		foreach ( array_slice( $queue, 0, self::PREFETCH, true ) as $next => $parent ) {
			if ( ! isset( $this->pages[ $next ] ) ) {
				$ids[] = (string) $next;
			}
		}
		foreach ( $this->notion_api->get_pages( $ids ) as $page_id => $page ) {
			$this->pages[ $page_id ] = array( 'page' => $page, 'read_at' => time() );
		}
	}

	/**
	 * Blocks of a page. Reads those of the next pages in the queue at the same time.
	 *
	 * @param array<string, mixed> $run
	 * @return array<int, array<string, mixed>>
	 */
	private function content( string $id, array $run ): array {
		if ( ! isset( $this->contents[ $id ] ) ) {
			$page_ids = array( $id => $this->pages[ $id ]['page']['id'] );
			// After a crash, or when Notion is failing, one page at a time shows which one is the problem.
			$limit = 0 === $run['crashes'] + $run['failing'] ? self::PREFETCH_CONTENT : 1;
			foreach ( $run['queue'] as $next => $parent ) {
				if ( count( $page_ids ) >= $limit || ! isset( $this->pages[ $next ] ) ) {
					break;
				}
				$page = $this->pages[ $next ]['page'];
				if ( self::VERIFY !== $parent && is_array( $page ) && ! self::is_trashed( $page ) && $this->needs_import( (string) $next, $page, $this->resolve_parent( $page, $parent ), $run ) ) {
					$page_ids[ $next ] = $page['id'];
				}
			}
			$contents = $this->notion_api->get_page_contents( array_values( $page_ids ) );
			foreach ( $page_ids as $next => $page_id ) {
				$this->contents[ $next ] = $contents[ $page_id ];
			}
		}
		$blocks = $this->contents[ $id ];
		unset( $this->contents[ $id ] );
		if ( $blocks instanceof Throwable ) {
			throw $blocks;
		}
		return $blocks;
	}

	/**
	 * @param array<string, mixed> $run
	 * @return string Name of the counter to increase, or "unchanged".
	 */
	private function process_page( string $id, int $parent, array &$run ): string {
		$page = $this->pages[ $id ]['page'];
		$post = $this->posts()[ $id ] ?? null;
		if ( $page instanceof API_Exception && $page->is_inaccessible() ) {
			// Deleted and "no longer shared" look the same from here, so nothing is removed.
			Logger::warning_log( '无法读取来源页面，保留本地内容: ' . $id, 'Page Import' );
			return 'unchanged';
		}
		if ( $page instanceof Throwable ) {
			throw $page;
		}
		if ( self::is_trashed( $page ) ) {
			return null !== $post && 'trash' !== $post['status'] && $this->trash_post( $id, $post['id'] ) ? 'deleted' : 'unchanged';
		}
		if ( self::VERIFY === $parent ) {
			return 'unchanged';
		}

		$parent = $this->resolve_parent( $page, $parent );
		if ( ! $this->needs_import( $id, $page, $parent, $run ) ) {
			return 'unchanged';
		}

		$metadata = $this->metadata( $page, $parent );
		$blocks   = $this->content( $id, $run );
		$content  = $this->render( $page['id'], $blocks );
		if ( false === strpos( $content, 'notion-breadcrumb' ) && $parent > 0 && 'publish' === get_post_status( $parent ) ) {
			$content = '<nav class="notion-parent-page"><a href="' . esc_url( (string) get_permalink( $parent ) ) . '">' . esc_html( wp_strip_all_tags( get_the_title( $parent ) ) ) . '</a></nav>' . $content;
		}

		// A page moved here from another database keeps its post.
		$existing = $post['id'] ?? Integrator::get_post_by_notion_id( $id );
		$existing = null === $post && 'trash' === get_post_status( $existing ) ? 0 : $existing;
		$post_id  = Integrator::create_or_update_post( $metadata, $content, Integrator::get_default_author_id(), $page['id'], $existing, $this->database_id );
		if ( is_wp_error( $post_id ) ) {
			throw new \RuntimeException( esc_html( $post_id->get_error_message() ) );
		}
		Integrator::apply_taxonomies( $post_id, $metadata );
		Integrator::apply_featured_image( $post_id, $metadata );
		Integrator::apply_custom_fields( $post_id, $metadata['custom_fields'] ?? array() );
		if ( $parent > 0 ) {
			update_post_meta( $post_id, '_notion_parent_post_id', $parent );
		} else {
			delete_post_meta( $post_id, '_notion_parent_post_id' );
		}

		$this->remember_import( $id, $page, $parent, $metadata, $blocks, $post_id );
		foreach ( self::child_page_ids( $blocks ) as $child_id ) {
			$run['queue'][ $child_id ] = $post_id;
		}
		++$run['stats']['total'];
		return 0 === $existing ? 'imported' : 'updated';
	}

	/** @param array<int, array<string, mixed>> $blocks */
	private function render( string $page_id, array $blocks ): string {
		$options     = get_option( 'notion_to_wordpress_options', array() );
		$concurrency = (int) ( $options['concurrent_requests'] ?? 5 );
		$resources   = Content_Converter::collect_resources( $blocks );
		Attachment_Processor::reset();
		Attachment_Processor::prefetch( $resources['files'], $concurrency );
		Link_Preview::prefetch( $resources['links'], $concurrency );
		Text_Processor::set_current_page( $page_id );
		try {
			return Security::custom_kses( Content_Converter::convert_blocks_to_html( $blocks, $this->notion_api ) );
		} finally {
			Text_Processor::set_current_page( '' );
		}
	}

	/**
	 * Record what this import was based on. Written last: an interrupted import is repeated.
	 *
	 * @param array<string, mixed>             $page
	 * @param array<string, mixed>             $metadata
	 * @param array<int, array<string, mixed>> $blocks
	 */
	private function remember_import( string $id, array $page, int $parent, array $metadata, array $blocks, int $post_id ): void {
		$has_database = self::contains( $blocks, static fn( array $block ): bool => 'child_database' === $block['type'] );
		$volatile     = $has_database || self::contains( $blocks, static fn( array $block ): bool => ! empty( $block['synced_block']['synced_from'] ) );
		foreach ( array( '_notion_has_database' => $has_database, '_notion_volatile' => $volatile ) as $key => $value ) {
			$value ? update_post_meta( $post_id, $key, 1 ) : delete_post_meta( $post_id, $key );
		}

		$edited   = (string) ( $page['last_edited_time'] ?? '' );
		$record   = array(
			'id'       => $post_id,
			'status'   => (string) get_post_status( $post_id ),
			'parent'   => $parent,
			'edited'   => $edited,
			'volatile' => $volatile,
			'trashed'  => false,
		);
		$complete = Incremental_Detector::is_settled( $edited, $this->pages[ $id ]['read_at'] );
		if ( Attachment_Processor::failure_count() > 0 ) {
			// Links to files hosted by Notion expire, so try again, but not forever.
			$attempts = (int) get_post_meta( $post_id, '_notion_media_attempts', true ) + 1;
			update_post_meta( $post_id, '_notion_media_attempts', $attempts );
			$complete = $complete && $attempts >= self::MAX_MEDIA_ATTEMPTS;
			Logger::warning_log( sprintf( '页面 %s 有 %d 个文件未能保存到媒体库（第 %d 次）', $id, Attachment_Processor::failure_count(), $attempts ), 'Media' );
		} else {
			delete_post_meta( $post_id, '_notion_media_attempts' );
		}
		$record['fingerprint'] = $complete ? $this->fingerprint( $page, $metadata, $parent, $volatile ) : '';
		update_post_meta( $post_id, '_notion_last_edited_time', $edited );
		update_post_meta( $post_id, Incremental_Detector::META_FINGERPRINT, $record['fingerprint'] );
		$this->posts[ $id ] = $record;
	}

	/**
	 * @param array<string, mixed> $page
	 * @return array<string, mixed>
	 */
	private function metadata( array $page, int $parent ): array {
		if ( null === $this->custom_field_mappings ) {
			$options                     = get_option( 'notion_to_wordpress_options', array() );
			$this->custom_field_mappings = (array) ( $options['custom_field_mappings'] ?? array() );
		}
		$metadata    = Metadata_Extractor::extract_page_metadata( $page, $this->field_mapping, $this->custom_field_mappings );
		$parent_post = $parent > 0 ? get_post( $parent ) : null;
		if ( $parent > 0 ) {
			// Child pages have no properties of their own: they are as visible as their parent.
			$metadata['post_type']   = 'page';
			$metadata['post_parent'] = $parent_post && 'page' === $parent_post->post_type ? $parent : 0;
			$metadata['status']      = $parent_post && in_array( $parent_post->post_status, array( 'publish', 'private' ), true ) ? $parent_post->post_status : 'draft';
			$metadata['password']    = $parent_post ? $parent_post->post_password : '';
			$metadata['managed']     = array_merge( $metadata['managed'], array( 'status', 'password' ) );
		}
		return $metadata;
	}

	/**
	 * @param array<string, mixed> $page
	 * @param array<string, mixed> $metadata
	 */
	private function fingerprint( array $page, array $metadata, int $parent, bool $volatile ): string {
		$context = array( $this->settings_hash() );
		if ( $parent > 0 ) {
			$context[] = get_permalink( $parent );
			$context[] = get_the_title( $parent );
		}
		if ( $volatile ) {
			// Notion does not report changes in embedded databases and synced blocks on the page itself.
			$context[] = intdiv( time(), HOUR_IN_SECONDS );
		}
		return Incremental_Detector::fingerprint( $page, $metadata, $context );
	}

	/** Settings that change the result of an import even when Notion has not changed. */
	private function settings_hash(): string {
		$options = get_option( 'notion_to_wordpress_options', array() );
		$used    = array( 'field_mapping', 'custom_field_mappings', 'output_format', 'embedded_database_view', 'embedded_database_views', 'embedded_database_view_ids', 'iframe_whitelist' );
		return md5( (string) wp_json_encode( array( $this->field_mapping, array_intersect_key( $options, array_flip( $used ) ) ) ) );
	}

	/**
	 * Parent post of a page, 0 for database rows.
	 *
	 * @param array<string, mixed> $page
	 */
	private function resolve_parent( array $page, int $known ): int {
		$type = $page['parent']['type'] ?? '';
		if ( 'database_id' === $type || 'data_source_id' === $type ) {
			return 0;
		}
		$parent = $this->posts()[ Database_Config::normalize_hex_id( (string) ( $page['parent']['page_id'] ?? '' ) ) ] ?? null;
		return null !== $parent ? $parent['id'] : $known;
	}

	/** @return array<string, string> */
	private function skipped_pages(): array {
		$this->skipped ??= Database_Config::get_sync_state( $this->database_id )['skip'];
		return $this->skipped;
	}

	private function skip_page( string $id ): void {
		$page = $this->pages[ $id ]['page'] ?? null;
		if ( is_array( $page ) ) {
			$this->skipped = array_merge( $this->skipped_pages(), array( $id => (string) ( $page['last_edited_time'] ?? '' ) ) );
			Database_Config::update_sync_state( $this->database_id, array( 'skip' => $this->skipped ) );
		}
	}

	// ==================== Deletions ====================

	/** @param array<string, mixed> $page */
	private static function is_trashed( array $page ): bool {
		return ! empty( $page['in_trash'] ) || ! empty( $page['archived'] );
	}

	private function trash_post( string $id, int $post_id ): bool {
		if ( 'yes' === get_post_meta( $post_id, '_notion_protect_from_deletion', true ) ) {
			return false;
		}
		$options = get_option( 'notion_to_wordpress_options', array() );
		$status  = (string) get_post_status( $post_id );
		if ( ! empty( $this->posts()[ $id ]['trashed'] ) ) {
			return false;
		}
		if ( 'draft' === ( $options['deletion_action'] ?? 'trash' ) ) {
			wp_update_post( array( 'ID' => $post_id, 'post_status' => 'draft' ) );
		} elseif ( ! wp_trash_post( $post_id ) ) {
			return false;
		}
		// Lets the post return when the page is restored in Notion, unlike posts trashed by hand.
		update_post_meta( $post_id, '_notion_trashed', $status );
		update_post_meta( $post_id, Incremental_Detector::META_FINGERPRINT, '' );
		$this->posts[ $id ]['status']      = (string) get_post_status( $post_id );
		$this->posts[ $id ]['trashed']     = true;
		$this->posts[ $id ]['fingerprint'] = '';
		return true;
	}

	// ==================== Helpers ====================

	/**
	 * Posts imported from this database.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function posts(): array {
		if ( null !== $this->posts ) {
			return $this->posts;
		}
		global $wpdb;
		$this->posts = array();
		$sources     = Database_Config::id_variants( $this->database_id );
		if ( ! $sources ) {
			return $this->posts;
		}
		$keys    = array( '_notion_page_id', '_notion_parent_post_id', '_notion_last_edited_time', '_notion_volatile', '_notion_trashed', Incremental_Detector::META_FINGERPRINT );
		$rows    = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT p.ID, p.post_status, m.meta_key, m.meta_value
				FROM {$wpdb->postmeta} source
				INNER JOIN {$wpdb->posts} p ON p.ID = source.post_id AND p.post_type NOT IN ('attachment', 'revision', 'nav_menu_item')
				INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key IN (" . implode( ',', array_fill( 0, count( $keys ), '%s' ) ) . ')
				WHERE source.meta_key = %s AND source.meta_value IN (' . implode( ',', array_fill( 0, count( $sources ), '%s' ) ) . ")
				ORDER BY (p.post_status = 'trash'), p.ID",
				...array_merge( $keys, array( Database_Config::META_DATABASE_ID ), $sources )
			)
		);
		$by_post = array();
		foreach ( $rows as $row ) {
			$by_post[ $row->ID ]['status']         = $row->post_status;
			$by_post[ $row->ID ][ $row->meta_key ] = $row->meta_value;
		}
		foreach ( $by_post as $post_id => $meta ) {
			$id = Database_Config::normalize_hex_id( $meta['_notion_page_id'] ?? '' );
			if ( '' !== $id && isset( $this->posts[ $id ] ) && 'trash' !== $meta['status'] ) {
				Logger::warning_log( sprintf( '同一个 Notion 页面有多篇文章：#%d 会继续同步，#%d 不再更新，可手动删除', $this->posts[ $id ]['id'], $post_id ), 'Page Import' );
			}
			if ( '' !== $id && ! isset( $this->posts[ $id ] ) ) {
				$this->posts[ $id ] = array(
					'id'          => (int) $post_id,
					'status'      => $meta['status'],
					'parent'      => (int) ( $meta['_notion_parent_post_id'] ?? 0 ),
					'edited'      => $meta['_notion_last_edited_time'] ?? '',
					'volatile'    => ! empty( $meta['_notion_volatile'] ),
					'trashed'     => ! empty( $meta['_notion_trashed'] ),
					'fingerprint' => $meta[ Incremental_Detector::META_FINGERPRINT ] ?? '',
				);
			}
		}
		return $this->posts;
	}

	/**
	 * @param array<int, array<string, mixed>> $blocks
	 * @return array<int, string>
	 */
	private static function child_page_ids( array $blocks ): array {
		$ids = array();
		foreach ( $blocks as $block ) {
			if ( 'child_page' === $block['type'] ) {
				$ids[] = Database_Config::normalize_hex_id( $block['id'] );
			} elseif ( ! empty( $block['children'] ) ) {
				$ids = array_merge( $ids, self::child_page_ids( $block['children'] ) );
			}
		}
		return $ids;
	}

	/** @param array<int, array<string, mixed>> $blocks */
	private static function contains( array $blocks, callable $test ): bool {
		foreach ( $blocks as $block ) {
			if ( $test( $block ) || self::contains( $block['children'] ?? array(), $test ) ) {
				return true;
			}
		}
		return false;
	}

	private function page_label( string $id ): string {
		$page = $this->pages[ $id ]['page'] ?? null;
		if ( is_array( $page ) ) {
			return $this->metadata( $page, 0 )['title'];
		}
		$post = $this->posts()[ $id ] ?? null;
		return null !== $post ? get_the_title( $post['id'] ) : $id;
	}

	/** @param array<string, mixed> $run */
	private static function add_error( array &$run, string $label, string $message ): void {
		if ( count( $run['stats']['errors'] ) < self::MAX_LISTED_ERRORS ) {
			$run['stats']['errors'][] = array( 'page' => $label, 'message' => $message );
		}
	}

	/** @param array<string, mixed> $run */
	private function finish( array &$run ): void {
		if ( $run['stats']['imported'] + $run['stats']['updated'] > 0 ) {
			Integrator::process_delayed_link_conversion();
		}
		if ( empty( $run['pages_only'] ) && 0 === $run['stats']['failed'] ) {
			Database_Config::update_sync_state(
				$this->database_id,
				array(
					'cursor'   => gmdate( 'Y-m-d\TH:i:s\Z', $run['started'] ),
					'settings' => $this->settings_hash(),
					'round'    => Database_Config::get_sync_state( $this->database_id )['round'] + 1,
				)
			);
		}
	}
}
