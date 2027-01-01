<?php
/**
 * Content becomes blocks of the block editor, or HTML without any block comments.
 *
 */

use Foldship\Services\Content_Converter;

class ContentConverterTest extends \PHPUnit\Framework\TestCase {

	/**
	 * A stand-in for the Notion API.
	 *
	 * @return \Foldship\Services\API
	 */
	private function make_api_mock() {
		return $this->getMockBuilder( \Foldship\Services\API::class )
			->disableOriginalConstructor()
			->getMock();
	}

	/**
	 * Plain text as Notion sends it.
	 */
	private function rich_text( string $text ): array {
		return array(
			array(
				'type'        => 'text',
				'plain_text'  => $text,
				'annotations' => array(),
				'href'        => null,
			),
		);
	}

	/**
	 * Convert blocks in the given format.
	 */
	private function convert( array $blocks, string $output_format ): string {
		$GLOBALS['__wp_options']['foldship_options'] = array( 'output_format' => $output_format );
		$api = $this->make_api_mock();
		return Content_Converter::convert_blocks_to_html( $blocks, $api, null );
	}

	/** An article about HTML shows what was written, not the characters it stands for. */
	public function test_entities_in_the_text_stay_as_written(): void {
		$text   = $this->rich_text( 'Use &lt; and &amp;nbsp; for <b>' );
		$blocks = array(
			array(
				'id'        => 'b1',
				'type'      => 'paragraph',
				'paragraph' => array( 'rich_text' => $text ),
			),
			array(
				'id'   => 'b2',
				'type' => 'code',
				'code' => array(
					'rich_text' => $text,
					'language'  => 'html',
				),
			),
		);
		$this->assertSame( 2, substr_count( $this->convert( $blocks, 'classic' ), 'Use &amp;lt; and &amp;amp;nbsp; for &lt;b&gt;' ) );
	}

	/**
	 * HTML has no block comments.
	 */
	public function test_classic_paragraph_has_no_gutenberg_comments(): void {
		$blocks = array(
			array(
				'id'        => 'b1',
				'type'      => 'paragraph',
				'paragraph' => array( 'rich_text' => $this->rich_text( 'Hello' ) ),
			),
		);

		$html = $this->convert( $blocks, 'classic' );

		$this->assertStringContainsString( 'Hello</p>', $html );
		$this->assertStringNotContainsString( '<!-- wp:', $html );
	}

	/**
	 * A paragraph is a block.
	 */
	public function test_gutenberg_paragraph_is_wrapped(): void {
		$blocks = array(
			array(
				'id'        => 'b1',
				'type'      => 'paragraph',
				'paragraph' => array( 'rich_text' => $this->rich_text( 'Hello' ) ),
			),
		);

		$html = $this->convert( $blocks, 'gutenberg' );

		$this->assertStringContainsString( '<!-- wp:paragraph -->', $html );
		$this->assertStringContainsString( '<!-- /wp:paragraph -->', $html );
		$this->assertStringContainsString( '<p id="notion-block-b1" class="notion-block notion-paragraph">Hello</p>', $html );
	}

	/**
	 * A heading names its level.
	 */
	public function test_gutenberg_heading_carries_level(): void {
		$blocks = array(
			array(
				'id'        => 'b2',
				'type'      => 'heading_2',
				'heading_2' => array( 'rich_text' => $this->rich_text( 'Title' ) ),
			),
		);

		$html = $this->convert( $blocks, 'gutenberg' );

		$this->assertStringContainsString( '<!-- wp:heading {"level":2} -->', $html );
		$this->assertStringContainsString( '<h2 id="notion-block-b2" class="notion-block notion-heading_2 notion-block-b2">Title</h2>', $html );
	}

	/**
	 * A list and its items are blocks.
	 */
	public function test_gutenberg_bulleted_list_is_wrapped(): void {
		$blocks = array(
			array(
				'id'                 => 'b3',
				'type'               => 'bulleted_list_item',
				'bulleted_list_item' => array( 'rich_text' => $this->rich_text( 'Item' ) ),
			),
		);

		$html = $this->convert( $blocks, 'gutenberg' );

		$this->assertStringContainsString( '<!-- wp:list -->', $html );
		$this->assertStringContainsString( '<!-- /wp:list -->', $html );
		$this->assertStringContainsString( '<!-- wp:list-item -->', $html );
		$this->assertStringContainsString( '<!-- /wp:list-item -->', $html );
		$this->assertStringContainsString( 'Item</li>', $html );
	}

	/**
	 * A list in HTML has no block comments.
	 */
	public function test_classic_list_has_no_gutenberg_comments(): void {
		$blocks = array(
			array(
				'id'                 => 'b3',
				'type'               => 'bulleted_list_item',
				'bulleted_list_item' => array( 'rich_text' => $this->rich_text( 'Item' ) ),
			),
		);

		$html = $this->convert( $blocks, 'classic' );

		$this->assertStringContainsString( '<ul>', $html );
		$this->assertStringContainsString( 'Item</li>', $html );
		$this->assertStringNotContainsString( '<!-- wp:', $html );
	}

	public function test_external_file_pdf_audio_and_video_blocks_preserve_metadata(): void {
		$blocks = array(
			array(
				'id'   => 'file-1',
				'type' => 'file',
				'file' => array(
					'type'     => 'external',
					'external' => array( 'url' => 'https://downloads.example/manual.pdf' ),
					'name'     => 'Manual.pdf',
					'caption'  => $this->rich_text( 'File caption' ),
				),
			),
			array(
				'id'   => 'pdf-1',
				'type' => 'pdf',
				'pdf'  => array(
					'type'     => 'external',
					'external' => array( 'url' => 'https://downloads.example/document.pdf' ),
					'caption'  => $this->rich_text( 'PDF caption' ),
				),
			),
			array(
				'id'    => 'audio-1',
				'type'  => 'audio',
				'audio' => array(
					'type'     => 'external',
					'external' => array( 'url' => 'https://media.example/audio.mp3' ),
					'caption'  => $this->rich_text( 'Audio caption' ),
				),
			),
			array(
				'id'    => 'video-1',
				'type'  => 'video',
				'video' => array(
					'type'     => 'external',
					'external' => array( 'url' => 'https://media.example/video.mp4' ),
					'caption'  => $this->rich_text( 'Video caption' ),
				),
			),
		);

		$html = $this->convert( $blocks, 'classic' );

		$this->assertStringContainsString( 'Manual.pdf', $html );
		$this->assertStringContainsString( 'File caption', $html );
		$this->assertStringContainsString( 'notion-pdf-fallback', $html );
		$this->assertStringNotContainsString( 'application/pdf', $html );
		$this->assertStringContainsString( '<audio controls preload="metadata"', $html );
		$this->assertStringContainsString( 'Audio caption', $html );
		$this->assertStringContainsString( '<video controls>', $html );
		$this->assertStringContainsString( 'Video caption', $html );
	}

	public function test_video_platform_detection_does_not_trust_suffix_confusion(): void {
		$blocks = array(
			array(
				'id'    => 'video-host-check',
				'type'  => 'video',
				'video' => array(
					'type'     => 'external',
					'external' => array( 'url' => 'https://youtube.com.attacker.example/watch?v=dQw4w9WgXcQ' ),
				),
			),
		);

		$html = $this->convert( $blocks, 'classic' );

		$this->assertStringContainsString( 'notion-embed-card', $html );
		$this->assertStringContainsString( 'href="https://youtube.com.attacker.example/watch?v=dQw4w9WgXcQ"', $html );
		$this->assertStringNotContainsString( '<iframe', $html );
	}

	public function test_embed_platform_detection_does_not_trust_suffix_confusion(): void {
		$blocks = array(
			array(
				'id'    => 'embed-host-check',
				'type'  => 'embed',
				'embed' => array(
					'url' => 'https://youtube.com.attacker.example/watch?v=dQw4w9WgXcQ',
				),
			),
		);

		$html = $this->convert( $blocks, 'classic' );

		$this->assertStringContainsString( 'id="notion-block-embed-host-check"', $html );
		$this->assertStringContainsString( 'class="notion-embed notion-block notion-embed"', $html );
		$this->assertStringContainsString( 'notion-embed-fallback', $html );
		$this->assertStringContainsString( 'href="https://youtube.com.attacker.example/watch?v=dQw4w9WgXcQ"', $html );
		$this->assertStringNotContainsString( '<iframe', $html );
		$this->assertStringNotContainsString( 'youtube.com/embed/', $html );
	}

	/** @return array<int, array<string, mixed>> */
	private function tab( array $icon ): array {
		$paragraph = array(
			'id'        => 't1',
			'type'      => 'paragraph',
			'paragraph' => array(
				'rich_text' => $this->rich_text( 'First tab' ),
				'icon'      => $icon,
			),
		);
		return array(
			array(
				'id'       => 't',
				'type'     => 'tab',
				'tab'      => array(),
				'children' => array( $paragraph ),
			),
		);
	}

	public function test_icons_of_every_kind_are_shown(): void {
		$title = '<div class="notion-tab-title"><span class="notion-icon">%s</span>First tab</div>';
		foreach ( array(
			'📚' => array(
				'type'  => 'emoji',
				'emoji' => '📚',
			),
			'<img class="notion-emoji" src="https://www.notion.so/icons/thought-dialogue_blue.svg" alt="">' => array(
				'type' => 'icon',
				'icon' => array(
					'name'  => 'thought-dialogue',
					'color' => 'blue',
				),
			),
			'<img class="notion-emoji" src="https://icons.example/a.png" alt="">' => array(
				'type'     => 'external',
				'external' => array( 'url' => 'https://icons.example/a.png' ),
			),
		) as $html => $icon ) {
			$this->assertStringContainsString( sprintf( $title, $html ), $this->convert( $this->tab( $icon ), 'classic' ) );
		}
	}

	public function test_a_mentioned_website_shows_its_title(): void {
		$mention = array(
			'type'        => 'mention',
			'plain_text'  => 'https://site.example/a',
			'href'        => null,
			'annotations' => array(),
			'mention'     => array(
				'type'         => 'link_mention',
				'link_mention' => array(
					'href'  => 'https://site.example/a',
					'title' => 'A <site>',
				),
			),
		);
		$html    = $this->convert(
			array(
				array(
					'id'        => 'p',
					'type'      => 'paragraph',
					'paragraph' => array( 'rich_text' => array( $mention ) ),
				),
			),
			'classic'
		);

		$this->assertStringContainsString( '<a href="https://site.example/a" target="_blank" rel="noopener noreferrer">A &lt;site&gt;</a>', $html );
	}
}
