<?php
declare(strict_types=1);

use Foldship\Services\API;
use Foldship\Services\API_Exception;

/** Answers block requests from memory. */
final class ContentApiFixture extends API {
    /** @var array<string, array<string, mixed>|API_Exception> */
    public array $responses = [];
    /** @var array<int, array<int, string>> */
    public array $batches = [];

    public function __construct() {}

    public function send_request(string $endpoint, string $method = 'GET', array $data = []): array {
        $response = $this->batch_send_requests([$endpoint])[0];
        if ($response instanceof API_Exception) {
            throw $response;
        }
        return $response;
    }

    public function batch_send_requests(array $endpoints): array {
        $this->batches[] = array_values($endpoints);
        return array_map(fn(string $endpoint) => $this->responses[$endpoint] ?? new API_Exception('not found', 404), $endpoints);
    }

    public function children(string $id, array $blocks, ?string $next = null, string $cursor = ''): void {
        $this->responses["blocks/{$id}/children?page_size=100" . ($cursor === '' ? '' : "&start_cursor={$cursor}")] = [
            'results' => $blocks,
            'has_more' => $next !== null,
            'next_cursor' => $next,
        ];
    }
}

final class ApiContentReliabilityTest extends PHPUnit\Framework\TestCase {
    private function block(string $id, bool $has_children = false, string $type = 'paragraph'): array {
        return ['id' => $id, 'type' => $type, 'has_children' => $has_children, $type => []];
    }

    public function test_unconfigured_api_client_can_be_constructed(): void {
        $api = new API('');

        $this->assertFalse($api->is_api_key_set());
    }

    public function test_unconfigured_client_rejects_network_requests_lazily(): void {
        $api = new API('');

        $this->expectException(InvalidArgumentException::class);
        $api->send_request('users/me');
    }

    public function test_content_is_complete_across_pages_and_levels(): void {
        $api = new ContentApiFixture();
        $api->children('page', [$this->block('a', true)], 'c2');
        $api->children('page', [$this->block('b', true)], null, 'c2');
        $api->children('a', [$this->block('a1')], 'c3');
        $api->children('a', [$this->block('a2')], null, 'c3');
        $api->children('b', [$this->block('b1')]);

        $blocks = $api->get_page_content('page');

        $this->assertSame(['a', 'b'], array_column($blocks, 'id'));
        $this->assertSame(['a1', 'a2'], array_column($blocks[0]['children'], 'id'));
        $this->assertSame(['b1'], array_column($blocks[1]['children'], 'id'));
        $this->assertCount(2, $api->batches[2], 'Blocks of one level are requested together');
    }

    /** @dataProvider statuses */
    public function test_a_failed_request_is_never_taken_for_empty_content(string $failing, int $status): void {
        $api = new ContentApiFixture();
        $api->children('page', [$this->block('a', true)]);
        $api->responses["blocks/{$failing}/children?page_size=100"] = new API_Exception('simulated failure', $status);

        $this->expectException(API_Exception::class);
        $this->expectExceptionMessage('simulated failure');
        $api->get_page_content('page');
    }

    /** @return array<string, array{0: string, 1: int}> */
    public function statuses(): array {
        return ['page unavailable' => ['page', 503], 'page not shared' => ['page', 404], 'nested block unavailable' => ['a', 503]];
    }

    public function test_a_removed_nested_block_is_skipped_only_while_the_page_is_readable(): void {
        $api = new ContentApiFixture();
        $api->children('page', [$this->block('a', true), $this->block('b')]);
        $api->responses['pages/page'] = ['id' => 'page'];

        $this->assertSame(['a', 'b'], array_column($api->get_page_content('page'), 'id'));

        unset($api->responses['pages/page']);
        $this->expectException(API_Exception::class);
        $api->get_page_content('page');
    }

    public function test_a_repeated_cursor_fails_instead_of_returning_partial_content(): void {
        $api = new ContentApiFixture();
        $api->children('page', [$this->block('a')], 'same');
        $api->children('page', [$this->block('b')], 'same', 'same');

        $this->expectException(API_Exception::class);
        $api->get_page_content('page');
    }

    public function test_only_temporary_failures_are_retried(): void {
        foreach ([0, 409, 429, 500, 502, 503, 504, 529] as $status) {
            $this->assertTrue((new API_Exception('', $status))->is_retryable(), (string) $status);
        }
        foreach ([400, 401, 403, 404] as $status) {
            $this->assertFalse((new API_Exception('', $status))->is_retryable(), (string) $status);
        }
    }
}
