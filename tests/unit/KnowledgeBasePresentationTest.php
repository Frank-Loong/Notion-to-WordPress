<?php
declare(strict_types=1);

use Foldship\Services\Content_Converter;
use Foldship\Services\Database_Renderer;
use Foldship\Services\Link_Preview;

final class KnowledgeBasePresentationTest extends PHPUnit\Framework\TestCase {
	protected function setUp(): void {
		$GLOBALS['__wp_options'] = array();
	}

	private function records(): array {
		$records = array();
		for ( $i = 1; $i <= 9; ++$i ) {
			$records[] = array(
				'id'         => 'record-' . $i,
				'url'        => 'https://notion.so/record-' . $i,
				'properties' => array(
					'Name' => array(
						'type'  => 'title',
						'title' => array( array( 'plain_text' => 'Entry ' . $i ) ),
					),
				),
			);
		}
		return $records;
	}

	public function test_configured_list_overrides_legacy_gallery_title_and_keeps_all_entries(): void {
		$GLOBALS['__wp_options']['foldship_options'] = array( 'embedded_database_view' => 'list' );
		$html                                        = Database_Renderer::render_records(
			array(
				'title'      => array( array( 'plain_text' => 'Gallery notes' ) ),
				'properties' => array(),
			),
			$this->records()
		);
		$this->assertStringContainsString( 'notion-database-list', $html );
		$this->assertSame( 1, substr_count( $html, '<h4' ) );
		$this->assertSame( 9, substr_count( $html, '<li' ) );
		$this->assertStringContainsString( 'https://notion.so/record-9', $html );
	}

	public function test_titles_are_escaped(): void {
		$html = Database_Renderer::render_records(
			array(
				'title'      => array( array( 'plain_text' => '<script>bad</script>' ) ),
				'properties' => array(),
			),
			$this->records()
		);
		$this->assertStringContainsString( 'notion-database-table', $html );
		$this->assertStringNotContainsString( '<script>', $html );
		$this->assertSame( 9, substr_count( $html, 'notion-table-title-cell' ) );
	}

	public function test_embed_metadata_prefers_open_graph_and_rejects_non_http_image(): void {
		$metadata = foldship_call( Link_Preview::class, 'parse', '<title>Fallback</title><meta property="og:title" content="知识库 &amp; Notes"><meta property="og:image" content="javascript:alert(1)">', 'https://example.org' );
		$this->assertSame( '知识库 & Notes', $metadata['title'] );
		$this->assertSame( '', $metadata['image'] );
		$metadata = foldship_call( Link_Preview::class, 'parse', '<meta property="og:image" content="https://example.org/cover.png">', 'https://example.org' );
		$this->assertSame( 'https://example.org/cover.png', $metadata['image'] );
	}

	public function test_embed_metadata_failure_preserves_source_link(): void {
		$html = Link_Preview::render( 'https://example.org/article' );
		$this->assertStringContainsString( 'notion-embed-card', $html );
		$this->assertStringContainsString( 'href="https://example.org/article"', $html );
		$this->assertStringNotContainsString( '<iframe', $html );
	}

	public function test_complete_block_conversion_preserves_matrix_row_separators(): void {
		$expression = '\\begin{pmatrix}1&2\\\\3&4\\end{pmatrix}';
		$api        = ( new ReflectionClass( Foldship\Services\API::class ) )->newInstanceWithoutConstructor();
		foreach ( array( 'classic', 'gutenberg' ) as $format ) {
			$GLOBALS['__wp_options']['foldship_options'] = array( 'output_format' => $format );
			$html                                        = Content_Converter::convert_blocks_to_html(
				array(
					array(
						'id'           => 'matrix',
						'type'         => 'equation',
						'has_children' => false,
						'equation'     => array( 'expression' => $expression ),
					),
				),
				$api
			);
			preg_match( '/data-expression="([^"]*)"/', $html, $matches );
			$this->assertSame( $expression, html_entity_decode( $matches[1], ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
		}
	}

	public function test_per_database_view_normalizes_ids_and_overrides_default(): void {
		$id = '123456781234123412341234567890ab';
		$GLOBALS['__wp_options']['foldship_options'] = array(
			'embedded_database_view'  => 'gallery',
			'embedded_database_views' => array( $id => 'list' ),
		);
		$html                                        = Database_Renderer::render_records(
			array(
				'id'         => '12345678-1234-1234-1234-1234567890AB',
				'properties' => array(),
			),
			$this->records()
		);
		$this->assertStringContainsString( 'notion-database-list', $html );
		$this->assertStringNotContainsString( 'notion-database-gallery', $html );
	}

	public function test_board_uses_configured_group_property_even_when_hidden_on_cards(): void {
		$GLOBALS['__wp_options'] = array();
		$html                    = Database_Renderer::render_records(
			array(
				'properties'  => array(
					'Priority' => array(
						'id'     => 'priority',
						'type'   => 'select',
						'select' => array( 'options' => array( array( 'name' => 'High' ), array( 'name' => 'Low' ) ) ),
					),
				),
				'notion_view' => array(
					'type'          => 'board',
					'configuration' => array(
						'properties' => array(),
						'group_by'   => array(
							'type'              => 'select',
							'property_id'       => 'priority',
							'sort'              => array( 'type' => 'ascending' ),
							'hide_empty_groups' => true,
						),
					),
				),
			),
			array(
				array(
					'properties' => array(
						'Name'     => array(
							'type'  => 'title',
							'title' => array( array( 'plain_text' => 'Priority card' ) ),
						),
						'Status'   => array(
							'type'   => 'status',
							'status' => array( 'name' => 'Wrong grouping' ),
						),
						'Priority' => array(
							'type'   => 'select',
							'select' => array( 'name' => 'High' ),
						),
					),
				),
			)
		);
		$this->assertStringContainsString( '>High</span>', $html );
		$this->assertStringNotContainsString( 'Wrong grouping', $html );
		$this->assertStringNotContainsString( '>Low</span>', $html );
	}

	public function test_gallery_does_not_leak_hidden_properties(): void {
		$GLOBALS['__wp_options'] = array();
		$html                    = Database_Renderer::render_records(
			array(
				'properties'  => array(
					'Visible' => array(
						'id'   => 'v',
						'type' => 'rich_text',
					),
					'Hidden'  => array(
						'id'   => 'h',
						'type' => 'rich_text',
					),
				),
				'notion_view' => array(
					'type'          => 'gallery',
					'configuration' => array(
						'properties' => array(
							array(
								'property_id' => 'v',
								'visible'     => true,
							),
							array(
								'property_id' => 'h',
								'visible'     => false,
							),
						),
					),
				),
			),
			array(
				array(
					'properties' => array(
						'Name'    => array(
							'type'  => 'title',
							'title' => array( array( 'plain_text' => 'Card' ) ),
						),
						'Visible' => array(
							'type'      => 'rich_text',
							'rich_text' => array( array( 'plain_text' => 'Shown text' ) ),
						),
						'Hidden'  => array(
							'type'      => 'rich_text',
							'rich_text' => array( array( 'plain_text' => 'Hidden text' ) ),
						),
					),
				),
			)
		);
		$this->assertStringContainsString( 'Shown text', $html );
		$this->assertStringNotContainsString( 'Hidden text', $html );
	}
}
