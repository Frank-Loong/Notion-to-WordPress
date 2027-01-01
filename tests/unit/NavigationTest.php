<?php
declare(strict_types=1);

use Foldship\Framework\Navigation;
use PHPUnit\Framework\TestCase;

final class NavigationTest extends TestCase {
	/** @return array<int, array{id: int, title: string, url: string, parent: int}> */
	private static function sample_nodes(): array {
		return array(
			1 => array(
				'id'     => 1,
				'title'  => 'Handbook',
				'url'    => 'https://example.test/handbook/',
				'parent' => 0,
			),
			2 => array(
				'id'     => 2,
				'title'  => 'Getting Started',
				'url'    => 'https://example.test/handbook/getting-started/',
				'parent' => 1,
			),
			3 => array(
				'id'     => 3,
				'title'  => 'Installation',
				'url'    => 'https://example.test/handbook/getting-started/installation/',
				'parent' => 2,
			),
			4 => array(
				'id'     => 4,
				'title'  => 'FAQ',
				'url'    => 'https://example.test/handbook/faq/',
				'parent' => 1,
			),
			5 => array(
				'id'     => 5,
				'title'  => 'Troubleshooting',
				'url'    => 'https://example.test/handbook/faq/troubleshooting/',
				'parent' => 4,
			),
		);
	}

	public function test_renders_nested_tree_and_opens_active_ancestor_branch(): void {
		$html = Navigation::render_tree( 1, 3, self::sample_nodes() );

		self::assertStringContainsString( '<nav class="notion-kb-nav" aria-label="Handbook">', $html );
		self::assertStringContainsString( '<div class="notion-kb-nav-root"><a href="https://example.test/handbook/">Handbook</a></div>', $html );
		self::assertStringContainsString( '<details class="notion-kb-nav-group" open><summary><a href="https://example.test/handbook/getting-started/">Getting Started</a></summary>', $html );
		self::assertStringContainsString( '<a href="https://example.test/handbook/getting-started/installation/" aria-current="page">Installation</a>', $html );
		// Sibling branch stays collapsed.
		self::assertStringContainsString( '<details class="notion-kb-nav-group"><summary><a href="https://example.test/handbook/faq/">FAQ</a></summary>', $html );
	}

	public function test_depth_and_show_root_options(): void {
		$html = Navigation::render_tree( 1, 1, self::sample_nodes(), 1, false );

		self::assertStringNotContainsString( 'notion-kb-nav-root', $html );
		self::assertStringContainsString( 'Getting Started', $html );
		self::assertStringNotContainsString( 'Installation', $html );
	}

	public function test_returns_empty_string_when_root_has_no_children(): void {
		$nodes = array(
			1 => array(
				'id'     => 1,
				'title'  => 'Solo Page',
				'url'    => 'https://example.test/solo/',
				'parent' => 0,
			),
		);
		self::assertSame( '', Navigation::render_tree( 1, 1, $nodes ) );
	}
}
