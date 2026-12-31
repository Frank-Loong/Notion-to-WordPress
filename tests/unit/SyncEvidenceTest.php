<?php
declare(strict_types=1);

use NTWP\Handlers\Import_Coordinator;
use NTWP\Services\API_Exception;
use PHPUnit\Framework\TestCase;

/** What counts as proof that a page was deleted. tests/e2e covers the effect on posts. */
final class SyncEvidenceTest extends TestCase {
	/** @dataProvider pages */
	public function test_only_an_explicit_flag_proves_a_deletion( array $page, bool $deleted ): void {
		$method = new ReflectionMethod( Import_Coordinator::class, 'is_trashed' );
		$method->setAccessible( true );

		$this->assertSame( $deleted, $method->invoke( null, $page ) );
	}

	/** @return array<string, array{0: array<string, mixed>, 1: bool}> */
	public function pages(): array {
		return array(
			'readable'       => array( array( 'archived' => false, 'in_trash' => false ), false ),
			'nothing known'  => array( array(), false ),
			'archived'       => array( array( 'archived' => true ), true ),
			'in the trash'   => array( array( 'in_trash' => true ), true ),
		);
	}

	public function test_a_missing_page_is_inaccessible_but_not_a_reason_to_retry(): void {
		foreach ( array( 403, 404 ) as $status ) {
			$error = new API_Exception( 'Could not find page', $status );
			$this->assertTrue( $error->is_inaccessible() );
			$this->assertFalse( $error->is_retryable() );
		}
		$this->assertFalse( ( new API_Exception( 'Service unavailable', 503 ) )->is_inaccessible() );
	}
}
