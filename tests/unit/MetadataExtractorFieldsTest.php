<?php
declare(strict_types=1);

use Foldship\Services\Metadata_Extractor;
use PHPUnit\Framework\TestCase;

/** Slug, author, SEO and custom fields, and the defaults of a database. */
final class MetadataExtractorFieldsTest extends TestCase {

	private static function text( string $text ): array {
		return array(
			'type'      => 'rich_text',
			'rich_text' => '' === $text ? array() : array( array( 'plain_text' => $text ) ),
		);
	}

	private static function file( string $name, string $url ): array {
		return array(
			'type'  => 'files',
			'files' => array(
				array(
					'name' => $name,
					'type' => 'file',
					'file' => array( 'url' => $url ),
				),
			),
		);
	}

	private static function extract( array $properties, array $mapping = array(), array $custom = array(), array $defaults = array() ): array {
		return Metadata_Extractor::extract_page_metadata(
			array(
				'object'     => 'page',
				'properties' => $properties,
			),
			$mapping,
			$custom,
			$defaults
		);
	}

	public function test_slug_and_seo_are_found_by_their_common_names(): void {
		$metadata = self::extract(
			array(
				'Slug'            => self::text( ' my-page ' ),
				'SEO Title'       => self::text( 'For search' ),
				'SEO Description' => self::text( '' ),
			)
		);
		self::assertSame( 'my-page', $metadata['slug'] );
		self::assertSame(
			array(
				'title'       => 'For search',
				'description' => '',
			),
			$metadata['seo'],
			'An emptied property is reported, a missing one is not.'
		);
	}

	/** @dataProvider statuses */
	public function test_the_status_is_understood( string $expected, array $property, array $names = array() ): void {
		$metadata = Metadata_Extractor::extract_page_metadata( array( 'properties' => array( 'Status' => $property ) ), array(), array(), array(), $names ? $names : \Foldship\Core\Settings::STATUS_NAMES );
		self::assertSame( $expected, $metadata['status'] );
		self::assertContains( 'status', $metadata['managed'] );
	}

	public function test_pages_can_be_chosen_by_any_property(): void {
		$select = array(
			'type'   => 'select',
			'select' => array( 'name' => 'Blog' ),
		);
		$none   = array(
			'type'   => 'select',
			'select' => null,
		);
		self::assertTrue( Metadata_Extractor::matches( $select, 'News, BLOG' ) );
		self::assertTrue( Metadata_Extractor::matches( $select, '' ) );
		self::assertFalse( Metadata_Extractor::matches( $select, 'Shop' ) );
		self::assertFalse( Metadata_Extractor::matches( $none, '' ) );
		self::assertFalse( Metadata_Extractor::matches( $none, 'Blog' ) );
		self::assertTrue( Metadata_Extractor::matches( self::text( ' Blog ' ), 'blog' ) );
		self::assertFalse(
			Metadata_Extractor::matches(
				array(
					'type'     => 'checkbox',
					'checkbox' => false,
				),
				'yes'
			)
		);
		self::assertNull(
			Metadata_Extractor::matches(
				array(
					'type'    => 'formula',
					'formula' => array( 'type' => 'unsupported' ),
				),
				''
			)
		);
	}

	/** @return array<string, array<int, mixed>> */
	public function statuses(): array {
		$select = static fn( string $name ): array => array(
			'type'   => 'select',
			'select' => array( 'name' => $name ),
		);
		$own    = array(
			'publish' => ' Done ，已完成 , Fertig',
			'private' => '',
		);
		return array(
			'usual word'      => array( 'publish', $select( 'published' ) ),
			'Chinese'         => array( 'publish', $select( '已发布' ) ),
			'private'         => array( 'private', $select( 'Private' ) ),
			'anything else'   => array( 'draft', $select( 'In progress' ) ),
			'own word'        => array( 'publish', $select( 'FERTIG' ), $own ),
			'Chinese comma'   => array( 'publish', $select( '已完成' ), $own ),
			'usual word off'  => array( 'draft', $select( 'Published' ), $own ),
			'nothing chosen'  => array(
				'draft',
				array(
					'type'   => 'select',
					'select' => null,
				),
				$own,
			),
			'checked box'     => array(
				'publish',
				array(
					'type'     => 'checkbox',
					'checkbox' => true,
				),
			),
			'box not checked' => array(
				'draft',
				array(
					'type'     => 'checkbox',
					'checkbox' => false,
				),
			),
			'checked formula' => array(
				'publish',
				array(
					'type'    => 'formula',
					'formula' => array(
						'type'    => 'boolean',
						'boolean' => true,
					),
				),
			),
		);
	}

	public function test_an_empty_slug_is_not_reported(): void {
		self::assertArrayNotHasKey( 'slug', self::extract( array( 'Slug' => self::text( '' ) ) ) );
	}

	public function test_a_field_left_blank_is_off(): void {
		$metadata = self::extract(
			array(
				'Slug'      => self::text( 'my-page' ),
				'SEO Title' => self::text( 'For search' ),
			),
			array(
				'slug'      => '',
				'seo_title' => '',
			)
		);
		self::assertArrayNotHasKey( 'slug', $metadata );
		self::assertArrayNotHasKey( 'seo', $metadata );
	}

	public function test_the_author_is_named_by_email_first(): void {
		$person = array(
			'name'   => 'Somebody',
			'person' => array( 'email' => 'somebody@example.test' ),
		);
		$people = array(
			'type'   => 'people',
			'people' => array( $person, array( 'name' => 'Second' ) ),
		);
		self::assertSame( array( 'somebody@example.test', 'Somebody' ), self::extract( array( 'Author' => $people ) )['author'] );
		self::assertSame( array( 'Editor' ), self::extract( array( 'Author' => self::text( 'Editor' ) ) )['author'] );
		$creator = array(
			'type'       => 'created_by',
			'created_by' => $person,
		);
		self::assertSame( array( 'somebody@example.test', 'Somebody' ), self::extract( array( 'Writer' => $creator ), array( 'author' => 'Writer' ) )['author'] );
	}

	public function test_the_database_decides_only_without_a_property(): void {
		$defaults = array(
			'post_type'   => 'page',
			'post_status' => 'publish',
		);
		$metadata = self::extract( array(), array(), array(), $defaults );
		self::assertSame( array( 'page', 'publish' ), array( $metadata['post_type'], $metadata['status'] ) );

		$properties = array(
			'Type'   => self::text( 'post' ),
			'Status' => self::text( 'Draft' ),
		);
		$metadata   = self::extract( $properties, array(), array(), $defaults );
		self::assertSame( array( 'post', 'draft' ), array( $metadata['post_type'], $metadata['status'] ) );
	}

	/** Notion gives up on formulas and rollups that depend on too many pages. */
	public function test_values_that_notion_cannot_provide_change_nothing(): void {
		$formula    = array(
			'type'    => 'formula',
			'formula' => array(
				'type'        => 'unsupported',
				'unsupported' => array(),
			),
		);
		$rollup     = array(
			'type'   => 'rollup',
			'rollup' => array(
				'type'  => 'array',
				'array' => array( $formula ),
			),
		);
		$properties = array(
			'Excerpt' => $rollup,
			'Price'   => $formula,
			'Status'  => self::text( 'Published' ),
			'Tags'    => $formula,
		);
		$custom     = array(
			array(
				'notion_property' => 'Price',
				'wp_field'        => 'price',
				'field_type'      => 'number',
			),
		);
		$metadata   = self::extract( $properties, array(), $custom );
		self::assertSame( array( 'status' ), $metadata['managed'] );
		self::assertSame( array( 'publish', array() ), array( $metadata['status'], $metadata['custom_fields'] ) );

		foreach ( array( 'Status', 'Password' ) as $name ) {
			$metadata = self::extract( array( $name => $formula ) + $properties, array(), array(), array( 'post_status' => 'publish' ) );
			self::assertSame( array( array(), 'draft' ), array( $metadata['managed'], $metadata['status'] ), "$name is unknown" );
		}
	}

	public function test_custom_fields_are_sorted_by_where_they_are_stored(): void {
		$field      = static fn( string $property, string $name, string $type ): array => array(
			'notion_property' => $property,
			'wp_field'        => $name,
			'field_type'      => $type,
		);
		$properties = array(
			'Price'  => array(
				'type'   => 'number',
				'number' => 12.5,
			),
			'Photo'  => self::file( 'photo.png', 'https://files.example/photo.png' ),
			'Topics' => array(
				'type'         => 'multi_select',
				'multi_select' => array( array( 'name' => 'Tea' ), array( 'name' => 'Coffee' ) ),
			),
		);
		$metadata   = self::extract(
			$properties,
			array(),
			array(
				$field( 'Price', 'price', 'number' ),
				$field( 'Photo', 'photo', 'file' ),
				$field( 'Topics', 'topic', 'taxonomy' ),
				$field( 'Missing', 'missing', 'text' ),
			)
		);
		self::assertSame( array( 'price' ), array_keys( $metadata['custom_fields'] ) );
		self::assertSame( '12.5', (string) $metadata['custom_fields']['price'] );
		self::assertSame( array( 'photo' => 'https://files.example/photo.png' ), $metadata['custom_files'] );
		self::assertSame( array( 'topic' => array( 'Tea', 'Coffee' ) ), $metadata['taxonomies'] );
	}

	public function test_groups_are_not_authors(): void {
		$people = static fn( array ...$entries ): array => array(
			'Author' => array(
				'type'   => 'people',
				'people' => $entries,
			),
		);
		$group  = array(
			'object' => 'group',
			'name'   => 'Editors',
		);
		$person = array(
			'object' => 'user',
			'name'   => 'Ann',
			'person' => array( 'email' => 'ann@example.test' ),
		);
		self::assertSame( array( 'ann@example.test', 'Ann' ), self::extract( $people( $group, $person ) )['author'] );
		self::assertSame( array( 'Editors' ), self::extract( $people( $group ) )['author'] );
	}

	public function test_switches_need_a_checkbox(): void {
		$metadata = self::extract(
			array(
				'置顶'       => array(
					'type'     => 'checkbox',
					'checkbox' => false,
				),
				'Comments' => self::text( 'yes' ),
			)
		);
		self::assertFalse( $metadata['sticky'] );
		self::assertArrayNotHasKey( 'comments', $metadata );
		self::assertContains( 'sticky', $metadata['managed'] );
		self::assertNotContains( 'comments', $metadata['managed'] );
	}

	public function test_nameless_people_fall_back_to_email(): void {
		$property = array(
			'type'   => 'people',
			'people' => array(
				array(
					'object' => 'user',
					'name'   => null,
					'person' => array( 'email' => 'writer@example.test' ),
				),
				array(
					'object' => 'user',
					'name'   => 'Frank',
					'person' => array( 'email' => 'frank@example.test' ),
				),
			),
		);
		self::assertSame( 'writer@example.test, Frank', \Foldship\Services\Property_Formatter::to_text( $property ) );
	}

	public function test_tables_are_sorted_by_value_where_the_text_would_mislead(): void {
		$day     = static fn( string $start ): array => array(
			'type' => 'date',
			'date' => array( 'start' => $start ),
		);
		$options = array( 'select' => array( 'options' => array( array( 'name' => 'Low' ), array( 'name' => 'High' ) ) ) );
		$this->assertLessThan( \Foldship\Services\Property_Formatter::sort_value( $day( '2026-01-02' ) ), \Foldship\Services\Property_Formatter::sort_value( $day( '2025-12-31' ) ) );
		$this->assertSame(
			1,
			\Foldship\Services\Property_Formatter::sort_value(
				array(
					'type'   => 'select',
					'select' => array( 'name' => 'High' ),
				),
				$options
			)
		);
		$this->assertSame(
			2.5,
			\Foldship\Services\Property_Formatter::sort_value(
				array(
					'type'    => 'formula',
					'formula' => array(
						'type'   => 'number',
						'number' => 2.5,
					),
				)
			)
		);
		$this->assertNull(
			\Foldship\Services\Property_Formatter::sort_value(
				array(
					'type' => 'date',
					'date' => null,
				)
			)
		);
	}
}
