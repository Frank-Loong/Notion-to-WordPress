<?php
declare(strict_types=1);

namespace Foldship\Services;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Decides whether a Notion page has to be imported again.
 *
 * A post stores the fingerprint of everything its last import was based on: the
 * page's edit time, the metadata WordPress actually uses, and the settings that
 * shape the output. Nothing else can trigger or suppress an update.
 */
class Incremental_Detector {

	public const META_FINGERPRINT = '_notion_sync_fingerprint';

	/** Increase when the generated HTML changes, so existing posts are refreshed once. */
	private const RENDER_VERSION = 5;

	/** Notion rounds edit times down to the minute; the rest allows for clock differences. */
	private const SETTLE_SECONDS = 120;

	/**
	 * @param array<string, mixed> $page
	 * @param array<string, mixed> $metadata
	 * @param array<int|string, mixed> $context
	 */
	public static function fingerprint( array $page, array $metadata, array $context = array() ): string {
		array_walk_recursive(
			$metadata,
			static function ( &$value ): void {
				// Notion signs file links anew in every response; the path identifies the file.
				if ( is_string( $value ) && Attachment_Processor::is_notion_temp_url( $value ) ) {
					$value = strtok( $value, '?' );
				}
			}
		);
		return hash( 'sha256', (string) wp_json_encode( array( self::RENDER_VERSION, $page['last_edited_time'] ?? '', $metadata, $context ) ) );
	}

	/**
	 * Whether later edits are guaranteed to carry a different edit time.
	 *
	 * An import that happens within the minute of the last edit may be followed by
	 * another edit with the same timestamp, so it must be checked again.
	 */
	public static function is_settled( string $last_edited_time, int $read_at ): bool {
		$edited_at = strtotime( $last_edited_time );
		return false === $edited_at || $edited_at + self::SETTLE_SECONDS <= $read_at;
	}
}
