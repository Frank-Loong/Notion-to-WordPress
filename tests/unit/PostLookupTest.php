<?php
declare(strict_types=1);

use Foldship\Handlers\Integrator;

final class PostLookupWpdbStub {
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

final class PostLookupTest extends \PHPUnit\Framework\TestCase {
    private $previous_wpdb;

    protected function setUp(): void {
        $this->previous_wpdb = $GLOBALS['wpdb'] ?? null;
        $GLOBALS['wpdb'] = new PostLookupWpdbStub();
    }

    protected function tearDown(): void {
        if ($this->previous_wpdb === null) {
            unset($GLOBALS['wpdb']);
            return;
        }
        $GLOBALS['wpdb'] = $this->previous_wpdb;
    }

    public function test_lookup_accepts_both_id_formats(): void {
        $this->assertSame( 21, Integrator::get_post_by_notion_id( 'aaaaaaaa1111aaaa1111aaaa1111aaaa' ) );
        $this->assertSame( [ 'aaaaaaaa1111aaaa1111aaaa1111aaaa', 'aaaaaaaa-1111-aaaa-1111-aaaa1111aaaa' ], $GLOBALS['wpdb']->prepare_arguments );
    }

    public function test_no_lookup_without_an_id(): void {
        $this->assertSame( 0, Integrator::get_post_by_notion_id( '' ) );
        $this->assertSame( [], $GLOBALS['wpdb']->prepare_arguments );
    }
}
