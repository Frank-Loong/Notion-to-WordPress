<?php
declare(strict_types=1);

namespace Foldship\Services;

use Foldship\Core\Logger;
use Foldship\Core\Security;
use Foldship\Core\Settings;
use Foldship\Core\Text_Processor;
use Throwable;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Renders the block tree of a Notion page as HTML.
 *
 * The tree must be complete (see API::get_page_content); rendering only requests
 * embedded databases and the titles of linked pages.
 */
class Content_Converter {

	/** List block types and the wrapper their consecutive items share. */
	private const LISTS = array(
		'bulleted_list_item' => 'ul',
		'numbered_list_item' => 'ol',
		'to_do'              => 'ul',
	);

	private const LIST_FORMATS = array(
		'letters' => 'a',
		'roman'   => 'i',
	);

	private API $api;
	/** Whether the output has block editor markup. */
	private bool $gutenberg;
	/** @var array<int, array{level: int, id: string, html: string}> */
	private array $headings = array();

	private function __construct( API $api, bool $gutenberg ) {
		$this->api       = $api;
		$this->gutenberg = $gutenberg;
	}

	/** @param array<int, array<string, mixed>> $blocks */
	public static function convert_blocks_to_html( array $blocks, API $notion_api, ?string $output_format = null ): string {
		$output_format     ??= Settings::get( 'output_format' );
		$converter           = new self( $notion_api, 'gutenberg' === $output_format );
		$converter->headings = self::collect_headings( $blocks );
		return $converter->render_blocks( $blocks );
	}

	/**
	 * Images, files and linked websites of a page, so they can be loaded together.
	 *
	 * @param array<int, array<string, mixed>> $blocks
	 * @return array{files: array<int, array{url: string, name: string, alt: string, kind: string}>, links: array<int, string>}
	 */
	public static function collect_resources( array $blocks ): array {
		$files = array();
		$links = array();
		foreach ( $blocks as $block ) {
			$type = $block['type'] ?? '';
			$data = $block[ $type ] ?? array();
			if ( in_array( $type, array( 'image', 'video', 'audio', 'file', 'pdf' ), true ) ) {
				list( $url ) = self::media_source( $data );
				if ( '' !== $url ) {
					$files[] = self::resource( $url, (string) ( $data['name'] ?? '' ), Text_Processor::get_text_from_rich_text( $data['caption'] ?? array() ), $type );
				}
			} elseif ( 'embed' === $type && Attachment_Processor::is_notion_temp_url( (string) ( $data['url'] ?? '' ) ) ) {
				$kind  = self::embedded_kind( $data['url'] );
				$files = 'html' === $kind ? $files : array( ...$files, self::resource( $data['url'], '', '', $kind ) );
			} elseif ( in_array( $type, array( 'bookmark', 'link_preview' ), true ) && ! empty( $data['url'] ) && ! Text_Processor::is_workspace_link( $data['url'] ) ) {
				$links[] = $data['url'];
			}
			$nested = self::collect_resources( $block['children'] ?? array() );
			$files  = array_merge( $files, $nested['files'] );
			$links  = array_merge( $links, $nested['links'] );
		}
		return array(
			'files' => $files,
			'links' => $links,
		);
	}

	/**
	 * IDs of the blocks a link can lead to. A child page has an address of its own.
	 *
	 * @param array<int, array<string, mixed>> $blocks
	 * @return array<int, string>
	 */
	public static function anchors( array $blocks ): array {
		$ids = array();
		foreach ( $blocks as $block ) {
			if ( 'child_page' !== $block['type'] ) {
				$ids[] = (string) $block['id'];
			}
			array_push( $ids, ...self::anchors( $block['children'] ?? array() ) );
		}
		return $ids;
	}

	/** @return array{url: string, name: string, alt: string, kind: string} */
	private static function resource( string $url, string $name, string $alt, string $kind ): array {
		return array(
			'url'  => $url,
			'name' => $name,
			'alt'  => $alt,
			'kind' => $kind,
		);
	}

	/**
	 * @param array<int, array<string, mixed>> $blocks
	 * @return array<int, array{level: int, id: string, html: string}>
	 */
	private static function collect_headings( array $blocks ): array {
		$headings = array();
		foreach ( $blocks as $block ) {
			if ( preg_match( '/^heading_([1-6])$/', $block['type'] ?? '', $match ) ) {
				$text = Text_Processor::get_text_from_rich_text( $block[ $block['type'] ]['rich_text'] ?? array() );
				if ( '' !== trim( $text ) ) {
					$headings[] = array(
						'level' => (int) $match[1],
						'id'    => $block['id'],
						'html'  => esc_html( $text ),
					);
				}
			}
			$headings = array_merge( $headings, self::collect_headings( $block['children'] ?? array() ) );
		}
		return $headings;
	}

	/** @param array<int, array<string, mixed>> $blocks */
	private function render_blocks( array $blocks ): string {
		$html = '';
		$open = '';
		foreach ( $blocks as $block ) {
			$type = $block['type'] ?? '';
			$list = isset( self::LISTS[ $type ] ) ? $type : '';
			if ( $open !== $list ) {
				$html .= '' === $open ? '' : $this->close_list( $open );
				$html .= '' === $list ? '' : $this->open_list( $list, $block[ $list ] );
				$open  = $list;
			}
			$html .= $this->render_block( $block );
		}
		return $html . ( '' === $open ? '' : $this->close_list( $open ) );
	}

	/** @param array<string, mixed> $data */
	private function open_list( string $type, array $data ): string {
		$attributes = 'to_do' === $type ? ' class="notion-to-do-list"' : '';
		$settings   = array();
		if ( 'numbered_list_item' === $type ) {
			$settings = array( 'ordered' => true );
			$start    = (int) ( $data['list_start_index'] ?? 1 );
			$format   = self::LIST_FORMATS[ $data['list_format'] ?? '' ] ?? '';
			if ( 1 !== $start ) {
				$attributes       .= ' start="' . $start . '"';
				$settings['start'] = $start;
			}
			if ( '' !== $format ) {
				$attributes      .= ' type="' . $format . '"';
				$settings['type'] = $format;
			}
		}
		return ( $this->gutenberg ? self::block_comment( 'list', $settings ) : '' ) . '<' . self::LISTS[ $type ] . $attributes . '>';
	}

	private function close_list( string $type ): string {
		return '</' . self::LISTS[ $type ] . '>' . ( $this->gutenberg ? '<!-- /wp:list -->' : '' );
	}

	/** @param array<string, mixed> $block */
	private function render_block( array $block ): string {
		$type   = (string) $block['type'];
		$method = 'block_' . $type;
		if ( ! method_exists( $this, $method ) ) {
			return '<!-- Unsupported block: ' . esc_html( $type ) . ' -->';
		}
		try {
			$html = $this->$method( $block[ $type ] ?? array(), $block );
		} catch ( API_Exception $error ) {
			// Incomplete data: keep the published version and try again later.
			throw $error;
		} catch ( Throwable $error ) {
			Logger::error_log( sprintf( 'A block could not be converted [%s %s]: %s', $type, $block['id'] ?? '', $error->getMessage() ), 'Block Converter' );
			return '<!-- Failed block: ' . esc_html( $type ) . ' -->';
		}
		if ( '' === $html ) {
			return '';
		}

		$classes = 'notion-block notion-' . $type;
		$color   = (string) ( $block[ $type ]['color'] ?? 'default' );
		if ( 'default' !== $color ) {
			$classes .= ' notion-color-' . $color;
		}
		$id = 'notion-block-' . $block['id'];
		if ( str_starts_with( $type, 'heading_' ) ) {
			// Themes give headings other IDs for a table of contents. The script of the page finds them by this class.
			$classes .= ' ' . $id;
		}
		return $this->add_block_markup( self::add_attributes( $html, $id, $classes ), $type, $block );
	}

	/** Add the anchor and classes to the outermost tag. */
	private static function add_attributes( string $html, string $id, string $classes ): string {
		return preg_replace_callback(
			'/^<([a-z][a-z0-9]*)((?:\s[^>]*)?)>/',
			static function ( array $tag ) use ( $id, $classes ): string {
				$attributes = preg_replace( '/ class="([^"]*)"/', ' class="$1 ' . esc_attr( $classes ) . '"', $tag[2], 1, $replaced );
				return '<' . $tag[1] . ' id="' . esc_attr( $id ) . '"' . ( $replaced ? '' : ' class="' . esc_attr( $classes ) . '"' ) . $attributes . '>';
			},
			$html,
			1
		) ?? $html;
	}

	/**
	 * Name the editor's block for this content. It must be exactly what the editor itself would save;
	 * everything it has no equal for is an HTML block.
	 *
	 * @param array<string, mixed> $block
	 */
	private function add_block_markup( string $html, string $type, array $block ): string {
		if ( ! $this->gutenberg ) {
			return $html;
		}
		$name     = 'html';
		$settings = array();
		if ( preg_match( '/^heading_(\d)$/', $type, $match ) && empty( $block['children'] ) ) {
			$name     = 'heading';
			$settings = array( 'level' => (int) $match[1] );
		} elseif ( isset( self::LISTS[ $type ] ) ) {
			$name = 'list-item';
			$item = \WP_Block_Type_Registry::get_instance()->get_registered( 'core/list-item' );
			if ( null === $item || ! block_has_support( $item, array( 'anchor' ) ) ) {
				// Before WordPress 6.7. The script of the page finds it by this class.
				$html = (string) preg_replace( '/^<li id="([^"]*)" class="/', '<li class="$1 ', $html );
			}
		} elseif ( 'divider' === $type ) {
			$name = 'separator';
		} elseif ( 'quote' === $type || ( 'paragraph' === $type && empty( $block['children'] ) ) ) {
			$name = $type;
		} elseif ( 'image' === $type ) {
			$name = 'image';
			if ( preg_match( '/ class="wp-image-(\d+)"/', $html, $match ) ) {
				$settings = array(
					'id'       => (int) $match[1],
					'sizeSlug' => 'large',
				);
			}
		}
		return self::block_comment( $name, $settings ) . "\n{$html}\n<!-- /wp:{$name} -->";
	}

	/** @param array<string, mixed> $settings */
	private static function block_comment( string $name, array $settings = array() ): string {
		return "<!-- wp:{$name} " . ( $settings ? wp_json_encode( $settings ) . ' ' : '' ) . '-->';
	}

	/**
	 * Children inside another block. They only carry block editor markup where the editor supports nesting.
	 *
	 * @param array<string, mixed> $block
	 */
	private function children( array $block, bool $nested_blocks = false ): string {
		$children = $block['children'] ?? array();
		if ( ! $children ) {
			return '';
		}
		$gutenberg       = $this->gutenberg;
		$this->gutenberg = $gutenberg && $nested_blocks;
		try {
			return $this->render_blocks( $children );
		} finally {
			$this->gutenberg = $gutenberg;
		}
	}

	/** @param array<int, array<string, mixed>>|null $rich_text */
	private static function text( ?array $rich_text ): string {
		return Text_Processor::extract_rich_text_complete( $rich_text ?? array() );
	}

	/** @param array<string, mixed> $data */
	private static function caption( array $data ): string {
		$caption = self::text( $data['caption'] ?? array() );
		return '' === $caption ? '' : '<div class="notion-caption">' . $caption . '</div>';
	}

	// ==================== Text ====================

	private function block_paragraph( array $data, array $block ): string {
		$text     = self::text( $data['rich_text'] ?? array() );
		$children = $this->children( $block );
		return '<p>' . ( '' === $text ? '&nbsp;' : $text ) . '</p>' . ( '' === $children ? '' : '<div class="notion-indent">' . $children . '</div>' );
	}

	private function heading( array $data, array $block, int $level ): string {
		$heading = "<h{$level}>" . self::text( $data['rich_text'] ?? array() ) . "</h{$level}>";
		return empty( $block['children'] ) ? $heading : '<details class="notion-toggle"><summary>' . $heading . '</summary>' . $this->children( $block ) . '</details>';
	}

	private function block_heading_1( array $data, array $block ): string {
		return $this->heading( $data, $block, 1 );
	}

	private function block_heading_2( array $data, array $block ): string {
		return $this->heading( $data, $block, 2 );
	}

	private function block_heading_3( array $data, array $block ): string {
		return $this->heading( $data, $block, 3 );
	}

	private function block_heading_4( array $data, array $block ): string {
		return $this->heading( $data, $block, 4 );
	}

	private function block_bulleted_list_item( array $data, array $block ): string {
		return '<li>' . self::text( $data['rich_text'] ?? array() ) . $this->children( $block, true ) . '</li>';
	}

	private function block_numbered_list_item( array $data, array $block ): string {
		return $this->block_bulleted_list_item( $data, $block );
	}

	private function block_to_do( array $data, array $block ): string {
		return '<li><label><input type="checkbox"' . ( empty( $data['checked'] ) ? '' : ' checked' ) . ' disabled><span class="notion-to-do-text">' . self::text( $data['rich_text'] ?? array() ) . '</span></label>' . $this->children( $block, true ) . '</li>';
	}

	private function block_toggle( array $data, array $block ): string {
		return '<details class="notion-toggle"><summary>' . self::text( $data['rich_text'] ?? array() ) . '</summary>' . $this->children( $block ) . '</details>';
	}

	private function block_quote( array $data, array $block ): string {
		$text = '<p>' . self::text( $data['rich_text'] ?? array() ) . '</p>';
		return ( $this->gutenberg ? '<blockquote class="wp-block-quote">' . self::block_comment( 'paragraph' ) . $text . '<!-- /wp:paragraph -->' : '<blockquote>' . $text )
			. $this->children( $block, true ) . '</blockquote>';
	}

	private function block_callout( array $data, array $block ): string {
		$icon = self::icon( $data['icon'] ?? null );
		$text = self::text( $data['rich_text'] ?? array() );
		return '<div class="notion-callout">' . ( '' === $icon ? '' : '<span class="notion-callout-icon">' . $icon . '</span>' )
			. '<div class="notion-callout-content">' . ( '' === $text ? '' : '<p>' . $text . '</p>' ) . $this->children( $block ) . '</div></div>';
	}

	private function block_code( array $data ): string {
		$language = strtolower( (string) ( $data['language'] ?? 'text' ) );
		$code     = Text_Processor::get_text_from_rich_text( $data['rich_text'] ?? array() );
		if ( 'mermaid' === $language ) {
			// Notion's typography turns "-->" into a dash plus ">".
			$code = str_replace( array( '–>', '—>' ), '-->', trim( $code ) );
			return '<pre class="mermaid" data-original-code="' . esc_attr( $code ) . '">' . esc_html( $code ) . '</pre>' . self::caption( $data );
		}
		// Code is shown, not run: keep WordPress from expanding shortcodes, and videos on a line of their own.
		$code = str_replace( '[', '&#91;', esc_html( $code ) );
		$code = preg_replace( '~^(\s*https?:)//(?=\S+\s*$)~im', '$1&#47;&#47;', $code ) ?? $code;
		return '<pre><code class="language-' . esc_attr( str_replace( array( ' ', '#', '+' ), array( '-', 'sharp', 'p' ), $language ) ) . '">' . $code . '</code></pre>' . self::caption( $data );
	}

	private function block_equation( array $data ): string {
		return Text_Processor::process_math_expression( (string) ( $data['expression'] ?? '' ), 'block' );
	}

	private function block_divider(): string {
		return $this->gutenberg ? '<hr class="wp-block-separator has-alpha-channel-opacity">' : '<hr>';
	}

	// ==================== Layout ====================

	private function block_table( array $data, array $block ): string {
		$column_header = ! empty( $data['has_column_header'] );
		$row_header    = ! empty( $data['has_row_header'] );
		$merged        = array();
		$covered       = array();
		foreach ( $data['merged_cells'] ?? array() as $area ) {
			$merged[ $area['row_index'] ][ $area['column_index'] ] = $area;
			for ( $row = $area['row_index']; $row < $area['row_index'] + $area['row_span']; $row++ ) {
				for ( $column = $area['column_index']; $column < $area['column_index'] + $area['column_span']; $column++ ) {
					$covered[ $row ][ $column ] = true;
				}
			}
		}
		$rows = array();
		foreach ( $block['children'] ?? array() as $index => $row ) {
			$cells = '';
			foreach ( $row['table_row']['cells'] ?? array() as $column => $cell ) {
				$area = $merged[ $index ][ $column ] ?? null;
				if ( null === $area && isset( $covered[ $index ][ $column ] ) ) {
					continue;
				}
				$spans   = null === $area ? '' : ( $area['row_span'] > 1 ? ' rowspan="' . (int) $area['row_span'] . '"' : '' ) . ( $area['column_span'] > 1 ? ' colspan="' . (int) $area['column_span'] . '"' : '' );
				$is_head = $column_header && 0 === $index;
				$tag     = $is_head || ( $row_header && 0 === $column ) ? 'th' : 'td';
				$cells  .= '<' . $tag . ( 'td' === $tag ? '' : ' scope="' . ( $is_head ? 'col' : 'row' ) . '"' ) . $spans . '>' . self::text( $cell ) . '</' . $tag . '>';
			}
			$rows[] = '<tr id="notion-block-' . esc_attr( (string) ( $row['id'] ?? '' ) ) . '">' . $cells . '</tr>';
		}
		if ( ! $rows ) {
			return '';
		}
		// A cell cannot reach from the head into the body.
		$has_head = $column_header && 1 >= max( array_merge( array( 1 ), array_column( $merged[0] ?? array(), 'row_span' ) ) );
		$head     = $has_head ? '<thead>' . array_shift( $rows ) . '</thead>' : '';
		return '<div class="notion-table-wrap"><table class="notion-table">' . $head . ( $rows ? '<tbody>' . implode( '', $rows ) . '</tbody>' : '' ) . '</table></div>';
	}

	private function block_column_list( array $data, array $block ): string {
		return '<div class="notion-column-list">' . $this->children( $block ) . '</div>';
	}

	private function block_column( array $data, array $block ): string {
		return '<div class="notion-column" style="flex-grow: ' . round( 100 * (float) ( $data['width_ratio'] ?? 1 ) ) . '">' . $this->children( $block ) . '</div>';
	}

	private function block_synced_block( array $data, array $block ): string {
		$children = $this->children( $block );
		return '' === $children ? '' : '<div>' . $children . '</div>';
	}

	private function block_template( array $data, array $block ): string {
		return '<div class="notion-template"><div class="notion-template-label">' . self::text( $data['rich_text'] ?? array() ) . '</div>' . $this->children( $block ) . '</div>';
	}

	private function block_tab( array $data, array $block ): string {
		// Each child paragraph is one tab: its text is the title, its children are the content.
		$tabs = array();
		foreach ( $block['children'] ?? array() as $tab ) {
			$data   = $tab[ $tab['type'] ];
			$icon   = self::icon( $data['icon'] ?? null );
			$tabs[] = array(
				'id'      => 'notion-block-' . $tab['id'],
				'title'   => ( '' === $icon ? '' : '<span class="notion-icon">' . $icon . '</span>' ) . self::text( $data['rich_text'] ?? array() ),
				'content' => $this->children( $tab ),
			);
		}
		return $tabs ? self::tabs( $tabs ) : '';
	}

	/**
	 * Sections below each other. The script of the page turns them into tabs.
	 *
	 * @param array<int, array{title: string, content: string, id?: string}> $tabs Title and content are HTML.
	 */
	public static function tabs( array $tabs ): string {
		$html = '';
		foreach ( $tabs as $tab ) {
			$html .= '<section class="notion-panel"' . ( isset( $tab['id'] ) ? ' id="' . esc_attr( $tab['id'] ) . '"' : '' ) . '><div class="notion-tab-title">' . $tab['title'] . '</div>' . $tab['content'] . '</section>';
		}
		return '<div class="notion-tabs">' . $html . '</div>';
	}

	private function block_meeting_notes( array $data, array $block ): string {
		$title = self::text( $data['title'] ?? $data['rich_text'] ?? array() );
		return '<section class="notion-meeting-notes">' . ( '' === $title ? '' : '<h4 class="notion-meeting-notes-title">' . $title . '</h4>' ) . $this->children( $block ) . '</section>';
	}

	private function block_transcription( array $data, array $block ): string {
		return $this->block_meeting_notes( $data, $block );
	}

	/** Blocks made with a Worker only run inside of Notion. */
	private function block_custom_block(): string {
		return $this->block_unsupported( array( 'block_type' => 'custom_block' ) );
	}

	private function block_custom_page(): string {
		return $this->block_unsupported( array( 'block_type' => 'custom_page' ) );
	}

	private function block_unsupported( array $data ): string {
		$type = (string) ( $data['block_type'] ?? 'unknown' );
		Logger::info_log( sprintf( 'The Notion API does not provide this block, so it is left out: %s', $type ), 'Block Converter' );
		return '<div class="notion-unsupported" data-notion-block-type="' . esc_attr( $type ) . '"><!-- Unsupported Notion block: ' . esc_html( $type ) . ' --></div>';
	}

	// ==================== Navigation ====================

	private function block_table_of_contents(): string {
		$items = '';
		$first = $this->headings ? min( array_column( $this->headings, 'level' ) ) : 1;
		foreach ( $this->headings as $heading ) {
			$items .= '<li class="notion-toc-level-' . ( $heading['level'] - $first + 1 ) . '"><a href="#notion-block-' . esc_attr( $heading['id'] ) . '">' . $heading['html'] . '</a></li>';
		}
		return '<nav class="notion-table-of-contents" aria-label="' . esc_attr__( 'Table of contents', 'foldship' ) . '">' . ( '' === $items ? '' : '<ul>' . $items . '</ul>' ) . '</nav>';
	}

	private function block_breadcrumb(): string {
		// Filled in when the page is shown, because titles and addresses of parent pages may change.
		return '<nav class="notion-breadcrumb" aria-label="' . esc_attr__( 'Breadcrumbs', 'foldship' ) . '"></nav>';
	}

	private function block_child_page( array $data, array $block ): string {
		return '<div class="notion-child-page">' . Text_Processor::link( 'https://www.notion.so/' . Database_Config::normalize_hex_id( $block['id'] ), esc_html( (string) ( $data['title'] ?? '' ) ) ) . '</div>';
	}

	private function block_link_to_page( array $data ): string {
		$id = (string) ( $data['page_id'] ?? $data['database_id'] ?? '' );
		if ( '' === $id ) {
			return '';
		}
		$title = $this->linked_title( $id, ! isset( $data['page_id'] ) );
		return self::page_link( 'https://www.notion.so/' . Database_Config::normalize_hex_id( $id ), '' === $title ? __( 'View in Notion', 'foldship' ) : $title );
	}

	private static function page_link( string $url, string $title ): string {
		return '<div class="notion-link-to-page">' . Text_Processor::link( $url, esc_html( $title ) ) . '</div>';
	}

	/** Title of a page or database, or an empty string if it is not shared with the connection. */
	private function linked_title( string $id, bool $is_database = false ): string {
		$title = Text_Processor::get_linked_title( $id );
		if ( '' !== $title ) {
			return $title;
		}
		try {
			return $is_database
				? Text_Processor::get_text_from_rich_text( $this->api->get_database( $id )['title'] ?? array() )
				: self::page_title( $this->api->get_page( $id ) );
		} catch ( API_Exception $error ) {
			// 400: the ID belongs to something else, for example to a database instead of a page.
			if ( ! $error->is_inaccessible() && 400 !== $error->getCode() ) {
				throw $error;
			}
			return '';
		}
	}

	/** A linked website, or a page or database of the same workspace, which has no preview without signing in. */
	private function card( string $url ): string {
		$id    = Text_Processor::linked_page( $url );
		$title = '' === $id ? '' : Text_Processor::get_linked_title( $id );
		if ( '' !== $id && '' === $title && Text_Processor::is_workspace_link( $url ) ) {
			$title = $this->linked_title( $id, (bool) preg_match( '/[?&]v=/', $url ) );
		}
		return '' === $title ? Link_Preview::render( $url ) : self::page_link( $url, $title );
	}

	/** @param array<string, mixed> $page */
	private static function page_title( array $page ): string {
		foreach ( $page['properties'] ?? array() as $property ) {
			if ( isset( $property['title'] ) ) {
				return Text_Processor::get_text_from_rich_text( $property['title'] );
			}
		}
		return '';
	}

	private function block_child_database( array $data, array $block ): string {
		return Database_Renderer::render( $block['id'], (string) ( $data['title'] ?? '' ), $this->api );
	}

	// ==================== Media ====================

	/**
	 * @param array<string, mixed> $data
	 * @return array{0: string, 1: bool} Address and whether Notion hosts the file.
	 */
	private static function media_source( array $data ): array {
		$type = (string) ( $data['type'] ?? 'external' );
		$url  = $data[ $type ]['url'] ?? '';
		return array( is_string( $url ) ? $url : '', 'external' !== $type );
	}

	/**
	 * @param array<string, mixed>|null $icon
	 */
	public static function icon( ?array $icon ): string {
		if ( isset( $icon['emoji'] ) ) {
			return esc_html( $icon['emoji'] );
		}
		$url = $icon['external']['url'] ?? $icon['file']['url'] ?? $icon['custom_emoji']['url'] ?? '';
		if ( isset( $icon['icon']['name'] ) ) {
			$url = Attachment_Processor::ICONS . rawurlencode( $icon['icon']['name'] . '_' . ( $icon['icon']['color'] ?? 'gray' ) ) . '.svg';
		}
		return '' === $url ? '' : '<img class="notion-emoji" src="' . esc_url( Attachment_Processor::resolve_url( $url, '', '', 'image' ) ) . '" alt="">';
	}

	private function block_image( array $data ): string {
		list( $url ) = self::media_source( $data );
		if ( '' === $url ) {
			return '';
		}
		$alt        = Text_Processor::get_text_from_rich_text( $data['caption'] ?? array() );
		$attachment = Attachment_Processor::resolve_attachment( $url, '', $alt, 'image' );
		$source     = $attachment > 0 ? wp_get_attachment_image_src( $attachment, 'large' ) : false;
		$caption    = self::text( $data['caption'] ?? array() );
		$caption    = '' === $caption ? '' : '<figcaption class="wp-element-caption">' . $caption . '</figcaption>';
		if ( $source ) {
			// WordPress adds the dimensions, srcset and lazy loading when it sees the wp-image class.
			return '<figure class="wp-block-image size-large"><img src="' . esc_url( $source[0] ) . '" alt="' . esc_attr( $alt ) . '" class="wp-image-' . $attachment . '">' . $caption . '</figure>';
		}
		return '<figure class="wp-block-image"><img src="' . esc_url( Attachment_Processor::resolve_url( $url, '', $alt, 'image' ) ) . '" alt="' . esc_attr( $alt ) . '">' . $caption . '</figure>';
	}

	private function block_video( array $data ): string {
		list( $url, $hosted ) = self::media_source( $data );
		if ( '' === $url ) {
			return '';
		}
		$player = self::video_player( $url );
		if ( '' === $player ) {
			$path = (string) wp_parse_url( $url, PHP_URL_PATH );
			if ( ! $hosted && ! str_starts_with( (string) wp_check_filetype( $path, wp_get_mime_types() )['type'], 'video/' ) ) {
				return $this->block_embed( array( 'url' => $url ) + $data ); // The page of a video, not a file.
			}
			$url    = $hosted ? Attachment_Processor::resolve_url( $url, '', '', 'video' ) : $url;
			$player = '<video controls><source src="' . esc_url( $url ) . '">' . esc_html__( 'Your browser cannot play this video.', 'foldship' ) . '</video>';
		}
		return '<div class="notion-video">' . $player . self::caption( $data ) . '</div>';
	}

	private function block_audio( array $data ): string {
		list( $url, $hosted ) = self::media_source( $data );
		if ( '' === $url ) {
			return '';
		}
		$url = $hosted ? Attachment_Processor::resolve_url( $url, '', '', 'audio' ) : $url;
		return '<div class="notion-audio"><audio controls preload="metadata" src="' . esc_url( $url ) . '">' . esc_html__( 'Your browser cannot play this audio.', 'foldship' ) . '</audio>' . self::caption( $data ) . '</div>';
	}

	private function block_file( array $data ): string {
		list( $url, $hosted ) = self::media_source( $data );
		if ( '' === $url ) {
			return '';
		}
		$name = (string) ( $data['name'] ?? '' );
		$name = '' !== $name ? $name : rawurldecode( basename( (string) wp_parse_url( $url, PHP_URL_PATH ) ) );
		$url  = $hosted ? Attachment_Processor::resolve_url( $url, $name, '', 'file' ) : $url;
		return '<div class="notion-file"><a href="' . esc_url( $url ) . '" download><span class="notion-file-name">' . esc_html( '' !== $name ? $name : __( 'Download file', 'foldship' ) ) . '</span></a>' . self::caption( $data ) . '</div>';
	}

	private function block_pdf( array $data ): string {
		list( $url, $hosted ) = self::media_source( $data );
		if ( '' === $url ) {
			return '';
		}
		$name  = rawurldecode( basename( (string) wp_parse_url( $url, PHP_URL_PATH ) ) );
		$url   = $hosted ? Attachment_Processor::resolve_url( $url, $name, '', 'pdf' ) : $url;
		$frame = Security::is_iframe_url_allowed( $url )
			? '<iframe class="notion-pdf-frame" src="' . esc_url( $url ) . '" title="' . esc_attr( $name ) . '" loading="lazy"></iframe>'
			: '';
		return '<div class="notion-pdf">' . $frame . '<div class="notion-pdf-fallback"><a href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'View PDF document', 'foldship' ) . '</a></div>' . self::caption( $data ) . '</div>';
	}

	private function block_bookmark( array $data ): string {
		$url = (string) ( $data['url'] ?? '' );
		return '' === $url ? '' : '<div class="notion-bookmark">' . $this->card( $url ) . self::caption( $data ) . '</div>';
	}

	private function block_link_preview( array $data ): string {
		$url = (string) ( $data['url'] ?? '' );
		return '' === $url ? '' : '<div class="notion-link-preview">' . $this->card( $url ) . '</div>';
	}

	private function block_embed( array $data ): string {
		$url = (string) ( $data['url'] ?? '' );
		if ( '' === $url ) {
			return '';
		}
		if ( Attachment_Processor::is_notion_temp_url( $url ) ) {
			return $this->uploaded_embed( $url, $data );
		}
		$content = self::video_player( $url );
		if ( '' === $content && Security::is_iframe_url_allowed( $url ) && self::allows_framing( $url ) ) {
			$content = '<iframe src="' . esc_url( $url ) . '" title="' . esc_attr( (string) wp_parse_url( $url, PHP_URL_HOST ) ) . '" width="100%" height="500" loading="lazy" referrerpolicy="strict-origin-when-cross-origin"></iframe>';
		}
		if ( '' === $content && false !== wp_oembed_get( $url, array( 'discover' => false ) ) ) {
			// A website that WordPress knows. When it shows the page, it replaces an address on a line of its own.
			$content = "\n" . esc_html( $url ) . "\n";
		}
		return '<div class="notion-embed">' . ( '' === $content ? $this->card( $url ) : $content ) . self::caption( $data ) . '</div>';
	}

	/**
	 * A file dropped into an embed: HTML runs in a frame without access to this site, everything else appears like its own block.
	 *
	 * @param array<string, mixed> $data
	 */
	private function uploaded_embed( string $url, array $data ): string {
		$kind = self::embedded_kind( $url );
		if ( 'html' === $kind ) {
			$html = Attachment_Processor::read_html( $url );
			// Entities in the file stay entities. Filters that look for lines and shortcodes find neither.
			$source = str_replace( array( "\r", "\n", '[' ), array( '', '&#10;', '&#91;' ), htmlspecialchars( $html, ENT_QUOTES, 'UTF-8' ) );
			return '' === $html ? '' : '<div class="notion-embed notion-html"><iframe sandbox="allow-scripts allow-popups allow-forms" srcdoc="' . $source . '" title="' . esc_attr__( 'Embedded content', 'foldship' ) . '" width="100%" height="500" loading="lazy"></iframe>' . self::caption( $data ) . '</div>';
		}
		$file = array(
			'type' => 'file',
			'file' => array( 'url' => $url ),
		) + $data;
		return $this->{'block_' . $kind}( $file );
	}

	/** What an uploaded file is, by its extension. */
	private static function embedded_kind( string $url ): string {
		$extension = strtolower( pathinfo( (string) wp_parse_url( $url, PHP_URL_PATH ), PATHINFO_EXTENSION ) );
		if ( 'html' === $extension || 'htm' === $extension ) {
			return 'html';
		}
		$kind = 'pdf' === $extension ? 'pdf' : (string) wp_ext2type( $extension );
		return in_array( $kind, array( 'image', 'video', 'audio', 'pdf' ), true ) ? $kind : 'file';
	}

	/** Player of a known video platform, or an empty string. */
	private static function video_player( string $url ): string {
		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		$host = preg_replace( '/^(?:www|m)\./', '', $host );
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );
		$player = '';
		if ( 'youtu.be' === $host || 'youtube.com' === $host || 'youtube-nocookie.com' === $host ) {
			$id = is_string( $query['v'] ?? null ) ? $query['v'] : preg_replace( '#^/(?:embed/|shorts/|live/|v/)?#', '', $path );
			if ( preg_match( '/^[\w-]{11}$/', (string) $id ) ) {
				$start  = (int) ( is_string( $query['t'] ?? null ) ? $query['t'] : ( $query['start'] ?? 0 ) );
				$player = 'https://www.youtube.com/embed/' . $id . ( $start > 0 ? '?start=' . $start : '' );
			}
		} elseif ( 'vimeo.com' === $host || 'player.vimeo.com' === $host ) {
			if ( preg_match( '#/(\d+)(?:/([0-9a-f]+))?/?$#', $path, $match ) ) {
				$player = 'https://player.vimeo.com/video/' . $match[1] . ( isset( $match[2] ) ? '?h=' . $match[2] : '' );
			}
		} elseif ( 'bilibili.com' === $host && preg_match( '#^/video/(BV\w+)#i', $path, $match ) ) {
			$player = 'https://player.bilibili.com/player.html?bvid=' . $match[1] . '&page=' . max( 1, (int) ( $query['p'] ?? 1 ) ) . '&autoplay=0';
		}
		return '' === $player || ! Security::is_iframe_url_allowed( $player ) ? '' : '<iframe class="notion-player" src="' . esc_url( $player ) . '" title="' . esc_attr__( 'Video player', 'foldship' ) . '" width="560" height="315" loading="lazy" allow="encrypted-media; fullscreen; picture-in-picture" allowfullscreen></iframe>';
	}

	/** Whether the website's own headers let it be shown inside this site. */
	private static function allows_framing( string $url ): bool {
		$key    = 'foldship_frame_' . md5( $url );
		$cached = get_transient( $key );
		if ( false !== $cached ) {
			return 'allowed' === $cached;
		}
		if ( ! Security::is_public_url( $url ) ) {
			return false;
		}
		$response = wp_safe_remote_head(
			$url,
			array(
				'timeout'     => 4,
				'redirection' => 3,
			)
		);
		$allowed  = false;
		if ( ! is_wp_error( $response ) && 200 === wp_remote_retrieve_response_code( $response ) ) {
			$same_site = wp_parse_url( $url, PHP_URL_HOST ) === wp_parse_url( home_url(), PHP_URL_HOST );
			$policy    = implode( ';', (array) wp_remote_retrieve_header( $response, 'content-security-policy' ) );
			$options   = strtolower( implode( ',', (array) wp_remote_retrieve_header( $response, 'x-frame-options' ) ) );
			$allowed   = '' === trim( $options ) || ( $same_site && false === strpos( $options, 'deny' ) );
			if ( preg_match( '/(?:^|;)\s*frame-ancestors\s+([^;]+)/i', $policy, $match ) ) {
				$sources = (array) preg_split( '/\s+/', trim( $match[1] ) );
				$parts   = (array) wp_parse_url( home_url() );
				$origin  = ( $parts['scheme'] ?? 'https' ) . '://' . ( $parts['host'] ?? '' ) . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' );
				$allowed = in_array( '*', $sources, true ) || in_array( $origin, $sources, true ) || ( $same_site && in_array( "'self'", $sources, true ) );
			}
		}
		set_transient( $key, $allowed ? 'allowed' : 'blocked', DAY_IN_SECONDS );
		return $allowed;
	}
}
