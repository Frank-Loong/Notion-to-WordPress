<?php
/**
 * Golden snapshots for representative Notion content blocks.
 */

declare(strict_types=1);

use Foldship\Services\API;
use Foldship\Services\Content_Converter;
use PHPUnit\Framework\TestCase;

final class ContentConverterSnapshotTest extends TestCase {
	/** @var array<int, array<string, mixed>> */
	private array $blocks;

	private API $api;

	protected function setUp(): void {
		$fixture_path = dirname( __DIR__ ) . '/fixtures/notion/core-content-blocks.json';
		$this->blocks = json_decode( (string) file_get_contents( $fixture_path ), true, 512, JSON_THROW_ON_ERROR );
		$this->api    = ( new ReflectionClass( API::class ) )->newInstanceWithoutConstructor();

		$GLOBALS['__wp_options'] = array();
	}

	private function convert( string $format ): string {
		$GLOBALS['__wp_options']['foldship_options'] = array( 'output_format' => $format );

		return Content_Converter::convert_blocks_to_html( $this->blocks, $this->api );
	}

	public function test_fixture_covers_the_core_block_matrix(): void {
		$types = array_column( $this->blocks, 'type' );

		$this->assertCount( 15, $this->blocks );
		$this->assertSame(
			array(
				'paragraph',
				'heading_2',
				'bulleted_list_item',
				'bulleted_list_item',
				'numbered_list_item',
				'to_do',
				'quote',
				'code',
				'equation',
				'divider',
				'bookmark',
				'table',
				'toggle',
				'callout',
				'future_block',
			),
			$types
		);
	}

	/**
	 * After an intended change of the markup, run the test once with UPDATE_SNAPSHOTS=1,
	 * review the difference, and increase Incremental_Detector::RENDER_VERSION.
	 *
	 * @dataProvider outputFormatProvider
	 */
	public function test_output_matches_golden_snapshot( string $format ): void {
		$snapshot = dirname( __DIR__ ) . '/snapshots/content-core.' . $format . '.html';
		$html     = $this->convert( $format ) . "\n";
		if ( getenv( 'UPDATE_SNAPSHOTS' ) ) {
			file_put_contents( $snapshot, $html );
		}

		$this->assertStringEqualsFile( $snapshot, $html );
	}

	public function test_classic_snapshot_preserves_structure_and_escapes_content(): void {
		$html = $this->convert( 'classic' );

		$this->assertStringContainsString( 'Hello &lt;Notion&gt; &amp; WordPress', $html );
		$this->assertStringNotContainsString( 'Hello <Notion>', $html );
		$this->assertStringContainsString( '<ul><li id="notion-block-block-bullet-1"', $html );
		$this->assertStringContainsString( 'Bullet two<p id="notion-block-block-nested-paragraph"', $html );
		$this->assertStringContainsString( '<pre id="notion-block-block-code"', $html );
		$this->assertStringContainsString( 'if (a &lt; b &amp;&amp; b &gt; 0)', $html );
		$this->assertStringContainsString( 'data-expression="E = mc^2"', $html );
		$this->assertStringContainsString( '<div id="notion-block-block-table" class="notion-table-wrap', $html );
		$this->assertStringContainsString( '<th scope="col">Name</th><th scope="col">Value</th>', $html );
		$this->assertStringContainsString( '<!-- Unsupported block: future_block -->', $html );
		$this->assertStringNotContainsString( 'notion-block-block-unsupported', $html );
	}

	public function test_gutenberg_snapshot_keeps_valid_list_hierarchy(): void {
		$html = $this->convert( 'gutenberg' );

		$this->assertStringContainsString( '<!-- wp:paragraph -->', $html );
		$this->assertStringContainsString( '<!-- wp:heading {"level":2} -->', $html );
		$this->assertMatchesRegularExpression( '/<ul><!-- wp:list-item -->\s*<li class="notion-block-block-bullet-1 notion-block notion-bulleted_list_item"/', $html );
		$this->assertMatchesRegularExpression( '/<ol><!-- wp:list-item -->\s*<li class="notion-block-block-numbered notion-block notion-numbered_list_item"/', $html );
		$this->assertStringNotContainsString( '<ul><div', $html );
		$this->assertStringNotContainsString( '<ol><div', $html );
		$this->assertStringContainsString( '<!-- wp:separator -->', $html );
		$this->assertStringContainsString( '<!-- /wp:separator -->', $html );
	}

	public function test_empty_and_unknown_blocks_degrade_without_throwing(): void {
		$this->assertSame( '', Content_Converter::convert_blocks_to_html( array(), $this->api ) );
		$this->assertSame(
			'<!-- Unsupported block: future_block -->',
			Content_Converter::convert_blocks_to_html(
				array(
					array(
						'id'           => 'unknown',
						'type'         => 'future_block',
						'has_children' => false,
					),
				),
				$this->api
			)
		);
	}

	/**
	 * @return array<string, array{0:string}>
	 */
	public function outputFormatProvider(): array {
		return array(
			'classic'   => array( 'classic' ),
			'gutenberg' => array( 'gutenberg' ),
		);
	}
}
