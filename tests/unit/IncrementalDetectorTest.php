<?php
/**
 * What makes an already imported page count as changed.
 */

declare(strict_types=1);

namespace Foldship\Tests\Unit;

use Foldship\Services\Incremental_Detector;
use PHPUnit\Framework\TestCase;

final class IncrementalDetectorTest extends TestCase {
	private const PAGE     = array(
		'id'               => 'a1b2',
		'last_edited_time' => '2026-01-01T10:00:00.000Z',
	);
	private const METADATA = array(
		'title'  => 'Title',
		'status' => 'publish',
		'tags'   => array( 'a', 'b' ),
	);

	public function test_same_input_has_the_same_fingerprint(): void {
		$this->assertSame(
			Incremental_Detector::fingerprint( self::PAGE, self::METADATA ),
			Incremental_Detector::fingerprint( self::PAGE, self::METADATA )
		);
	}

	/**
	 * @dataProvider changes
	 */
	public function test_every_relevant_change_is_detected( array $page, array $metadata, array $context ): void {
		$this->assertNotSame(
			Incremental_Detector::fingerprint( self::PAGE, self::METADATA, array( 'parent' => 1 ) ),
			Incremental_Detector::fingerprint( array_merge( self::PAGE, $page ), array_merge( self::METADATA, $metadata ), array_merge( array( 'parent' => 1 ), $context ) )
		);
	}

	/** @return array<string, array{0: array, 1: array, 2: array}> */
	public function changes(): array {
		return array(
			'content edited'          => array( array( 'last_edited_time' => '2026-01-01T10:01:00.000Z' ), array(), array() ),
			'title'                   => array( array(), array( 'title' => 'New' ), array() ),
			'tag removed'             => array( array(), array( 'tags' => array( 'a' ) ), array() ),
			'last tag removed'        => array( array(), array( 'tags' => array() ), array() ),
			'password added'          => array( array(), array( 'password' => 'secret' ), array() ),
			'moved to another parent' => array( array(), array(), array( 'parent' => 2 ) ),
		);
	}

	public function test_new_signatures_of_file_links_are_no_change(): void {
		$image = 'https://prod-files-secure.s3.us-west-2.amazonaws.com/a.png?X-Amz-Algorithm=AWS4&X-Amz-Signature=';

		$this->assertSame(
			Incremental_Detector::fingerprint( self::PAGE, array( 'featured_image' => $image . 'one' ) ),
			Incremental_Detector::fingerprint( self::PAGE, array( 'featured_image' => $image . 'two' ) )
		);
		$this->assertNotSame(
			Incremental_Detector::fingerprint( self::PAGE, array( 'featured_image' => 'https://images.example/?id=1' ) ),
			Incremental_Detector::fingerprint( self::PAGE, array( 'featured_image' => 'https://images.example/?id=2' ) )
		);
	}

	/** Notion rounds edit times to the minute, so a second edit may carry the same time. */
	public function test_a_page_read_right_after_an_edit_is_checked_again(): void {
		$edited = '2026-01-01T10:00:00.000Z';
		$time   = (int) strtotime( $edited );

		$this->assertFalse( Incremental_Detector::is_settled( $edited, $time + 30 ) );
		$this->assertFalse( Incremental_Detector::is_settled( $edited, $time + 90 ) );
		$this->assertTrue( Incremental_Detector::is_settled( $edited, $time + 120 ) );
	}
}
