<?php
declare(strict_types=1);

namespace Foldship\Framework;

use Foldship\Core\Settings;
use Foldship\Handlers\Integrator;
use Foldship\Services\Database_Config;
use Foldship\Services\Page_Check;
use Foldship\Services\Sync_Manager;
use WP_Error;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Lets AI assistants and other programs publish, through the Abilities API of WordPress 6.9 and later.
 *
 * WordPress offers them under /wp-json/wp-abilities/v1, and the plugin MCP Adapter to assistants.
 * The descriptions are written for these, so they stay in English.
 */
final class Abilities {

	private const CATEGORY = 'foldship';

	public static function register(): void {
		if ( ! function_exists( 'wp_register_ability_category' ) || ! function_exists( 'wp_register_ability' ) ) {
			return; // WordPress before 6.9.
		}
		add_action( 'wp_abilities_api_categories_init', array( self::class, 'add_category' ) );
		add_action( 'wp_abilities_api_init', array( self::class, 'add_abilities' ) );
	}

	public static function add_category(): void {
		wp_register_ability_category(
			self::CATEGORY,
			array(
				'label'       => 'Foldship',
				'description' => 'Publish content from Notion on this site.',
			)
		);
	}

	public static function add_abilities(): void {
		self::add(
			'get-status',
			__( 'Status', 'foldship' ),
			'Shows whether Notion is connected, which databases are published, and how the current or last sync went, with its errors.',
			array( self::class, 'status' ),
			true
		);
		self::add(
			'preview-sync',
			__( 'Preview', 'foldship' ),
			'Lists the pages that a sync would create, update or check, without changing anything. Reads for 15 seconds at most; "complete" tells whether that was enough.',
			array( self::class, 'preview' ),
			true
		);
		self::add(
			'sync',
			__( 'Sync now', 'foldship' ),
			'Publishes everything that is new or has changed in Notion. Works for 15 seconds, then continues in the background: call foldship/get-status until "status" is no longer "running".',
			array( self::class, 'sync' ),
			false
		);
		self::add(
			'publish-page',
			__( 'Update from Notion', 'foldship' ),
			'Imports a single Notion page right away, and returns the address, status and problems of its post. The page must belong to a connected database, or be a subpage of a published page. Its Status property in Notion decides whether visitors can see it.',
			array( self::class, 'publish_page' ),
			false,
			array(
				'type'                 => 'object',
				'properties'           => array(
					'page' => array(
						'type'        => 'string',
						'description' => 'Link or ID of the Notion page.',
						'minLength'   => 32,
					),
				),
				'required'             => array( 'page' ),
				'additionalProperties' => false,
			)
		);
		self::add(
			'check-page',
			__( 'Check published page', 'foldship' ),
			'Opens a published post the way a visitor does, and lists its problems: page errors, missing text, files and link targets that do not work, blocks that visitors cannot see, and links that still lead to Notion. Use it after foldship/publish-page, with the post_id from there.',
			array( self::class, 'check_page' ),
			true,
			array(
				'type'                 => 'object',
				'properties'           => array(
					'post_id' => array(
						'type'        => 'integer',
						'description' => 'ID of the post in WordPress.',
						'minimum'     => 1,
					),
				),
				'required'             => array( 'post_id' ),
				'additionalProperties' => false,
			)
		);
	}

	/**
	 * @param lowercase-string&non-falsy-string $name
	 * @param array<string, mixed>              $input
	 */
	private static function add( string $name, string $label, string $description, callable $callback, bool $is_readonly, array $input = array() ): void {
		wp_register_ability(
			'foldship/' . $name,
			array(
				'label'               => $label,
				'description'         => $description,
				'category'            => self::CATEGORY,
				'output_schema'       => array( 'type' => 'object' ),
				'execute_callback'    => $callback,
				'permission_callback' => static fn(): bool => current_user_can( 'manage_options' ),
				'meta'                => array(
					'public'       => true,
					'show_in_rest' => true,
					// For MCP Adapter before 0.6.
					'mcp'          => array( 'public' => true ),
					'annotations'  => array(
						'readonly'    => $is_readonly,
						'destructive' => false,
						'idempotent'  => true,
					),
				),
			) + ( $input ? array( 'input_schema' => $input ) : array() )
		);
	}

	/** @return array<string, mixed> */
	public static function status(): array {
		$job  = Sync_Manager::status();
		$next = (int) wp_next_scheduled( Sync_Manager::CRON_HOOK );
		$last = Sync_Manager::last_success();
		return array(
			'connected' => Settings::is_configured(),
			'sources'   => array_map(
				static fn( array $database ): array => array(
					'id'   => $database['id'],
					'name' => $database['name'],
				),
				Database_Config::all()
			),
			'status'    => $job['status'],
			'pages'     => array(
				'done'  => $job['processed'],
				'total' => $job['total'],
			),
			'result'    => $job['stats'],
			'last_sync' => $last > 0 ? gmdate( 'c', $last ) : null,
			'next_sync' => $next > 0 ? gmdate( 'c', $next ) : null,
		);
	}

	/** @return array<string, mixed>|WP_Error */
	public static function preview() {
		if ( ! Settings::is_configured() ) {
			return self::not_configured();
		}
		return Sync_Manager::preview( true, true, Sync_Manager::INTERACTIVE_SECONDS );
	}

	/** @return array<string, mixed>|WP_Error */
	public static function sync() {
		$started = Sync_Manager::start( 'manual', true, true );
		if ( is_wp_error( $started ) ) {
			return $started;
		}
		Sync_Manager::step( Sync_Manager::INTERACTIVE_SECONDS );
		$status = self::status();
		if ( 'running' === $status['status'] ) {
			Sync_Manager::schedule_continuation( 0 );
		}
		return $status;
	}

	/**
	 * @param array{page: string} $input
	 * @return array<string, mixed>|WP_Error
	 */
	public static function publish_page( array $input ) {
		if ( ! Settings::is_configured() ) {
			return self::not_configured();
		}
		$page_id = Database_Config::parse_id( $input['page'] );
		if ( '' === $page_id ) {
			return new WP_Error( 'invalid', 'This is not the link or ID of a Notion page.', array( 'status' => 400 ) );
		}
		$stats = Sync_Manager::sync_page( $page_id );
		if ( is_wp_error( $stats ) ) {
			return $stats;
		}
		$post = get_post( Integrator::get_post_by_notion_id( $page_id ) );
		return array(
			'post_id' => $post->ID ?? 0,
			'title'   => $post ? get_the_title( $post ) : '',
			// A page can be left out, for example because it does not meet the conditions of its database.
			'status'  => $post->post_status ?? 'not_imported',
			'url'     => $post ? (string) get_permalink( $post ) : '',
			'errors'  => $stats['errors'],
		);
	}

	/**
	 * @param array{post_id: int|string} $input Everything is text in the query of a REST request.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function check_page( array $input ) {
		return Page_Check::run( (int) $input['post_id'] );
	}

	private static function not_configured(): WP_Error {
		return new WP_Error( 'not_configured', __( 'Enter the Notion key and a database first.', 'foldship' ), array( 'status' => 400 ) );
	}
}
