<?php
declare(strict_types=1);

use Foldship\Handlers\Integrator;
use Foldship\Services\Database_Config;

final class DatabaseSourceIsolationWpdbStub {
    public string $postmeta = 'wp_postmeta';
    public string $posts = 'wp_posts';
    /** @var array<int, mixed> */
    public array $prepare_arguments = [];

    public function prepare( string $query, ...$arguments ): string {
        if ( substr_count( $query, '%s' ) !== count( $arguments ) ) {
            throw new InvalidArgumentException( 'Placeholders and arguments differ' );
        }
        $this->prepare_arguments = $arguments;
        return $query;
    }

    public function get_var( string $query ) {
        return '21';
    }
}

final class DatabaseSourceIsolationTest extends \PHPUnit\Framework\TestCase {
    private $previous_wpdb;

    protected function setUp(): void {
        $this->previous_wpdb = $GLOBALS['wpdb'] ?? null;
        $GLOBALS['wpdb'] = new DatabaseSourceIsolationWpdbStub();
    }

    protected function tearDown(): void {
        if ($this->previous_wpdb === null) {
            unset($GLOBALS['wpdb']);
            return;
        }
        $GLOBALS['wpdb'] = $this->previous_wpdb;
    }

    public function test_lookup_is_limited_to_the_database_and_accepts_both_id_formats(): void {
        $page     = 'aaaaaaaa1111aaaa1111aaaa1111aaaa';
        $database = 'bbbbbbbb-2222-bbbb-2222-bbbb2222bbbb';

        $this->assertSame( 21, Integrator::get_post_by_notion_id( $page, $database ) );

        $arguments = $GLOBALS['wpdb']->prepare_arguments;
        $this->assertSame( Database_Config::META_DATABASE_ID, $arguments[0] );
        foreach ( [ $page, 'aaaaaaaa-1111-aaaa-1111-aaaa1111aaaa', $database, 'bbbbbbbb2222bbbb2222bbbb2222bbbb' ] as $id ) {
            $this->assertContains( $id, $arguments );
        }
        $this->assertLessThan( array_search( $page, $arguments, true ), array_search( $database, $arguments, true ) );
    }

    public function test_no_lookup_without_an_id(): void {
        $this->assertSame( 0, Integrator::get_post_by_notion_id( '' ) );
        $this->assertSame( [], $GLOBALS['wpdb']->prepare_arguments );
    }
}
