<?php
declare(strict_types=1);

use Foldship\Services\Metadata_Extractor;
use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__, 2 ) . '/includes/utils/Helper.php';

/**
 * Categories and tags of a page in a database are not lost.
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

		// Without terms in WordPress, the names remain.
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

		// An empty name switches the field off. The default must not bring it back.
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

	public function test_products_get_prices_stock_and_images(): void {
		$GLOBALS['__wp_registered_post_types'] = array( 'post', 'page', 'product' );
		$file       = static fn( string $url ): array => array( 'external' => array( 'url' => $url ) );
		$properties = array(
			'Type'    => array( 'type' => 'select', 'select' => array( 'name' => '商品' ) ),
			'Price'   => array( 'type' => 'number', 'number' => 24.5 ),
			'促销价'  => array( 'type' => 'number', 'number' => null ),
			'SKU'     => array( 'type' => 'unique_id', 'unique_id' => array( 'prefix' => 'BOAT', 'number' => 7 ) ),
			'Stock'   => array( 'type' => 'checkbox', 'checkbox' => false ),
			'Gallery' => array( 'type' => 'files', 'files' => array( $file( 'https://a.test/1.png' ), $file( 'https://a.test/2.png' ) ) ),
		);
		$expected   = array(
			'price'      => '24.5',
			'sale_price' => '',
			'sku'        => 'BOAT-7',
			'stock'      => false,
			'gallery'    => array( 'https://a.test/1.png', 'https://a.test/2.png' ),
		);
		$this->assertSame( $expected, Metadata_Extractor::extract_page_metadata( array( 'properties' => $properties ) )['product'] );
		$properties['Type']['select']['name'] = 'post';
		$this->assertArrayNotHasKey( 'product', Metadata_Extractor::extract_page_metadata( array( 'properties' => $properties ) ) );
	}
}
