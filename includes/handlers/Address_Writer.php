<?php
declare(strict_types=1);

namespace Foldship\Handlers;

use Foldship\Core\Logger;
use Foldship\Core\Settings;
use Foldship\Services\API;
use Foldship\Services\API_Exception;
use Foldship\Services\Property_Formatter;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Writes the address of a published post to its page in Notion, if the settings name a property for it.
 * This is the only thing that the plugin ever changes there.
 */
final class Address_Writer {

	/** Address that the page in Notion has. */
	public const META_ADDRESS = '_notion_written_address';
	/** When Notion stored it, to recognize this edit in the next sync. */
	public const META_EDITED = '_notion_written_at';

	private const BATCH = 10;

	private API $notion_api;
	private string $database_id;

	public function __construct( API $notion_api, string $database_id ) {
		$this->notion_api  = $notion_api;
		$this->database_id = $database_id;
	}

	public static function is_enabled(): bool {
		return '' !== (string) Settings::get( 'address_property' );
	}

	/** What the page in Notion should contain. Only addresses that everybody can open. */
	public static function address( int $post_id ): string {
		return 'publish' === get_post_status( $post_id ) ? (string) get_permalink( $post_id ) : '';
	}

	/**
	 * Every address is stored as soon as it is written, so a later call continues with the others.
	 *
	 * @param array<string, int> $posts      Post ID by Notion ID.
	 * @param callable           $keep_going Called after each batch; returns false to pause.
	 * @return bool Whether all are written.
	 * @throws API_Exception When Notion does not allow it.
	 */
	public function write( array $posts, callable $keep_going ): bool {
		$property = $posts ? $this->property() : null;
		if ( null === $property ) {
			return true;
		}
		list( $name, $type ) = $property;
		// The first one shows whether the integration may write at all.
		$batches = array_merge( array( array_slice( $posts, 0, 1, true ) ), array_chunk( array_slice( $posts, 1, null, true ), self::BATCH, true ) );
		foreach ( $batches as $batch ) {
			$addresses = array_map( array( self::class, 'address' ), $batch );
			$answers   = $this->notion_api->update_pages( array_map( static fn( string $address ): array => array( $name => self::value( $type, $address ) ), $addresses ) );
			foreach ( $batch as $id => $post_id ) {
				$answer = $answers[ $id ];
				if ( $answer instanceof API_Exception ) {
					if ( 404 !== $answer->getCode() && ! $answer->is_archived() ) {
						throw $answer;
					}
					// This page is in the trash or no longer shared. It is not tried again until the address changes.
					Logger::warning_log( sprintf( 'The address could not be written to page %s: %s', $id, $answer->getMessage() ), 'Address' );
				} else {
					Field_Writer::write_meta( $post_id, self::META_EDITED, (string) ( $answer['last_edited_time'] ?? '' ) );
				}
				Field_Writer::write_meta( $post_id, self::META_ADDRESS, $addresses[ $id ] );
			}
			if ( ! $keep_going() ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * The first property of the database that has the chosen name.
	 *
	 * @return array{0: string, 1: string}|null Name and type.
	 */
	private function property(): ?array {
		$properties = array();
		foreach ( $this->notion_api->get_database( $this->database_id )['properties'] ?? array() as $name => $property ) {
			$properties[ $name ] = array(
				'name' => (string) $name,
				'type' => (string) ( $property['type'] ?? '' ),
			);
		}
		$property = Property_Formatter::find( $properties, array_map( 'trim', explode( ',', (string) Settings::get( 'address_property' ) ) ) );
		if ( null === $property ) {
			return null;
		}
		if ( ! in_array( $property['type'], array( 'url', 'rich_text' ), true ) ) {
			/* translators: %s: name of a Notion property. */
			throw new API_Exception( esc_html( sprintf( __( 'The property “%s” cannot store an address. Use one of the type URL or text.', 'foldship' ), $property['name'] ) ), 400 );
		}
		return array( $property['name'], $property['type'] );
	}

	/** @return array<string, mixed> */
	private static function value( string $type, string $address ): array {
		if ( 'url' === $type ) {
			return array( 'url' => '' === $address ? null : $address );
		}
		$text = array(
			'text' => array(
				'content' => $address,
				'link'    => array( 'url' => $address ),
			),
		);
		return array( 'rich_text' => '' === $address ? array() : array( $text ) );
	}
}
