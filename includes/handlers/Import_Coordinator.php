<?php
declare(strict_types=1);

namespace Foldship\Handlers;

use Foldship\Core\Logger;
use Foldship\Core\Security;
use Foldship\Core\Settings;
use Foldship\Core\Text_Processor;
use Foldship\Services\API;
use Foldship\Services\API_Exception;
use Foldship\Services\Attachment_Processor;
use Foldship\Services\Content_Converter;
use Foldship\Services\Database_Config;
use Foldship\Services\Incremental_Detector;
use Foldship\Services\Link_Preview;
use Foldship\Services\Metadata_Extractor;
use Foldship\Services\Property_Formatter;
use Throwable;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Imports the pages of one Notion database, including their child pages. Instead of
 * a database, the source can be a single page with its child pages.
 *
 * A run is a plain array that moves through two phases: "list" compares the
 * database with the site and fills a queue, "import" works through that queue.
 * It can be stored after every step and continued by another request.
 */
class Import_Coordinator {

	/** Queue value of a page that disappeared from the listing and must be checked. */
	private const VERIFY = -1;

	private const PREFETCH = 25;
	/** Pages whose content is read together. Few, because all of it is kept in memory. */
	private const PREFETCH_CONTENT = 10;
	private const MAX_CACHED_PAGES = 300;
	/** Pages without a sign of change that one scheduled sync looks at; the next one continues with others. */
	private const MAX_ROUTINE_CHECKS  = 100;
	private const MAX_MEDIA_ATTEMPTS  = 3;
	private const MAX_PAGE_CRASHES    = 2;
	private const MAX_FAILURES_IN_ROW = 3;
	private const MAX_LISTED_ERRORS   = 20;
	/** Fields that few databases have. They only matter for pages whose metadata contains them. */
	private const OPTIONAL_FIELDS = array(
		'sticky'       => true,
		'comments'     => true,
		'language'     => true,
		'translations' => true,
		'price'        => true,
		'sale_price'   => true,
		'sku'          => true,
		'stock'        => true,
		'gallery'      => true,
	);

	private API $notion_api;
	private string $database_id;
	/** @var array<string, mixed> Settings of the database, see Database_Config::all(). */
	private array $database;

	/** @var array<int|string, array{page: array<string, mixed>|Throwable, read_at: int, is_partial?: bool}> Pages read in this request. A partial one only has the properties that the settings name. */
	private array $pages = array();
	/** @var array<string, array<int, array<string, mixed>>|Throwable> Blocks of the next pages of the queue. */
	private array $contents = array();
	/** @var array<string, array<string, mixed>>|null Imported posts by Notion ID. */
	private ?array $posts = null;
	/** @var array<string, string>|null */
	private ?array $skipped = null;

	/** @param array<string, mixed> $database One entry of Database_Config::all(). */
	public function __construct( API $notion_api, array $database ) {
		$this->notion_api  = $notion_api;
		$this->database_id = $database['id'];
		$this->database    = $database;
	}

	/**
	 * What a sync would do now, without changing anything.
	 *
	 * @param bool          $fresh Whether someone asks for the sync, see new_run().
	 * @param callable|null $go_on Returns false to stop reading the database.
	 * @return array{complete: bool, pages: array<int, array{id: string, title: string, action: string, status: string}>} Actions are "create", "update" and "check".
	 * @throws API_Exception When Notion cannot be read.
	 */
	public function preview( bool $incremental, bool $fresh = false, ?callable $go_on = null ): array {
		$run          = self::new_run( true, $incremental );
		$run['fresh'] = $fresh;
		$complete     = $this->list_pages( $run, $go_on ?? static fn(): bool => true );
		$pages        = array();
		foreach ( $run['queue'] as $id => $parent_id ) {
			$id       = (string) $id;
			$page     = $this->pages[ $id ]['page'] ?? null;
			$metadata = is_array( $page ) ? $this->metadata( $page, 0 ) : array();
			$action   = isset( $this->posts()[ $id ] ) || ( $metadata && Settings::get( 'adopt_posts' ) && Integrator::find_post_to_adopt( $metadata ) > 0 ) ? 'update' : 'create';
			$pages[]  = array(
				'id'     => $id,
				'title'  => $this->page_label( $id ),
				'action' => 0 !== $parent_id ? 'check' : $action,
				'status' => 0 !== $parent_id ? '' : (string) ( $metadata['status'] ?? '' ),
			);
		}
		return array(
			'complete' => $complete,
			'pages'    => $pages,
		);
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
	 * @param bool               $force Import them even if they have not changed.
	 * @return array<string, mixed>
	 */
	public static function new_page_run( array $pages, bool $force = false ): array {
		return array_merge(
			self::new_run( false, ! $force ),
			array(
				'phase'      => 'import',
				'pages_only' => true,
				'queue'      => $pages,
			)
		);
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

			$parent_id = (int) $run['queue'][ $id ];
			try {
				$this->prefetch( $run['queue'], $id );
				if ( $run['crashes'] > self::MAX_PAGE_CRASHES ) {
					$this->skip_page( $id );
					throw new \RuntimeException( __( 'The process stopped several times while handling this page (out of memory or time), so the page was skipped. It is tried again when you edit it or run a full sync.', 'foldship' ) );
				}
				$result         = $this->process_page( $id, $parent_id, $run );
				$run['failing'] = 0;
				if ( isset( $run['stats'][ $result ] ) ) {
					++$run['stats'][ $result ];
				}
			} catch ( Throwable $error ) {
				++$run['stats']['failed'];
				self::add_error( $run, $this->page_label( $id ), $error->getMessage() );
				Logger::error_log( sprintf( 'Page %s could not be imported: %s', $id, $error->getMessage() ), 'Page Import' );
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

		if ( ! $this->write_addresses( $run, $checkpoint ) ) {
			return false;
		}
		$this->finish( $run );
		return true;
	}

	// ==================== Listing ====================

	/** @param array<string, mixed> $run */
	private function list_pages( array &$run, callable $checkpoint ): bool {
		if ( null === $run['position'] && ! $run['full'] ) {
			$state = Database_Config::get_sync_state( $this->database_id );
			if ( '' !== $state['cursor'] && $state['settings'] === $this->listing_hash() ) {
				$run['since'] = gmdate( 'Y-m-d\TH:i:s\Z', (int) strtotime( $state['cursor'] ) - 2 * MINUTE_IN_SECONDS );
			}
		}

		$resumed = null !== $run['position'];
		while ( true ) {
			try {
				$names = $this->needed_properties( $run );
				$batch = $this->read_batch( $run, $names );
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
			$read_at    = time();
			$is_partial = $names && ! empty( $run['position']['properties'] );
			foreach ( $batch['results'] as $page ) {
				$id = Database_Config::normalize_hex_id( (string) ( $page['id'] ?? '' ) );
				if ( '' === $id || self::is_trashed( $page ) ) {
					continue;
				}
				if ( $run['full'] ) {
					$run['seen'][ $id ] = 1;
				}
				// Stops the sync if the property is gone, which says nothing about the pages.
				$this->is_wanted( $page );
				try {
					$needed = $this->needs_import( $id, $page, 0, $run );
				} catch ( Throwable $error ) {
					// One unreadable page must not stop the others; importing it reports the reason.
					$needed = true;
				}
				if ( $needed && ! isset( $run['queue'][ $id ] ) ) {
					$run['queue'][ $id ] = 0;
					if ( count( $this->pages ) < self::MAX_CACHED_PAGES ) {
						$this->pages[ $id ] = array(
							'page'       => $page,
							'read_at'    => $read_at,
							'is_partial' => $is_partial,
						);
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
	 * The next pages of the source.
	 *
	 * @param array<string, mixed> $run
	 * @param array<int, string>   $names See needed_properties().
	 * @return array{results: array<int, array<string, mixed>>, next: array<string, mixed>|null}
	 */
	private function read_batch( array $run, array $names ): array {
		if ( ! Database_Config::get_sync_state( $this->database_id )['is_page'] ) {
			try {
				return $this->notion_api->query_database( $this->database_id, $run['position'], $run['since'], $names );
			} catch ( API_Exception $error ) {
				if ( ! $error->is_page() ) {
					throw $error;
				}
				Database_Config::update_sync_state( $this->database_id, array( 'is_page' => true ) );
			}
		}
		return array(
			'results' => array( $this->notion_api->get_page( $this->database_id ) ),
			'next'    => null,
		);
	}

	/**
	 * Names of the properties that tell whether a page has changed. Nothing, for all of them, if most pages
	 * have to be imported anyway, or if other code looks at them.
	 *
	 * @param array<string, mixed> $run
	 * @return array<int, string>
	 */
	private function needed_properties( array $run ): array {
		if ( 2 * count( $run['queue'] ) > count( $run['seen'] ) || has_filter( 'foldship_metadata' ) ) {
			return array();
		}
		$settings = Settings::all();
		$mapping  = ( $this->database['field_mapping'] ?? array() ) + (array) $settings['field_mapping'];
		return array_merge(
			Metadata_Extractor::property_names( $mapping, (array) $settings['custom_field_mappings'] ),
			array_column( $this->database['filters'] ?? array(), 'property' )
		);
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
	private function needs_import( string $id, array $page, int $parent_id, array $run ): bool {
		if ( ! $run['force'] && ( $this->skipped_pages()[ $id ] ?? '' ) === ( $page['last_edited_time'] ?? null ) ) {
			return false;
		}
		$post = $this->posts()[ $id ] ?? null;
		if ( null === $post ) {
			return true === $this->is_wanted( $page ) && ( 'skip' !== Settings::get( 'unpublished_pages' ) || ! self::is_unfinished( $this->metadata( $page, $parent_id ) ) );
		}
		if ( 'trash' === $post['status'] && ! $post['trashed'] ) {
			// Someone trashed it in WordPress: respect that until the page is edited again.
			return '' !== $post['edited'] && ( $page['last_edited_time'] ?? '' ) !== $post['edited'];
		}
		return $run['force'] || $post['trashed'] || ( $run['fresh'] && $post['volatile'] )
			|| $post['fingerprint'] !== $this->fingerprint( $page, $this->metadata( $page, $parent_id ), $parent_id, $post['volatile'] );
	}

	/**
	 * Whether a page is among those that the settings of its database ask for.
	 *
	 * @param array<string, mixed> $page
	 * @return bool|null Null if Notion could not provide the value.
	 * @throws \RuntimeException When the database does not have the property.
	 */
	private function is_wanted( array $page ): ?bool {
		// Subpages follow their parent.
		if ( ! in_array( $page['parent']['type'] ?? '', array( 'database_id', 'data_source_id' ), true ) ) {
			return true;
		}
		$results = array();
		foreach ( $this->database['filters'] ?? array() as $filter ) {
			$property = Property_Formatter::find( $page['properties'] ?? array(), array( $filter['property'] ) );
			if ( null === $property ) {
				/* translators: %s: name of a property in Notion. */
				throw new \RuntimeException( esc_html( sprintf( __( 'The property “%s”, which decides which pages are published, does not exist in the database. Nothing was changed.', 'foldship' ), $filter['property'] ) ) );
			}
			$matches   = Metadata_Extractor::matches( $property, $filter['value'] );
			$results[] = null === $matches ? null : $matches !== $filter['not'];
		}
		if ( in_array( false, $results, true ) ) {
			return false;
		}
		return in_array( null, $results, true ) ? null : true;
	}

	/**
	 * Whether the status of a page, not the default of its database, makes it a draft.
	 *
	 * @param array<string, mixed> $metadata
	 */
	private static function is_unfinished( array $metadata ): bool {
		return 'draft' === $metadata['status'] && in_array( 'status', $metadata['managed'] ?? array(), true );
	}

	// ==================== Single page ====================

	/**
	 * Read the next pages of the queue together.
	 *
	 * @param array<string, int> $queue
	 */
	private function prefetch( array $queue, string $id ): void {
		if ( $this->is_read( $id ) ) {
			return;
		}
		$ids = array();
		foreach ( array_slice( $queue, 0, self::PREFETCH, true ) as $next => $parent_id ) {
			if ( ! $this->is_read( (string) $next ) ) {
				$ids[] = (string) $next;
			}
		}
		foreach ( $this->notion_api->get_pages( $ids ) as $page_id => $page ) {
			$this->pages[ $page_id ] = array(
				'page'    => $page,
				'read_at' => time(),
			);
		}
	}

	private function is_read( string $id ): bool {
		return isset( $this->pages[ $id ] ) && empty( $this->pages[ $id ]['is_partial'] );
	}

	/**
	 * Blocks of a page. Reads those of the next pages in the queue at the same time.
	 *
	 * @param array<string, mixed> $page
	 * @param array<string, mixed> $run
	 * @return array<int, array<string, mixed>>
	 */
	private function content( string $id, array $page, array $run ): array {
		if ( ! isset( $this->contents[ $id ] ) ) {
			$page_ids = array( $id => (string) $page['id'] );
			// After a crash, or when Notion is failing, one page at a time shows which one is the problem.
			$limit = 0 === $run['crashes'] + $run['failing'] ? self::PREFETCH_CONTENT : 1;
			foreach ( $run['queue'] as $next => $parent_id ) {
				if ( count( $page_ids ) >= $limit || ! $this->is_read( (string) $next ) ) {
					break;
				}
				$next_page = $this->pages[ $next ]['page'];
				if ( self::VERIFY !== $parent_id && is_array( $next_page ) && ! self::is_trashed( $next_page ) && $this->needs_import( (string) $next, $next_page, $this->resolve_parent( $next_page, $parent_id ), $run ) ) {
					$page_ids[ $next ] = $next_page['id'];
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
	private function process_page( string $id, int $parent_id, array &$run ): string {
		$page = $this->pages[ $id ]['page'];
		$post = $this->posts()[ $id ] ?? null;
		if ( $page instanceof API_Exception && $page->is_inaccessible() ) {
			// Deleted and "no longer shared" look the same from here, so nothing is removed.
			Logger::warning_log( 'The page cannot be read, so its post stays as it is: ' . $id, 'Page Import' );
			return 'unchanged';
		}
		if ( $page instanceof Throwable ) {
			throw $page;
		}
		if ( self::is_trashed( $page ) ) {
			return null !== $post && 'trash' !== $post['status'] && $this->trash_post( $id, $post['id'] ) ? 'deleted' : 'unchanged';
		}
		if ( self::VERIFY === $parent_id ) {
			return 'unchanged';
		}

		$parent_id = $this->resolve_parent( $page, $parent_id );
		if ( ! $this->needs_import( $id, $page, $parent_id, $run ) ) {
			return 'unchanged';
		}

		$metadata = $this->metadata( $page, $parent_id );
		$blocks   = $this->content( $id, $page, $run );
		/**
		 * The HTML of a page before it is stored. It has already been filtered for safety.
		 *
		 * @param string               $content
		 * @param array<string, mixed> $page    Page as returned by Notion.
		 * @param array<int, mixed>    $blocks  Its blocks, nested under "children".
		 */
		$content = (string) apply_filters( 'foldship_content', $this->render( $page['id'], $blocks ), $page, $blocks );
		if ( false === strpos( $content, 'notion-breadcrumb' ) && $parent_id > 0 && 'publish' === get_post_status( $parent_id ) ) {
			$link    = '<nav class="notion-parent-page"><a href="' . esc_url( (string) get_permalink( $parent_id ) ) . '">' . esc_html( wp_strip_all_tags( get_the_title( $parent_id ) ) ) . '</a></nav>';
			$content = ( 'gutenberg' === Settings::get( 'output_format' ) ? "<!-- wp:html -->\n{$link}\n<!-- /wp:html -->" : $link ) . $content;
		}

		// A page moved here from another database keeps its post.
		$existing = $post['id'] ?? Integrator::get_post_by_notion_id( $id );
		$existing = null === $post && 'trash' === get_post_status( $existing ) ? 0 : $existing;
		if ( 0 === $existing && Settings::get( 'adopt_posts' ) ) {
			$existing = Integrator::find_post_to_adopt( $metadata );
		}
		$post_id = Integrator::create_or_update_post( $metadata, $content, Integrator::get_default_author_id(), $page['id'], $existing, $this->database_id );
		if ( is_wp_error( $post_id ) ) {
			throw new \RuntimeException( esc_html( $post_id->get_error_message() ) );
		}
		Integrator::apply_featured_image( $post_id, $metadata );
		Post_Languages::apply( $post_id, $metadata, $parent_id );
		Field_Writer::write( $post_id, $metadata );
		Field_Writer::write_meta( $post_id, '_notion_parent_post_id', $parent_id > 0 ? $parent_id : '' );

		$this->remember_import( $id, $page, $parent_id, $metadata, $blocks, $post_id );
		foreach ( self::child_page_ids( $blocks ) as $child_id ) {
			// A subpage that is in the settings itself is synced from there.
			if ( null === Database_Config::find( $child_id ) ) {
				$run['queue'][ $child_id ] = $post_id;
			}
		}
		// The edit that wrote the address into the page is no news.
		$is_own_edit = '' !== $metadata['modified'] && get_post_meta( $post_id, Address_Writer::META_EDITED, true ) === $metadata['modified'];
		if ( ! $is_own_edit ) {
			++$run['stats']['total'];
		}

		/**
		 * A page has been stored.
		 *
		 * @param int                  $post_id
		 * @param array<string, mixed> $page     Page as returned by Notion.
		 * @param array<string, mixed> $metadata Values taken from its properties.
		 * @param bool                 $is_new
		 */
		do_action( 'foldship_page_imported', $post_id, $page, $metadata, 0 === $existing );
		if ( $is_own_edit ) {
			return 'unchanged';
		}
		return 0 === $existing ? 'imported' : 'updated';
	}

	/** @param array<int, array<string, mixed>> $blocks */
	private function render( string $page_id, array $blocks ): string {
		$concurrency = (int) Settings::get( 'concurrent_requests' );
		$resources   = Content_Converter::collect_resources( $blocks );
		Attachment_Processor::reset();
		Attachment_Processor::prefetch( $resources['files'], $concurrency );
		Link_Preview::prefetch( $resources['links'], $concurrency );
		Text_Processor::set_current_page( $page_id, Content_Converter::anchors( $blocks ) );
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
	private function remember_import( string $id, array $page, int $parent_id, array $metadata, array $blocks, int $post_id ): void {
		// Notion does not report changes of these with the page.
		$volatile = self::contains( $blocks, static fn( array $block ): bool => 'child_database' === $block['type'] || ! empty( $block['synced_block']['synced_from'] ) );
		Field_Writer::write_meta( $post_id, '_notion_volatile', $volatile ? 1 : '' );

		$edited = (string) ( $page['last_edited_time'] ?? '' );
		$record = array(
			'id'       => $post_id,
			'status'   => (string) get_post_status( $post_id ),
			'parent'   => $parent_id,
			'edited'   => $edited,
			'volatile' => $volatile,
			'trashed'  => false,
			'address'  => (string) get_post_meta( $post_id, Address_Writer::META_ADDRESS, true ),
		);
		if ( '' !== $record['address'] && Address_Writer::is_enabled() && Address_Writer::address( $post_id ) !== $record['address'] && 'publish' === $record['status'] ) {
			// An empty one is written again, see write_addresses().
			Field_Writer::write_meta( $post_id, Address_Writer::META_ADDRESS, '' );
			$record['address'] = '';
		}
		$complete = Incremental_Detector::is_settled( $edited, $this->pages[ $id ]['read_at'] );
		if ( Attachment_Processor::failure_count() > 0 ) {
			// Links to files hosted by Notion expire, so try again, but not forever.
			$attempts = (int) get_post_meta( $post_id, '_notion_media_attempts', true ) + 1;
			update_post_meta( $post_id, '_notion_media_attempts', $attempts );
			$complete = $complete && $attempts >= self::MAX_MEDIA_ATTEMPTS;
			Logger::warning_log( sprintf( 'Page %s has %d files that could not be stored in the media library (attempt %d)', $id, Attachment_Processor::failure_count(), $attempts ), 'Media' );
		} else {
			Field_Writer::write_meta( $post_id, '_notion_media_attempts', '' );
		}
		$record['fingerprint'] = $complete ? $this->fingerprint( $page, $metadata, $parent_id, $volatile ) : '';
		update_post_meta( $post_id, '_notion_last_edited_time', $edited );
		update_post_meta( $post_id, Incremental_Detector::META_FINGERPRINT, $record['fingerprint'] );
		$this->posts[ $id ] = $record;
	}

	/**
	 * @param array<string, mixed> $page
	 * @return array<string, mixed>
	 */
	private function metadata( array $page, int $parent_id ): array {
		$settings    = Settings::all();
		$mapping     = ( $this->database['field_mapping'] ?? array() ) + (array) $settings['field_mapping'];
		$metadata    = Metadata_Extractor::extract_page_metadata( $page, $mapping, (array) $settings['custom_field_mappings'], $this->database, (array) $settings['status_names'] );
		$parent_post = $parent_id > 0 ? get_post( $parent_id ) : null;
		if ( false === $this->is_wanted( $page ) ) {
			$metadata['status']    = 'draft';
			$metadata['managed'][] = 'status';
		}
		if ( $parent_id > 0 ) {
			// Child pages have no properties of their own: they are as visible as their parent.
			$metadata['post_type']   = 'page';
			$metadata['post_parent'] = $parent_post && 'page' === $parent_post->post_type ? $parent_id : 0;
			$metadata['status']      = $parent_post && in_array( $parent_post->post_status, array( 'publish', 'private' ), true ) ? $parent_post->post_status : 'draft';
			$metadata['password']    = $parent_post ? $parent_post->post_password : '';
			$metadata['managed']     = array_merge( $metadata['managed'], array( 'status', 'password' ) );
		}

		/**
		 * Values taken from the properties of a page, before they are compared and stored.
		 *
		 * @param array<string, mixed> $metadata    See Metadata_Extractor::extract_page_metadata().
		 * @param array<string, mixed> $page        Page as returned by Notion.
		 * @param string               $database_id
		 */
		return (array) apply_filters( 'foldship_metadata', $metadata, $page, $this->database_id );
	}

	/**
	 * @param array<string, mixed> $page
	 * @param array<string, mixed> $metadata
	 */
	private function fingerprint( array $page, array $metadata, int $parent_id, bool $volatile ): string {
		$context = array( $this->settings_hash() );
		if ( $parent_id > 0 ) {
			$context[] = get_permalink( $parent_id );
			$context[] = get_the_title( $parent_id );
		}
		if ( ! empty( $metadata['seo'] ) ) {
			$context[] = Field_Writer::seo_plugin()['name'] ?? '';
		}
		if ( ! empty( $metadata['language'] ) ) {
			$context[] = Post_Languages::plugin() . Post_Languages::find( $metadata['language'] );
		}
		if ( $volatile ) {
			// Notion does not report changes in embedded databases and synced blocks on the page itself.
			$context[] = intdiv( time(), HOUR_IN_SECONDS );
		}
		return Incremental_Detector::fingerprint( $page, $metadata, $context );
	}

	/** Settings that change the result of an import even when Notion has not changed. */
	private function settings_hash(): string {
		$used = array( 'field_mapping', 'custom_field_mappings', 'output_format', 'store_external_images', 'embedded_database_view', 'embedded_database_tabs', 'embedded_database_views', 'embedded_database_view_ids', 'iframe_whitelist' );
		if ( Settings::get( 'cover_images' ) ) {
			$used[] = 'cover_images';
		}
		$settings                  = array_intersect_key( Settings::all(), array_flip( $used ) );
		$database                  = array_diff_key( $this->database, array_flip( array( 'name', 'filters' ) ) );
		$settings['field_mapping'] = array_diff_key( (array) $settings['field_mapping'], self::OPTIONAL_FIELDS );
		return md5( (string) wp_json_encode( array( $database, $settings ) ) );
	}

	/** Settings that decide which pages are imported. After a change, unchanged pages have to be looked at again. */
	private function listing_hash(): string {
		$optional = array_intersect_key( (array) Settings::get( 'field_mapping' ), self::OPTIONAL_FIELDS );
		return md5( $this->settings_hash() . wp_json_encode( array( Settings::get( 'status_names' ), Settings::get( 'unpublished_pages' ), $optional, $this->database['filters'] ?? array() ) ) );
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
		$parent_id = $this->posts()[ Database_Config::normalize_hex_id( (string) ( $page['parent']['page_id'] ?? '' ) ) ] ?? null;
		return null !== $parent_id ? $parent_id['id'] : $known;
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
		$status = (string) get_post_status( $post_id );
		if ( ! empty( $this->posts()[ $id ]['trashed'] ) ) {
			return false;
		}
		if ( 'draft' === Settings::get( 'deletion_action' ) ) {
			wp_update_post(
				array(
					'ID'          => $post_id,
					'post_status' => 'draft',
				)
			);
		} elseif ( ! wp_trash_post( $post_id ) ) {
			return false;
		}
		// Lets the post return when the page is restored in Notion, unlike posts trashed by hand.
		update_post_meta( $post_id, '_notion_trashed', $status );
		update_post_meta( $post_id, Incremental_Detector::META_FINGERPRINT, '' );
		$this->posts[ $id ]['status']      = (string) get_post_status( $post_id );
		$this->posts[ $id ]['trashed']     = true;
		$this->posts[ $id ]['fingerprint'] = '';

		/**
		 * A post has been trashed, or made a draft, because its page was deleted in Notion.
		 *
		 * @param int    $post_id
		 * @param string $page_id
		 */
		do_action( 'foldship_page_removed', $post_id, $id );
		return true;
	}

	// ==================== Addresses ====================

	/**
	 * Tell Notion where its pages are published, if the settings ask for it. A problem with this never fails a sync.
	 *
	 * @param array<string, mixed> $run
	 * @return bool Whether this is done.
	 */
	private function write_addresses( array &$run, callable $checkpoint ): bool {
		if ( ! Address_Writer::is_enabled() || Database_Config::get_sync_state( $this->database_id )['is_page'] ) {
			return true;
		}
		$posts = array();
		foreach ( $this->posts() as $id => $post ) {
			// Subpages have no properties.
			if ( $post['parent'] > 0 || $post['trashed'] ) {
				continue;
			}
			// A full sync compares all of them, for example after the structure of the addresses has changed.
			$is_due = 'publish' === $post['status'] ? '' === $post['address'] || ( $run['force'] && Address_Writer::address( $post['id'] ) !== $post['address'] ) : '' !== $post['address'];
			if ( $is_due ) {
				$posts[ $id ] = $post['id'];
			}
		}
		try {
			return ( new Address_Writer( $this->notion_api, $this->database_id ) )->write( $posts, static fn(): bool => $checkpoint( $run ) );
		} catch ( Throwable $error ) {
			Logger::error_log( 'Addresses could not be written to Notion: ' . $error->getMessage(), 'Address' );
			self::add_error( $run, __( 'Address in Notion', 'foldship' ), $error instanceof API_Exception && 403 === $error->getCode() ? __( 'The integration may not change pages. In its settings in Notion, allow it to update content.', 'foldship' ) : $error->getMessage() );
			return true;
		}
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
		$keys    = array( '_notion_page_id', '_notion_parent_post_id', '_notion_last_edited_time', '_notion_volatile', '_notion_trashed', Address_Writer::META_ADDRESS, Incremental_Detector::META_FINGERPRINT );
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
				Logger::warning_log( sprintf( 'One Notion page has several posts: #%d stays in sync, #%d is no longer updated and can be deleted', $this->posts[ $id ]['id'], $post_id ), 'Page Import' );
			}
			if ( '' !== $id && ! isset( $this->posts[ $id ] ) ) {
				$this->posts[ $id ] = array(
					'id'          => (int) $post_id,
					'status'      => $meta['status'],
					'parent'      => (int) ( $meta['_notion_parent_post_id'] ?? 0 ),
					'edited'      => $meta['_notion_last_edited_time'] ?? '',
					'volatile'    => ! empty( $meta['_notion_volatile'] ),
					'trashed'     => ! empty( $meta['_notion_trashed'] ),
					'address'     => $meta[ Address_Writer::META_ADDRESS ] ?? '',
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
			$run['stats']['errors'][] = array(
				'page'    => $label,
				'message' => $message,
			);
		}
	}

	/** @param array<string, mixed> $run */
	private function finish( array &$run ): void {
		if ( $run['stats']['imported'] + $run['stats']['updated'] > 0 ) {
			Post_Languages::connect_translations();
			Integrator::process_delayed_link_conversion();
		}
		if ( empty( $run['pages_only'] ) && 0 === $run['stats']['failed'] ) {
			Database_Config::update_sync_state(
				$this->database_id,
				array(
					'cursor'   => gmdate( 'Y-m-d\TH:i:s\Z', $run['started'] ),
					'settings' => $this->listing_hash(),
					'round'    => Database_Config::get_sync_state( $this->database_id )['round'] + 1,
				)
			);
		}
	}
}
