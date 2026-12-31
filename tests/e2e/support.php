<?php
declare(strict_types=1);

/** Fixture builders, mock control and assertions shared by the scenarios. */
final class E2E {
	public const DB = 'd0000000-0000-4000-8000-000000000001';

	/** @var array<string, callable> */
	public static array $scenarios = array();
	/** @var array<int, array{0:string,1:bool,2:string}> */
	public static array $current = array();
	/** @var array<string, string> Texts to replace in everything that Notion says. */
	public static array $words = array();
	private static int $sequence = 0;

	public static function scenario( string $name, callable $run ): void {
		self::$scenarios[ $name ] = $run;
	}

	/** @param mixed $detail */
	public static function check( string $label, bool $ok, $detail = '' ): void {
		self::$current[] = array( $label, $ok, is_string( $detail ) ? $detail : (string) json_encode( $detail, JSON_UNESCAPED_UNICODE ) );
	}

	/** @param mixed $expected @param mixed $actual */
	public static function same( string $label, $expected, $actual ): void {
		self::check( $label, $expected === $actual, 'expected ' . json_encode( $expected, JSON_UNESCAPED_UNICODE ) . ', got ' . json_encode( $actual, JSON_UNESCAPED_UNICODE ) );
	}

	public static function mock( string $path, array $data = array() ): array {
		$base     = preg_replace( '#/v1/?$#', '', (string) ( getenv( 'NTWP_NOTION_API_BASE' ) ?: 'http://127.0.0.1:9100/v1/' ) );
		$response = file_get_contents(
			$base . '/__' . $path,
			false,
			stream_context_create( array( 'http' => array( 'method' => 'POST', 'header' => 'Content-Type: application/json', 'content' => strtr( (string) json_encode( (object) $data, JSON_UNESCAPED_UNICODE ), self::$words ), 'timeout' => 20 ) ) )
		);
		return (array) json_decode( (string) $response, true );
	}

	public static function mock_origin(): string {
		return (string) preg_replace( '#/v1/?$#', '', (string) ( getenv( 'NTWP_NOTION_API_BASE' ) ?: 'http://127.0.0.1:9100/v1/' ) );
	}

	/** Remove everything this suite owns and restore a clean configuration. */
	public static function reset( array $options = array() ): void {
		global $wpdb;
		self::mock( 'reset' );
		$ids = $wpdb->get_col( "SELECT ID FROM {$wpdb->posts}" );
		if ( $ids ) {
			$wpdb->query( "DELETE FROM {$wpdb->posts}" );
			$wpdb->query( "DELETE FROM {$wpdb->postmeta}" );
			$wpdb->query( "DELETE FROM {$wpdb->term_relationships}" );
		}
		$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\_transient%' OR option_name LIKE 'notion\_to\_wordpress\_%' OR option_name LIKE 'ntwp\_%'" );
		wp_cache_flush();
		update_option(
			'notion_to_wordpress_options',
			array_merge(
				array(
					'notion_api_key'     => str_repeat( 'k', 40 ),
					'databases'          => array( array( 'id' => self::DB ) ),
					'sync_schedule'      => 'ntwp_ten_minutes',
					'debug_level'        => 2,
				),
				$options
			)
		);
		self::mock( 'put', array( 'databases' => array( self::database( self::DB ) ) ) );
	}

	public static function set_option( string $key, $value ): void {
		wp_cache_flush();
		$options         = get_option( 'notion_to_wordpress_options' );
		$options[ $key ] = $value;
		update_option( 'notion_to_wordpress_options', $options );
	}

	/**
	 * Run one scheduled sync in a separate process, optionally acting while it runs.
	 *
	 * @return array{queries?: int, memory?: int}
	 */
	public static function sync( ?callable $meanwhile = null ): array {
		$env = array_merge( getenv(), array() );
		$run = proc_open( array( PHP_BINARY, __DIR__ . '/run.php', '--sync' ), array( 1 => array( 'pipe', 'w' ), 2 => array( 'pipe', 'w' ) ), $pipes, null, $env );
		if ( $meanwhile ) {
			$meanwhile();
		}
		$out  = stream_get_contents( $pipes[1] ) . stream_get_contents( $pipes[2] );
		$code = proc_close( $run );
		if ( 0 !== $code ) {
			throw new RuntimeException( 'sync process exited ' . $code . ': ' . substr( trim( $out ), 0, 400 ) );
		}
		wp_cache_flush();
		return (array) json_decode( $out, true );
	}

	/** Run a sync with extra code in WordPress, only for this lane. */
	public static function sync_with( string $code ): void {
		$lane = (int) getenv( 'NTWP_LANE' );
		$file = WPMU_PLUGIN_DIR . "/ntwp-e2e-$lane.php";
		wp_mkdir_p( WPMU_PLUGIN_DIR );
		file_put_contents( $file, "<?php\nif ( '$lane' !== getenv( 'NTWP_LANE' ) ) { return; }\n" . $code );
		try {
			self::sync();
		} finally {
			unlink( $file );
		}
	}

	public static function id(): string {
		return sprintf( 'a0000000-0000-4000-8000-%012x', ++self::$sequence );
	}

	public static function database( string $id, array $properties = array(), array $extra = array() ): array {
		return array_merge(
			array(
				'object'     => 'database',
				'id'         => $id,
				'title'      => array( array( 'plain_text' => 'DB' ) ),
				'properties' => (object) $properties,
			),
			$extra
		);
	}

	public static function page( string $id, string $title, array $properties = array(), array $extra = array() ): array {
		return array_merge(
			array(
				'id'               => $id,
				'parent'           => array( 'type' => 'database_id', 'database_id' => self::DB ),
				'created_time'     => '2026-01-05T08:00:00.000Z',
				'last_edited_time' => gmdate( 'c', time() - 7200 ),
				'url'              => 'https://www.notion.so/' . str_replace( '-', '', $id ),
				'cover'            => null,
				'icon'             => null,
				'properties'       => array_merge(
					array(
						'Title'  => array( 'id' => 'title', 'type' => 'title', 'title' => array( array( 'plain_text' => $title ) ) ),
						'Status' => self::select( 'Published' ),
					),
					$properties
				),
			),
			$extra
		);
	}

	public static function select( ?string $name ): array {
		return array( 'type' => 'select', 'select' => null === $name ? null : array( 'name' => $name ) );
	}

	public static function multi( string ...$names ): array {
		return array( 'type' => 'multi_select', 'multi_select' => array_map( static fn( $name ) => array( 'name' => $name ), $names ) );
	}

	/** @param string|array $text */
	public static function rich( $text, array $annotations = array(), ?string $href = null ): array {
		return array( array( 'type' => 'text', 'plain_text' => $text, 'annotations' => $annotations, 'href' => $href ) );
	}

	public static function block( string $type, array $data, array $children = array() ): array {
		$block = array( 'object' => 'block', 'id' => self::id(), 'type' => $type, 'has_children' => false, $type => $data );
		if ( $children ) {
			$block['children'] = $children;
		}
		return $block;
	}

	public static function p( string $text, array $children = array() ): array {
		return self::block( 'paragraph', array( 'rich_text' => self::rich( $text ) ), $children );
	}

	/** @param array<int, array> $blocks */
	public static function add( array $page, array $blocks = array() ): string {
		self::mock( 'put', array( 'pages' => array( $page ), 'blocks' => array( $page['id'] => $blocks ) ) );
		return $page['id'];
	}

	public static function post( string $notion_id ): ?WP_Post {
		global $wpdb;
		wp_cache_flush();
		$id = $wpdb->get_var( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_notion_page_id' AND meta_value = %s ORDER BY post_id LIMIT 1", $notion_id ) );
		return $id ? get_post( (int) $id ) : null;
	}

	public static function post_count(): int {
		global $wpdb;
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = '_notion_page_id'" );
	}

	public static function content( string $notion_id ): string {
		$post = self::post( $notion_id );
		return $post ? $post->post_content : '';
	}

	/** Render the post the way a visitor receives it. */
	public static function rendered( string $notion_id ): string {
		return (string) apply_filters( 'the_content', self::content( $notion_id ) );
	}
}
