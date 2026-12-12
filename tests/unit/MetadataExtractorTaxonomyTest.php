<?php
declare(strict_types=1);

use NTWP\Services\Metadata_Extractor;
use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__, 2 ) . '/includes/utils/Helper.php';

/**
 * 回归：Notion database 的页面 object 恒为 'page'，
 * extract_page_metadata() 走 extract_page_type_metadata() 分支，
 * 修复前该分支从不调用 extract_taxonomies()，分类与标签全部丢失。
 */
final class MetadataExtractorTaxonomyTest extends TestCase {

	protected function setUp(): void {
		$GLOBALS['__wp_options'] = array();
	}

	public function test_page_branch_extracts_categories_and_tags(): void {
		$page = $this->make_page(
			array(
				'Name'       => $this->title_prop( 'Taxonomy fixture' ),
				'Categories' => $this->multi_select_prop( array( 'Tech', 'News' ) ),
				'Tags'       => $this->multi_select_prop( array( 'alpha', 'beta' ) ),
			)
		);

		$metadata = Metadata_Extractor::extract_page_metadata( $page );

		// 未桩化 get_term_by()/wp_create_term() 时按名称回落，仍然必须非空。
		self::assertSame( array( 'Tech', 'News' ), array_values( $metadata['categories'] ) );
		self::assertSame( array( 'alpha', 'beta' ), $metadata['tags'] );
	}

	public function test_page_branch_keeps_taxonomies_empty_without_properties(): void {
		$page = array(
			'id'         => 'ffffffff-ffff-ffff-ffff-ffffffffffff',
			'object'     => 'page',
			'url'        => 'https://www.notion.so/Empty-fixture',
			'properties' => array(),
		);

		$metadata = Metadata_Extractor::extract_page_metadata( $page );

		self::assertSame( array(), $metadata['categories'] );
		self::assertSame( array(), $metadata['tags'] );
	}

	public function test_page_branch_respects_explicitly_blanked_taxonomy_mapping(): void {
		$page = $this->make_page(
			array(
				'Name'       => $this->title_prop( 'Blank mapping fixture' ),
				'Categories' => $this->multi_select_prop( array( 'Tech' ) ),
				'Tags'       => $this->multi_select_prop( array( 'alpha' ) ),
			)
		);

		$metadata = Metadata_Extractor::extract_page_metadata(
			$page,
			array(
				'title'      => 'Name',
				'categories' => '',
				'tags'       => '',
			)
		);

		// 显式留空的键必须保持留空：用户关掉了分类/标签映射，不能被默认值救回来。
		self::assertSame( array(), $metadata['categories'] );
		self::assertSame( array(), $metadata['tags'] );
	}

	public function test_page_branch_normalizes_post_type_from_property(): void {
		$page = $this->make_page(
			array(
				'Name' => $this->title_prop( 'Post type fixture' ),
				'Type' => array(
					'type'   => 'select',
					'select' => array( 'name' => 'Page' ),
				),
			)
		);

		$metadata = Metadata_Extractor::extract_page_metadata( $page );

		self::assertSame( 'page', $metadata['post_type'] );
	}

	private function make_page( array $properties ): array {
		return array(
			'id'         => 'abababab-abab-abab-abab-abababababab',
			'object'     => 'page',
			'url'        => 'https://www.notion.so/Fixture',
			'properties' => $properties,
		);
	}

	private function title_prop( string $text ): array {
		return array(
			'type'  => 'title',
			'title' => array( array( 'plain_text' => $text ) ),
		);
	}

	private function multi_select_prop( array $names ): array {
		return array(
			'type'         => 'multi_select',
			'multi_select' => array_map(
				static fn( string $name ): array => array( 'name' => $name ),
				$names
			),
		);
	}
}
