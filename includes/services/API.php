<?php
declare(strict_types=1);

namespace Foldship\Services;

use Foldship\Core\Logger;
use Foldship\Core\Settings;
use Foldship\Core\Text_Processor;
use Foldship\Utils\Concurrent_Network_Manager;
use Throwable;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Notion API client.
 *
 * Two guarantees every caller relies on: a request either returns the complete
 * answer or throws, and responses are never cached between runs, so a sync can
 * neither store truncated content nor act on stale content.
 */
class API {

	private const VERSION              = '2022-06-28';
	private const DATA_SOURCES_VERSION = '2026-03-11';
	private const MAX_ATTEMPTS         = 5;
	private const MAX_RETRY_WAIT       = 60.0;

	/** Most views of one embedded database, and most pages whose first picture is looked up. */
	private const MAX_VIEWS    = 20;
	private const MAX_PREVIEWS = 100;
	/** Requests for each list of find_sources(). */
	private const MAX_SEARCHES = 3;

	/** Blocks whose children belong to another page, or cannot be read at all. */
	private const LEAF_TYPES = array( 'child_database', 'child_page', 'link_preview', 'unsupported' );

	/** The answers to a form are not for the readers of a page; the others have no rows of their own. */
	private const VIEWS_WITHOUT_RECORDS = array( 'form', 'custom', 'dashboard' );

	private string $api_key  = '';
	private int $concurrency = 5;
	/** @var array<string, array<string, array<string, mixed>>> Properties by data source, so the widgets of a dashboard share them. */
	private array $source_properties = array();

	public function __construct( string $api_key ) {
		if ( '' !== trim( $api_key ) ) {
			if ( Settings::is_api_key( $api_key ) ) {
				$this->api_key = $api_key;
			} else {
				Logger::warning_log( 'The Notion key is not valid.', 'API Configuration' );
			}
		}
		$this->concurrency = max( 1, min( 10, (int) Settings::get( 'concurrent_requests' ) ) );
	}

	public function is_api_key_set(): bool {
		return '' !== $this->api_key;
	}

	/**
	 * API root. Only wp-config.php can change it: the token is sent to this host,
	 * so it must not be reachable from the database or the settings screen.
	 */
	private static function base_url(): string {
		return defined( 'FOLDSHIP_NOTION_API_BASE' ) ? rtrim( (string) FOLDSHIP_NOTION_API_BASE, '/' ) . '/' : 'https://api.notion.com/v1/';
	}

	/**
	 * @param array<string, mixed> $data
	 * @return array<string, mixed>
	 * @throws API_Exception When Notion does not return a successful answer.
	 */
	public function send_request( string $endpoint, string $method = 'GET', array $data = array() ): array {
		return self::unwrap( $this->request_all( array( array( $endpoint, $method, $data ) ) )[0] );
	}

	/**
	 * Send several GET requests concurrently.
	 *
	 * @param array<int|string, string> $endpoints
	 * @return array<int|string, array<string, mixed>|API_Exception> One entry per endpoint, same keys.
	 */
	public function batch_send_requests( array $endpoints ): array {
		return $this->request_all( array_map( static fn( string $endpoint ): array => array( $endpoint, 'GET', array() ), $endpoints ) );
	}

	/**
	 * Send requests and retry each one that failed for a temporary reason.
	 *
	 * They read something, or set a property to a value, so repeating one is always safe.
	 *
	 * @param array<int|string, array{0: string, 1: string, 2: array<string, mixed>, 3?: string}> $requests
	 * @return array<int|string, array<string, mixed>|API_Exception>
	 */
	private function request_all( array $requests ): array {
		if ( ! $this->is_api_key_set() ) {
			throw new \InvalidArgumentException( esc_html( __( 'There is no valid Notion key yet.', 'foldship' ) ) );
		}

		$results = array();
		for ( $attempt = 1; $requests; ++$attempt ) {
			$wait = 0.0;
			foreach ( $this->transmit( $requests ) as $key => $response ) {
				$result = self::interpret( $response );
				if ( $result instanceof API_Exception && $result->is_retryable() && $attempt < self::MAX_ATTEMPTS ) {
					$backoff = 0.5 * 2 ** ( $attempt - 1 ) * ( 1 + wp_rand( 0, 500 ) / 1000 );
					$wait    = max( $wait, min( self::MAX_RETRY_WAIT, $result->retry_after() ?? $backoff ) );
					if ( 429 === $result->getCode() ) {
						$this->concurrency = max( 1, intdiv( $this->concurrency, 2 ) );
					}
					continue;
				}
				$results[ $key ] = $result;
				unset( $requests[ $key ] );
			}
			if ( $requests ) {
				Logger::debug_log( sprintf( '%d requests to Notion will be repeated in %.1f seconds (attempt %d)', count( $requests ), $wait, $attempt ), 'API Retry' );
				usleep( (int) ( $wait * 1000000 ) );
			}
		}
		return $results;
	}

	/**
	 * @param array<int|string, array{0: string, 1: string, 2: array<string, mixed>, 3?: string}> $requests
	 * @return array<int|string, array<string, mixed>|WP_Error>
	 */
	private function transmit( array $requests ): array {
		$manager = new Concurrent_Network_Manager( $this->concurrency );
		foreach ( $requests as $key => $request ) {
			list( $endpoint, $method, $data ) = $request;
			$default_version                  = preg_match( '#^(views|data_sources)(?:[/?]|$)#', $endpoint ) ? self::DATA_SOURCES_VERSION : self::VERSION;
			// Redirects are not followed, so the token stays with Notion.
			$args = array(
				'method'  => $method,
				'headers' => array(
					'Authorization'  => 'Bearer ' . $this->api_key,
					'Content-Type'   => 'application/json',
					'Notion-Version' => $request[3] ?? $default_version,
				),
				'timeout' => 45,
			);
			if ( 'GET' !== $method ) {
				$args['body'] = (string) wp_json_encode( (object) $data );
			}
			$manager->add_request( $key, self::base_url() . $endpoint, $args );
		}
		return $manager->execute();
	}

	/**
	 * @param array<string, mixed>|WP_Error $response
	 * @return array<string, mixed>|API_Exception
	 */
	private static function interpret( $response ) {
		if ( is_wp_error( $response ) ) {
			return new API_Exception( esc_html__( 'Could not connect to Notion: ', 'foldship' ) . $response->get_error_message() );
		}
		$status = (int) wp_remote_retrieve_response_code( $response );
		$body   = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( $status >= 200 && $status < 300 && is_array( $body ) ) {
			return $body;
		}

		$body        = is_array( $body ) ? $body : array();
		$retry_after = wp_remote_retrieve_header( $response, 'retry-after' );
		$message     = 401 === $status
			? __( 'Notion does not accept this key. It may have expired. Copy it again from your connection in Notion.', 'foldship' )
			/* translators: %1$d: HTTP status code, %2$s: error message returned by Notion. */
			: sprintf( __( 'Notion API error (%1$d): %2$s', 'foldship' ), $status, (string) ( $body['message'] ?? __( 'The response could not be read', 'foldship' ) ) );
		return new API_Exception( $message, $status >= 200 && $status < 300 ? 502 : $status, $body, is_numeric( $retry_after ) ? max( 0.0, (float) $retry_after ) : null );
	}

	/**
	 * @template T of array
	 * @param T|Throwable $result
	 * @return T
	 */
	private static function unwrap( $result ): array {
		if ( $result instanceof Throwable ) {
			throw $result;
		}
		return $result;
	}

	/**
	 * Fetch one batch of a database's pages.
	 *
	 * The returned position is plain data, so a listing can continue in a later
	 * request. Rows are ordered by edit time: a page edited while the listing runs
	 * moves to the end instead of slipping through a page boundary.
	 *
	 * The first batch has every property and tells their IDs. The following ones only
	 * have those in $names, which spares Notion the formulas and rollups nobody asked for.
	 *
	 * @param array<string, mixed>|null $position Position returned by the previous call.
	 * @param string                    $since    Only pages edited at or after this UTC time.
	 * @param array<int, string>        $names    Properties the caller needs from the following batches, and from this one if it is not the first. Without any, all of them.
	 * @return array{results: array<int, array<string, mixed>>, next: array<string, mixed>|null}
	 */
	public function query_database( string $database_id, ?array $position = null, string $since = '', array $names = array() ): array {
		$position = $position ?? array();
		$after    = (string) ( $position['since'] ?? $since );
		$sources  = $position['sources'] ?? array();
		$data     = array(
			'page_size' => 100,
			'sorts'     => array(
				array(
					'timestamp' => 'last_edited_time',
					'direction' => 'ascending',
				),
			),
		);
		if ( '' !== $after ) {
			$data['filter'] = array(
				'timestamp'        => 'last_edited_time',
				'last_edited_time' => array( 'on_or_after' => $after ),
			);
		}
		if ( isset( $position['cursor'] ) ) {
			$data['start_cursor'] = $position['cursor'];
		}

		try {
			$endpoint = ( $sources ? 'data_sources/' . $sources[0] : 'databases/' . $database_id ) . '/query';
			// Notion provides the IDs already encoded.
			$filter   = implode( '&', array_map( static fn( string $id ): string => 'filter_properties=' . $id, $names ? $position['properties'] ?? array() : array() ) );
			$response = $this->send_request( $endpoint . ( '' !== $filter ? '?' . $filter : '' ), 'POST', $data );
		} catch ( API_Exception $error ) {
			if ( $sources || ! $error->is_multiple_data_sources() ) {
				throw $error;
			}
			return $this->query_database( $database_id, array( 'sources' => $this->get_data_source_ids( $database_id ) ), $since, $names );
		}
		if ( ! isset( $response['results'] ) || ! is_array( $response['results'] ) ) {
			throw new API_Exception( esc_html__( 'Notion returned an incomplete list of pages.', 'foldship' ), 502 );
		}

		$rows = $response['results'];
		$last = $rows ? (string) ( end( $rows )['last_edited_time'] ?? '' ) : '';
		$next = null;
		if ( $names && ! isset( $position['properties'] ) && $rows ) {
			$position['properties'] = self::property_ids( $rows[0]['properties'] ?? array(), $names );
		}
		if ( ! empty( $response['has_more'] ) ) {
			$next = array_merge( $position, array( 'cursor' => self::next_cursor( $response, $position['cursor'] ?? null ) ) );
		} elseif ( 'incomplete' === ( $response['request_status']['type'] ?? '' ) ) {
			// Notion caps how many rows one query may walk through: continue with a new query from the last row.
			if ( '' === $last || $last === $after ) {
				throw new API_Exception( esc_html__( 'The Notion database is too large to list all of its pages.', 'foldship' ), 502 );
			}
			$next = array_filter(
				array(
					'sources'    => $sources,
					'since'      => $last,
					'properties' => $position['properties'] ?? array(),
				)
			);
		} elseif ( count( $sources ) > 1 ) {
			$next = array( 'sources' => array_slice( $sources, 1 ) );
		}
		return array(
			'results' => $rows,
			'next'    => $next,
		);
	}

	/**
	 * @param array<string, array<string, mixed>> $properties Properties of a page.
	 * @param array<int, string>                  $names
	 * @return array<int, string> IDs of those with such a name, and of the title.
	 */
	private static function property_ids( array $properties, array $names ): array {
		$names = array_map( 'strtolower', $names );
		$ids   = array();
		foreach ( $properties as $name => $property ) {
			if ( 'title' === ( $property['type'] ?? '' ) || in_array( strtolower( (string) $name ), $names, true ) ) {
				$ids[] = (string) ( $property['id'] ?? '' );
			}
		}
		// Without an ID for each of them, it is safer to read everything.
		return in_array( '', $ids, true ) ? array() : $ids;
	}

	/**
	 * @return array<int, array<string, mixed>> Every page of the database.
	 */
	public function get_database_pages( string $database_id ): array {
		$pages    = array();
		$position = null;
		do {
			$batch    = $this->query_database( $database_id, $position );
			$position = $batch['next'];
			foreach ( $batch['results'] as $page ) {
				$pages[ $page['id'] ?? count( $pages ) ] = $page;
			}
		} while ( null !== $position );
		return array_values( $pages );
	}

	/** @param array<string, mixed> $response */
	private static function next_cursor( array $response, ?string $current ): string {
		$next = (string) ( $response['next_cursor'] ?? '' );
		if ( '' === $next || $next === $current ) {
			throw new API_Exception( esc_html__( 'Notion returned wrong page cursors. Stopped to avoid incomplete content.', 'foldship' ), 502 );
		}
		return $next;
	}

	/** @return array<int, string> */
	private function get_data_source_ids( string $database_id ): array {
		$database = self::unwrap( $this->request_all( array( array( 'databases/' . $database_id, 'GET', array(), self::DATA_SOURCES_VERSION ) ) )[0] );
		$ids      = array_values( array_filter( array_column( $database['data_sources'] ?? array(), 'id' ) ) );
		if ( ! $ids ) {
			throw new API_Exception( esc_html__( 'The data source of this Notion database cannot be accessed.', 'foldship' ), 404 );
		}
		return $ids;
	}

	/**
	 * @return array<string, mixed> Database title and properties.
	 */
	public function get_database( string $database_id ): array {
		try {
			return $this->send_request( 'databases/' . $database_id );
		} catch ( API_Exception $error ) {
			$is_linked = $error->is_linked_database();
			if ( ! $is_linked && ! $error->is_multiple_data_sources() ) {
				throw $error;
			}
		}
		$database               = self::unwrap( $this->request_all( array( array( 'databases/' . $database_id, 'GET', array(), self::DATA_SOURCES_VERSION ) ) )[0] );
		$database['properties'] = array();
		$endpoints              = array();
		foreach ( $database['data_sources'] ?? array() as $source ) {
			if ( ! empty( $source['id'] ) ) {
				$endpoints[ $source['id'] ] = 'data_sources/' . rawurlencode( (string) $source['id'] );
			}
		}
		foreach ( $this->get_all( $endpoints ) as $source ) {
			$database['properties'] += $source['properties'] ?? array();
		}
		if ( $is_linked && ( $database['show_data_source_title'] ?? true ) ) {
			// The name of the original, as in Notion.
			$database['title'] = array( array( 'plain_text' => (string) ( $database['data_sources'][0]['name'] ?? '' ) ) );
		}
		return $database;
	}

	/**
	 * What the key can read: databases, and pages that do not belong to one of the others. Databases inside of a page come last.
	 * Notion adds newly shared ones to its index after a moment.
	 *
	 * @return array<int, array{id: string, type: string, title: string, icon: string}> Latest edit first.
	 */
	public function find_sources(): array {
		$found = array();
		foreach ( array( 'database', 'page' ) as $type ) {
			$data    = array(
				'page_size' => 100,
				'filter'    => array(
					'property' => 'object',
					'value'    => $type,
				),
				'sort'      => array(
					'timestamp' => 'last_edited_time',
					'direction' => 'descending',
				),
			);
			$cursor  = null;
			$request = 0;
			do {
				$response = $this->send_request( 'search', 'POST', $data + array_filter( array( 'start_cursor' => $cursor ) ) );
				foreach ( $response['results'] ?? array() as $entry ) {
					$found[ Database_Config::normalize_hex_id( (string) ( $entry['id'] ?? '' ) ) ] = array( 'type' => $type ) + $entry;
				}
				$cursor = empty( $response['has_more'] ) ? null : self::next_cursor( $response, $cursor );
			} while ( null !== $cursor && ++$request < self::MAX_SEARCHES );
		}

		$sources = array();
		$inline  = array();
		foreach ( $found as $id => $entry ) {
			$parent = $entry['parent'] ?? array();
			$inside = Database_Config::normalize_hex_id( (string) ( $parent['page_id'] ?? '' ) );
			// Rows belong to their database, subpages to their page.
			if ( '' === (string) $id || ! empty( $entry['in_trash'] ) || ! empty( $entry['archived'] )
				|| ( 'page' === $entry['type'] && ( isset( $parent['database_id'] ) || isset( $parent['data_source_id'] ) || isset( $parent['block_id'] ) || isset( $found[ $inside ] ) ) ) ) {
				continue;
			}
			$source = array(
				'id'    => (string) $id,
				'type'  => $entry['type'],
				'title' => 'page' === $entry['type'] ? self::page_title( $entry ) : Text_Processor::get_text_from_rich_text( $entry['title'] ?? array() ),
				'icon'  => (string) ( $entry['icon']['emoji'] ?? '' ),
			);
			if ( empty( $entry['is_inline'] ) ) {
				$sources[] = $source;
			} else {
				$inline[] = $source;
			}
		}
		return array_merge( $sources, $inline );
	}

	/** @param array<string, mixed> $page */
	public static function page_title( array $page ): string {
		foreach ( $page['properties'] ?? array() as $property ) {
			if ( isset( $property['title'] ) ) {
				return Text_Processor::get_text_from_rich_text( $property['title'] );
			}
		}
		return '';
	}

	/** @return array<string, mixed> */
	public function get_page( string $page_id ): array {
		return $this->send_request( 'pages/' . $page_id );
	}

	/**
	 * @param array<int, string> $page_ids
	 * @return array<int|string, array<string, mixed>|API_Exception> Keyed by page ID.
	 */
	public function get_pages( array $page_ids ): array {
		$endpoints = array();
		foreach ( $page_ids as $page_id ) {
			$endpoints[ $page_id ] = 'pages/' . $page_id;
		}
		return $this->batch_send_requests( $endpoints );
	}

	/**
	 * Change properties of pages. Everything else in this class only reads.
	 *
	 * @param array<string, array<string, mixed>> $properties Values by name, by page ID.
	 * @return array<int|string, array<string, mixed>|API_Exception> The changed pages, keyed by page ID.
	 */
	public function update_pages( array $properties ): array {
		$requests = array();
		foreach ( $properties as $page_id => $values ) {
			$requests[ $page_id ] = array( 'pages/' . $page_id, 'PATCH', array( 'properties' => $values ) );
		}
		return $this->request_all( $requests );
	}

	/**
	 * Every block of a page, nested under `children`.
	 *
	 * @return array<int, array<string, mixed>>
	 * @throws API_Exception When any part of the page cannot be read.
	 */
	public function get_page_content( string $page_id ): array {
		return array_values( self::unwrap( $this->get_page_contents( array( $page_id ) )[ $page_id ] ) );
	}

	/**
	 * The blocks of several pages, read level by level for all pages together.
	 *
	 * @param array<int, string> $page_ids
	 * @return array<string, array<int, array<string, mixed>>|API_Exception> Keyed by page ID.
	 */
	public function get_page_contents( array $page_ids ): array {
		$children = array();
		$contents = array();
		// Per page: blocks to read next, each with the block that has the content if this one is a copy.
		$level = array();
		$seen  = array();
		foreach ( $page_ids as $page_id ) {
			$level[ $page_id ] = array( $page_id => $page_id );
			$seen[ $page_id ]  = array( $page_id => true );
		}
		while ( $level ) {
			$answers = $this->fetch_children( array_keys( array_replace( ...array_values( $level ) ) ) );
			foreach ( $level as $page_id => $blocks ) {
				try {
					$level[ $page_id ] = $this->read_level( $page_id, $blocks, $answers, $children, $seen[ $page_id ] );
				} catch ( API_Exception $error ) {
					$contents[ $page_id ] = $error;
					$level[ $page_id ]    = array();
				}
			}
			$level = array_filter( $level );
		}
		foreach ( $page_ids as $page_id ) {
			$contents[ $page_id ] ??= self::nest_blocks( $page_id, $children );
		}
		return $contents;
	}

	/**
	 * Store one level of a page and find the blocks of the next one.
	 *
	 * @param array<string, string>                                         $level
	 * @param array<int|string, array<int, array<string, mixed>>|API_Exception> $answers
	 * @param array<int|string, array<int, array<string, mixed>>>           $children
	 * @param array<int|string, true>                                       $seen
	 * @return array<string, string>
	 * @throws API_Exception When any part of the page cannot be read.
	 */
	private function read_level( string $page_id, array $level, array $answers, array &$children, array &$seen ): array {
		$next = array();
		foreach ( $level as $block_id => $original ) {
			$blocks = $answers[ $block_id ];
			if ( $blocks instanceof API_Exception ) {
				$blocks = $this->skip_missing_block( $block_id, $page_id, $blocks );
			}
			if ( ! $blocks && $original !== $block_id && ! isset( $seen[ $original ] ) ) {
				// Some copies of a synced block only list their content through the original.
				$blocks = $this->fetch_children( array( $original ) )[ $original ];
				$blocks = is_array( $blocks ) ? $blocks : array();
			}
			foreach ( $blocks as $block ) {
				$type = $block['type'] ?? '';
				if ( empty( $block['has_children'] ) && ! empty( $block[ $type ]['children'] ) && in_array( $type, array( 'meeting_notes', 'transcription' ), true ) ) {
					// Meeting notes name their sections instead of listing them as children.
					$sections                 = array_values( array_filter( $block[ $type ]['children'], 'is_string' ) );
					$children[ $block['id'] ] = array_map(
						static fn( string $id ): array => array(
							'id'           => $id,
							'type'         => 'synced_block',
							'synced_block' => array(),
							'has_children' => true,
						),
						$sections
					);
					$next                    += array_diff_key( array_combine( $sections, $sections ), $seen );
					$seen                    += array_fill_keys( $sections, true );
				} elseif ( ! empty( $block['has_children'] ) && ! isset( $seen[ $block['id'] ] ) && ! in_array( $type, self::LEAF_TYPES, true ) ) {
					$seen[ $block['id'] ] = true;
					$next[ $block['id'] ] = $block['synced_block']['synced_from']['block_id'] ?? $block['id'];
				}
			}
			$children[ $block_id ] = $blocks;
		}
		return $next;
	}

	/**
	 * A nested 404 is a block removed meanwhile, or synced from a page that is not shared.
	 * It may be skipped only while the page itself is still readable.
	 *
	 * @return array{}
	 * @throws API_Exception When the page is incomplete without this block.
	 */
	private function skip_missing_block( string $block_id, string $page_id, API_Exception $error ): array {
		if ( $block_id === $page_id || 404 !== $error->getCode() ) {
			throw $error;
		}
		$this->get_page( $page_id );
		Logger::warning_log( 'Skipped nested content that cannot be read: ' . $block_id, 'Page Content' );
		return array();
	}

	/**
	 * @param array<int|string, array<int, array<string, mixed>>> $children
	 * @return array<int, array<string, mixed>>
	 */
	private static function nest_blocks( string $parent_id, array $children ): array {
		$blocks = $children[ $parent_id ] ?? array();
		foreach ( $blocks as $index => $block ) {
			if ( isset( $children[ $block['id'] ] ) ) {
				$blocks[ $index ]['children'] = self::nest_blocks( $block['id'], $children );
			}
		}
		return $blocks;
	}

	/**
	 * Direct children of several blocks, following pagination to the end.
	 *
	 * @param array<int, string> $block_ids
	 * @return array<int|string, array<int, array<string, mixed>>|API_Exception> Keyed by block ID.
	 */
	private function fetch_children( array $block_ids ): array {
		$blocks  = array_fill_keys( $block_ids, array() );
		$errors  = array();
		$cursors = array_fill_keys( $block_ids, null );
		while ( $cursors ) {
			$endpoints = array();
			foreach ( $cursors as $block_id => $cursor ) {
				$endpoints[ $block_id ] = 'blocks/' . $block_id . '/children?page_size=100' . ( null === $cursor ? '' : '&start_cursor=' . rawurlencode( $cursor ) );
			}
			foreach ( $this->batch_send_requests( $endpoints ) as $block_id => $response ) {
				try {
					$response = self::unwrap( $response );
					if ( ! isset( $response['results'] ) || ! is_array( $response['results'] ) ) {
						throw new API_Exception( esc_html__( 'Notion returned an incomplete list of blocks.', 'foldship' ), 502 );
					}
					$next                = empty( $response['has_more'] ) ? null : self::next_cursor( $response, $cursors[ $block_id ] );
					$blocks[ $block_id ] = array_merge( $blocks[ $block_id ], $response['results'] );
				} catch ( API_Exception $error ) {
					$next                = null;
					$errors[ $block_id ] = $error;
				}
				if ( null === $next ) {
					unset( $cursors[ $block_id ] );
				} else {
					$cursors[ $block_id ] = $next;
				}
			}
		}
		return array_replace( $blocks, $errors );
	}

	/**
	 * The first picture on each of these pages, for galleries that show it on their cards.
	 *
	 * @param array<int, string> $page_ids
	 * @return array<int|string, string> Addresses by page ID.
	 */
	public function get_first_images( array $page_ids ): array {
		$endpoints = array();
		foreach ( array_slice( $page_ids, 0, self::MAX_PREVIEWS ) as $page_id ) {
			$endpoints[ $page_id ] = 'blocks/' . $page_id . '/children?page_size=50';
		}
		$images = array();
		foreach ( $this->batch_send_requests( $endpoints ) as $page_id => $response ) {
			foreach ( is_array( $response ) ? ( $response['results'] ?? array() ) : array() as $block ) {
				if ( 'image' === ( $block['type'] ?? '' ) ) {
					$images[ $page_id ] = (string) ( $block['image'][ $block['image']['type'] ]['url'] ?? '' );
					break;
				}
			}
		}
		return array_filter( $images );
	}

	/**
	 * Fetch GET endpoints, using concurrent requests when there are several.
	 *
	 * @param array<int|string, string> $endpoints
	 * @return array<int|string, array<string, mixed>>
	 * @throws API_Exception When any request fails.
	 */
	private function get_all( array $endpoints ): array {
		if ( ! $endpoints ) {
			return array();
		}
		if ( 1 === count( $endpoints ) ) {
			$key = array_key_first( $endpoints );
			return array( $key => $this->send_request( $endpoints[ $key ] ) );
		}
		$responses = $this->batch_send_requests( $endpoints );
		$results   = array();
		foreach ( array_keys( $endpoints ) as $key ) {
			$results[ $key ] = self::unwrap( $responses[ $key ] );
		}
		return $results;
	}

	/**
	 * An embedded database exactly as its views show it.
	 *
	 * @param bool   $all_views Whether to read every view instead of the first one. A view chosen in the settings is always the only one.
	 * @param string $view_id   Read this view, whatever the settings say.
	 * @return array<int, array{view: array<string, mixed>, records: array<int, array<string, mixed>>, widgets: array<string, array<string, mixed>>}>
	 */
	public function get_database_view_snapshots( string $database_id, bool $all_views = false, string $view_id = '' ): array {
		$key      = Database_Config::normalize_hex_id( $database_id );
		$view_ids = array_filter( array( '' !== $view_id ? $view_id : ( Settings::get( 'embedded_database_view_ids' )[ $key ] ?? '' ) ) );
		$chosen   = (bool) $view_ids;
		if ( ! $chosen ) {
			$views    = $this->send_request( 'views?database_id=' . rawurlencode( $database_id ) );
			$view_ids = array_slice( array_column( $views['results'] ?? array(), 'id' ), 0, self::MAX_VIEWS );
		}
		$snapshots = array();
		// If only one view is wanted, the next is read when Notion cannot provide the first.
		foreach ( array_chunk( $view_ids, $all_views ? self::MAX_VIEWS : 1 ) as $ids ) {
			foreach ( $this->get_views( $ids, $chosen ) as $view ) {
				if ( Database_Config::normalize_hex_id( (string) ( $view['parent']['database_id'] ?? '' ) ) !== $key ) {
					throw new \RuntimeException( esc_html__( 'The chosen view does not belong to this inline database.', 'foldship' ) );
				}
				if ( empty( $view['data_source_id'] ) && ! in_array( $view['type'] ?? '', self::VIEWS_WITHOUT_RECORDS, true ) ) {
					continue;
				}
				try {
					$snapshots[] = $this->get_view_snapshot( $view );
				} catch ( API_Exception $error ) {
					self::skip_view( $error, $chosen );
				}
			}
			if ( $snapshots && ! $all_views ) {
				break;
			}
		}
		return $snapshots;
	}

	/**
	 * Views by ID, without those that Notion does not give out, such as a feed.
	 *
	 * @param array<int, string> $view_ids
	 * @param bool               $required Whether a view that cannot be read is an error, as when somebody chose it.
	 * @return array<string, array<string, mixed>>
	 * @throws API_Exception When a view cannot be read for another reason.
	 */
	private function get_views( array $view_ids, bool $required = false ): array {
		$endpoints = array();
		foreach ( $view_ids as $view_id ) {
			$endpoints[ $view_id ] = 'views/' . rawurlencode( (string) $view_id );
		}
		$results = $this->batch_send_requests( $endpoints );
		$views   = array();
		// Requests finish in any order; the views keep the one of the tabs.
		foreach ( array_keys( $endpoints ) as $view_id ) {
			if ( $results[ $view_id ] instanceof API_Exception ) {
				self::skip_view( $results[ $view_id ], $required );
			} else {
				$views[ (string) $view_id ] = self::unwrap( $results[ $view_id ] );
			}
		}
		return $views;
	}

	/**
	 * A view that Notion rejects, or that shows what is not shared, must not hide the others.
	 *
	 * @throws API_Exception When the view is needed, or the problem is not the view itself.
	 */
	private static function skip_view( API_Exception $error, bool $required ): void {
		if ( $required || ( 400 !== $error->getCode() && ! $error->is_inaccessible() ) ) {
			throw $error;
		}
		Logger::warning_log( 'A view of an inline database cannot be shown: ' . $error->getMessage(), 'Database View' );
	}

	/**
	 * @param array<string, mixed> $view
	 * @return array{view: array<string, mixed>, records: array<int, array<string, mixed>>, widgets: array<string, array<string, mixed>>, properties: array<string, array<string, mixed>>}
	 */
	private function get_view_snapshot( array $view ): array {
		$widgets = array();
		if ( 'dashboard' === ( $view['type'] ?? '' ) && empty( $view['dashboard_view_id'] ) ) {
			$widget_ids = array();
			foreach ( array_column( $view['configuration']['rows'] ?? array(), 'widgets' ) as $row ) {
				$widget_ids = array_merge( $widget_ids, array_filter( array_column( $row, 'view_id' ) ) );
			}
			$fetched_widgets = $this->get_views( $widget_ids );
			$source_ids      = array();
			foreach ( $fetched_widgets as $widget ) {
				$source_id = (string) ( $widget['data_source_id'] ?? '' );
				if ( '' !== $source_id && ! isset( $this->source_properties[ $source_id ] ) ) {
					$source_ids[ $source_id ] = 'data_sources/' . rawurlencode( $source_id );
				}
			}
			foreach ( $this->get_all( $source_ids ) as $source_id => $source ) {
				$this->source_properties[ (string) $source_id ] = $source['properties'] ?? array();
			}
			foreach ( $fetched_widgets as $widget_id => $widget ) {
				// A widget may show another data source than the rest of the database.
				$widgets[ (string) $widget_id ] = $this->get_view_snapshot( $widget );
			}
		}
		$has_records = ! in_array( $view['type'] ?? '', self::VIEWS_WITHOUT_RECORDS, true ) && ! empty( $view['data_source_id'] );
		return array(
			'view'       => $view,
			'records'    => $has_records ? $this->get_view_records( $view ) : array(),
			'widgets'    => $widgets,
			// A view can show another database than the one that it is in, as in a linked view.
			'properties' => $this->get_source_properties( (string) ( $view['data_source_id'] ?? '' ) ),
		);
	}

	/** @return array<string, array<string, mixed>> Empty if the data source cannot be read. */
	private function get_source_properties( string $source_id ): array {
		if ( '' === $source_id ) {
			return array();
		}
		if ( ! isset( $this->source_properties[ $source_id ] ) ) {
			try {
				$this->source_properties[ $source_id ] = $this->send_request( 'data_sources/' . rawurlencode( $source_id ) )['properties'] ?? array();
			} catch ( API_Exception $error ) {
				if ( ! $error->is_inaccessible() ) {
					throw $error;
				}
				$this->source_properties[ $source_id ] = array();
			}
		}
		return $this->source_properties[ $source_id ];
	}

	/**
	 * @param array<string, mixed> $view
	 * @return array<int, array<string, mixed>>
	 */
	private function get_view_records( array $view ): array {
		$data   = array( 'page_size' => 100 );
		$filter = self::view_filter( $view );
		if ( $filter ) {
			$data['filter'] = $filter;
		}
		if ( ! empty( $view['sorts'] ) ) {
			$data['sorts'] = $view['sorts'];
		}

		$records = array();
		do {
			$page    = $this->send_request( 'data_sources/' . rawurlencode( $view['data_source_id'] ) . '/query', 'POST', $data );
			$records = array_merge( $records, $page['results'] ?? array() );
			$cursor  = empty( $page['has_more'] ) ? null : self::next_cursor( $page, $data['start_cursor'] ?? null );
			if ( null !== $cursor ) {
				$data['start_cursor'] = $cursor;
			}
		} while ( null !== $cursor );
		if ( 'incomplete' === ( $page['request_status']['type'] ?? '' ) ) {
			Logger::warning_log( sprintf( 'The view “%s” has too many rows. Notion only provides the first %d.', $view['name'] ?? '', count( $records ) ), 'Database View' );
		}
		return $records;
	}

	/**
	 * The filter of a view together with its quick filters. Notion accepts "and" and "or" only two levels deep.
	 *
	 * @param array<string, mixed> $view
	 * @return array<string, mixed>
	 */
	private static function view_filter( array $view ): array {
		$filter = $view['filter'] ?? array();
		$quick  = array();
		foreach ( $view['quick_filters'] ?? array() as $property => $condition ) {
			if ( ! empty( $condition ) ) {
				$quick[] = array_merge( array( 'property' => $property ), $condition );
			}
		}
		if ( $quick && isset( $filter['or'] ) ) {
			$choices = array();
			foreach ( $filter['or'] as $choice ) {
				$choices[] = array( 'and' => array_merge( $choice['and'] ?? array( $choice ), $quick ) );
			}
			return array( 'or' => $choices );
		}
		$all = array_merge( $filter['and'] ?? ( $filter ? array( $filter ) : array() ), $quick );
		return count( $all ) > 1 ? array( 'and' => $all ) : ( $all[0] ?? array() );
	}

	/** @return true|WP_Error */
	public function test_connection( string $database_id = '' ) {
		try {
			$this->send_request( 'users/me' );
			if ( '' !== $database_id ) {
				$this->get_database( $database_id );
			}
			return true;
		} catch ( \Exception $error ) {
			return new WP_Error( 'connection_failed', $error->getMessage() );
		}
	}
}
