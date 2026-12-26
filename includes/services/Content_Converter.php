<?php
declare(strict_types=1);

namespace NTWP\Services;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Content_Converter {

	private static array $preprocessed_database_data = array();
	private static bool $gutenberg_mode              = false;
	private static ?string $image_state_id           = null;
	private static int $conversion_depth             = 0;

	public static function inject_preprocessed_data( array $preprocessed_data ): void {
		self::$preprocessed_database_data = $preprocessed_data;
	}

	public static function clear_preprocessed_data(): void {
		self::$preprocessed_database_data = array();
	}

	public static function convert_blocks_to_html( array $blocks, API $notion_api, ?string $state_id = null, ?string $output_format = null ): string {
		$is_root = 0 === self::$conversion_depth;
		if ( $is_root ) {
			self::$image_state_id = $state_id;
		}
		++self::$conversion_depth;
		try {
			return self::convert_blocks_to_html_internal( $blocks, $notion_api, $output_format );
		} finally {
			--self::$conversion_depth;
			if ( $is_root ) {
				self::$image_state_id = null;
			}
		}
	}

	private static function convert_blocks_to_html_internal( array $blocks, API $notion_api, ?string $output_format = null ): string {
		$options              = get_option( 'notion_to_wordpress_options', array() );
		$output_format        = $output_format ?? ( $options['output_format'] ?? 'classic' );
		self::$gutenberg_mode = ( 'gutenberg' === $output_format );

		if ( empty( $blocks ) ) {
			return '';
		}

		$database_blocks = array_values(
			array_filter(
				$blocks,
				static fn( $b ) => ( $b['type'] ?? '' ) === 'child_database'
			)
		);
		$database_data   = array();
		if ( ! empty( $database_blocks ) ) {
			try {
				$database_data = Database_Renderer::batch_preprocess_child_databases_optimized( $database_blocks, $notion_api );
			} catch ( \Exception $e ) {
				\NTWP\Core\Logger::warning_log( '子数据库批量处理失败，回退到单个处理: ' . $e->getMessage(), 'Child Database Fallback' );
			}
		}

		$html_parts       = array();
		$list_wrapper     = null;
		$processed_blocks = array();

		foreach ( $blocks as $block_index => $block ) {
			if ( in_array( $block['id'], $processed_blocks, true ) ) {
				continue;
			}
			$processed_blocks[] = $block['id'];

			if ( $block_index % 50 === 0 && \NTWP\Utils\Helper::is_memory_warning() ) {
				\NTWP\Utils\Helper::force_garbage_collection();
			}

			$block_type       = $block['type'];
			$converter_method = '_convert_block_' . $block_type;

			$required_wrapper = match ( $block_type ) {
				'bulleted_list_item' => 'ul',
				'numbered_list_item' => 'ol',
				'to_do'              => 'todo',
				default              => null,
			};

			if ( null !== $required_wrapper ) {
				if ( $list_wrapper !== $required_wrapper ) {
					if ( null !== $list_wrapper ) {
						$html_parts[] = self::close_list_wrapper( 'todo' === $list_wrapper ? 'ul' : $list_wrapper );
					}
					$html_parts[] = self::open_list_wrapper(
						'todo' === $required_wrapper ? 'ul' : $required_wrapper,
						'todo' === $required_wrapper ? 'notion-to-do-list' : ''
					);
					$list_wrapper = $required_wrapper;
				}
			} elseif ( null !== $list_wrapper ) {
				$html_parts[] = self::close_list_wrapper( 'todo' === $list_wrapper ? 'ul' : $list_wrapper );
				$list_wrapper = null;
			}

			if ( method_exists( self::class, $converter_method ) ) {
				try {
					$block_html   = ( 'child_database' === $block_type )
						? self::_convert_block_child_database_with_data( $block, $notion_api, $database_data )
						: self::{$converter_method}( $block, $notion_api );
					$html_parts[] = self::wrap_block_with_id( $block_html, $block['id'], $block_type );
				} catch ( \Exception $e ) {
					\NTWP\Core\Logger::error_log( "转换块失败 [{$block_type}]: " . $e->getMessage(), 'Block Converter' );
					$html_parts[] = '<!-- 块转换失败: ' . esc_html( $block_type ) . ' -->';
				}
			} else {
				$html_parts[] = '<!-- 未支持的块类型: ' . esc_html( $block_type ) . ' -->';
			}
		}

		if ( null !== $list_wrapper ) {
			$html_parts[] = self::close_list_wrapper( 'todo' === $list_wrapper ? 'ul' : $list_wrapper );
		}

		$result = implode( '', $html_parts );
		if ( ( $options['enable_performance_mode'] ?? 1 ) && Image_Processor::is_async_image_mode_enabled() ) {
			$result = Image_Processor::process_async_images( $result );
		}
		return $result;
	}

	private static function _convert_child_blocks( array $block, API $notion_api ): string {
		$child_blocks = array();
		if ( isset( $block['children'] ) && is_array( $block['children'] ) ) {
			$child_blocks = $block['children'];
		} elseif ( $block['has_children'] ?? false ) {
			try {
				$child_blocks = $notion_api->get_block_children( $block['id'] );
			} catch ( \Exception $e ) {
				\NTWP\Core\Logger::error_log( '获取子块失败: ' . $e->getMessage(), 'Block Children' );
			}
		}
		return ! empty( $child_blocks )
			? self::convert_blocks_to_html( $child_blocks, $notion_api, null, self::$gutenberg_mode ? 'gutenberg' : 'classic' )
			: '';
	}

	public static function wrap_block_with_id( $block_html, string $block_id, string $block_type ): string {
		if ( ! is_string( $block_html ) ) {
			\NTWP\Core\Logger::error_log( "块转换返回了非字符串类型: {$block_type} (ID: {$block_id})", 'Block Conversion Error' );
			$block_html = is_array( $block_html ) ? '<!-- 块转换错误：返回了数组 -->' : '<!-- 块转换错误：类型不匹配 -->';
		}

		$safe_id    = esc_attr( 'notion-block-' . $block_id );
		$safe_class = strpos( $block_html, 'data-skip-wrapper="true"' ) !== false
			? ''
			: esc_attr( 'notion-block notion-' . $block_type );

		return self::add_attributes_to_first_tag( $block_html, $safe_id, $safe_class );
	}

	private static function maybe_wrap_gutenberg_block( string $html, string $block_type, ?int $level = null ): string {
		if ( ! self::$gutenberg_mode ) {
			return $html;
		}
		if ( 'heading' === $block_type ) {
			$level = ( $level >= 1 && $level <= 6 ) ? $level : 2;
			return '<!-- wp:heading {"level":' . $level . '} -->' . "\n" . $html . "\n<!-- /wp:heading -->";
		}
		if ( in_array( $block_type, array( 'paragraph', 'separator', 'quote', 'image', 'list-item' ), true ) ) {
			return "<!-- wp:{$block_type} -->\n" . $html . "\n<!-- /wp:{$block_type} -->";
		}
		return $html;
	}

	private static function open_list_wrapper( string $tag, string $extra_class = '' ): string {
		$class_attr = '' !== $extra_class ? ' class="' . esc_attr( $extra_class ) . '"' : '';
		$open       = '<' . $tag . $class_attr . '>';
		return self::$gutenberg_mode ? '<!-- wp:list -->' . $open : $open;
	}

	private static function close_list_wrapper( string $tag ): string {
		$close = '</' . $tag . '>';
		return self::$gutenberg_mode ? $close . '<!-- /wp:list -->' : $close;
	}

	private static function add_attributes_to_first_tag( string $html, string $id, string $class = '' ): string {
		$class_attr = '' !== $class ? ' class="' . $class . '"' : '';
		if ( empty( $html ) || ! preg_match( '/<[^>]+>/', $html ) ) {
			return '<div id="' . $id . '"' . $class_attr . '>' . $html . '</div>';
		}

		$tag_pattern = '/<([a-zA-Z][a-zA-Z0-9]*)((?:\s+[^>]*)?)(\s*\/?>)/';
		if ( ! preg_match( $tag_pattern, $html, $matches ) ) {
			return '<div id="' . $id . '"' . $class_attr . '>' . $html . '</div>';
		}

		$existing_attrs = $matches[2];
		$has_id         = preg_match( '/\bid\s*=/', $existing_attrs );
		$id_attr        = $has_id ? '' : ' id="' . $id . '"';

		if ( '' === $class ) {
			$new_opening_tag = '<' . $matches[1] . $existing_attrs . $id_attr . $matches[3];
		} else {
			if ( preg_match( '/\bclass\s*=\s*["\']([^"\']*)["\']/', $existing_attrs, $class_matches ) ) {
				$new_attrs = preg_replace( '/\bclass\s*=\s*["\'][^"\']*["\']/', ' class="' . $class_matches[1] . ' ' . $class . '"', $existing_attrs );
			} else {
				$new_attrs = $existing_attrs . $class_attr;
			}
			$new_opening_tag = '<' . $matches[1] . $id_attr . $new_attrs . $matches[3];
		}

		return preg_replace_callback( $tag_pattern, static fn() => $new_opening_tag, $html, 1 );
	}

	// ==================== 基础块转换方法 ====================

	private static function _convert_block_paragraph( array $block, API $notion_api ): string {
		$text = self::extract_rich_text( $block['paragraph']['rich_text'] );
		$html = empty( $text ) ? '<p>&nbsp;</p>' : '<p>' . $text . '</p>';
		return self::maybe_wrap_gutenberg_block( $html, 'paragraph' ) . self::_convert_child_blocks( $block, $notion_api );
	}

	private static function convert_heading( array $block, API $notion_api, int $level ): string {
		$text = self::extract_rich_text( $block[ 'heading_' . $level ]['rich_text'] ?? array() );
		$html = "<h{$level}>{$text}</h{$level}>";
		return self::maybe_wrap_gutenberg_block( $html, 'heading', $level ) . self::_convert_child_blocks( $block, $notion_api );
	}

	private static function _convert_block_heading_1( array $block, API $notion_api ): string {
		return self::convert_heading( $block, $notion_api, 1 );
	}

	private static function _convert_block_heading_2( array $block, API $notion_api ): string {
		return self::convert_heading( $block, $notion_api, 2 );
	}

	private static function _convert_block_heading_3( array $block, API $notion_api ): string {
		return self::convert_heading( $block, $notion_api, 3 );
	}

	private static function _convert_block_heading_4( array $block, API $notion_api ): string {
		return self::convert_heading( $block, $notion_api, 4 );
	}

	private static function convert_list_item( array $block, API $notion_api, string $type ): string {
		$text = self::extract_rich_text( $block[ $type ]['rich_text'] );
		$html = '<li>' . $text . self::_convert_child_blocks( $block, $notion_api ) . '</li>';
		return self::maybe_wrap_gutenberg_block( $html, 'list-item' );
	}

	private static function _convert_block_bulleted_list_item( array $block, API $notion_api ): string {
		return self::convert_list_item( $block, $notion_api, 'bulleted_list_item' );
	}

	private static function _convert_block_numbered_list_item( array $block, API $notion_api ): string {
		return self::convert_list_item( $block, $notion_api, 'numbered_list_item' );
	}

	private static function _convert_block_to_do( array $block, API $notion_api ): string {
		$text    = self::extract_rich_text( $block['to_do']['rich_text'] );
		$checked = ! empty( $block['to_do']['checked'] ) ? ' checked' : '';
		$html    = '<li class="notion-to-do"><input type="checkbox"' . $checked . ' disabled><span class="notion-to-do-text">' . $text . '</span>'
			. self::_convert_child_blocks( $block, $notion_api ) . '</li>';
		return self::maybe_wrap_gutenberg_block( $html, 'list-item' );
	}

	private static function _convert_block_toggle( array $block, API $notion_api ): string {
		$text = self::extract_rich_text( $block['toggle']['rich_text'] );
		return '<details class="notion-toggle"><summary>' . $text . '</summary>' . self::_convert_child_blocks( $block, $notion_api ) . '</details>';
	}

	private static function _convert_block_child_page( array $block, API $notion_api ): string {
		$title = $block['child_page']['title'] ?? '';
		$url   = 'https://www.notion.so/' . str_replace( '-', '', $block['id'] );
		return '<div class="notion-child-page"><a href="' . esc_url( $url ) . '">' . esc_html( $title ) . '</a></div>';
	}

	private static function _convert_block_divider( array $block, API $notion_api ): string {
		return self::maybe_wrap_gutenberg_block( '<hr>', 'separator' );
	}

	private static function _convert_block_quote( array $block, API $notion_api ): string {
		$text = self::extract_rich_text( $block['quote']['rich_text'] );
		return self::maybe_wrap_gutenberg_block( '<blockquote>' . $text . self::_convert_child_blocks( $block, $notion_api ) . '</blockquote>', 'quote' );
	}

	private static function _convert_block_code( array $block, API $notion_api ): string {
		$language     = strtolower( $block['code']['language'] ?? 'text' );
		$code_content = '';
		if ( isset( $block['code']['rich_text'] ) && is_array( $block['code']['rich_text'] ) ) {
			foreach ( $block['code']['rich_text'] as $text_obj ) {
				$code_content .= $text_obj['plain_text'] ?? '';
			}
		}

		if ( 'mermaid' === $language ) {
			$mermaid_code = str_replace(
				array( '--&gt;', '-&gt;', '&gt;&gt;', '&gt;', '&lt;', '&quot;', '&#39;', '&amp;', '–>', '—>', '–', '—', '»', '«' ),
				array( '-->', '->', '>>', '>', '<', '"', "'", '&', '-->', '-->', '-', '-', '>', '<' ),
				trim( $code_content )
			);
			return '<pre class="mermaid" data-original-code="' . esc_attr( $mermaid_code ) . '">' . esc_html( $mermaid_code ) . '</pre>';
		}

		return '<pre><code class="language-' . esc_attr( $language ) . '">' . esc_html( $code_content ) . '</code></pre>';
	}

	private static function extract_media_url( array $data ): array {
		$type = $data['type'] ?? 'external';
		$url  = $data[ $type ]['url'] ?? '';
		return array( is_string( $url ) ? $url : '', $type );
	}

	private static function _convert_block_image( array $block, API $notion_api ): string {
		$image_data    = $block['image'] ?? array();
		[$url]         = self::extract_media_url( $image_data );
		$caption       = isset( $image_data['caption'] ) && is_array( $image_data['caption'] ) ? self::extract_rich_text( $image_data['caption'] ) : '';

		if ( empty( $url ) ) {
			return '<!-- 图片URL为空 -->';
		}

		if ( Image_Processor::is_async_image_mode_enabled( self::$image_state_id ) ) {
			return Image_Processor::collect_image_for_download( $url, $caption, self::$image_state_id );
		}

		$url      = Attachment_Processor::resolve_url( $url, '', $caption, 'image' );
		$alt_text = ! empty( $caption ) ? esc_attr( $caption ) : '';
		$html     = '<figure class="notion-image"><img src="' . esc_url( $url ) . '" alt="' . $alt_text . '" loading="lazy">'
			. ( ! empty( $caption ) ? '<figcaption>' . $caption . '</figcaption>' : '' ) . '</figure>';
		return self::maybe_wrap_gutenberg_block( $html, 'image' );
	}

	private static function _convert_block_callout( array $block, API $notion_api ): string {
		$text = self::extract_rich_text( $block['callout']['rich_text'] );
		$icon = '';
		if ( isset( $block['callout']['icon']['emoji'] ) ) {
			$icon = $block['callout']['icon']['emoji'];
		} elseif ( isset( $block['callout']['icon']['external']['url'] ) ) {
			$icon = '<img src="' . esc_url( $block['callout']['icon']['external']['url'] ) . '" class="notion-callout-icon" alt="icon">';
		}
		return '<div class="notion-callout">' . $icon . '<div class="notion-callout-content">' . $text . '</div></div>';
	}

	private static function _convert_block_bookmark( array $block, API $notion_api ): string {
		$url     = esc_url( $block['bookmark']['url'] );
		$caption = self::extract_rich_text( $block['bookmark']['caption'] ?? array() );
		$html    = '<div class="notion-bookmark"><a href="' . $url . '" target="_blank" rel="noopener noreferrer">' . $url . '</a>';
		if ( ! empty( $caption ) ) {
			$html .= '<div class="notion-bookmark-caption">' . $caption . '</div>';
		}
		return $html . '</div>';
	}

	private static function _convert_block_link_preview( array $block, API $notion_api ): string {
		$url = esc_url( $block['link_preview']['url'] ?? '' );
		return '' === $url
			? '<!-- Link preview URL is empty -->'
			: '<div class="notion-link-preview"><a href="' . $url . '" target="_blank" rel="noopener noreferrer">' . esc_html( $url ) . '</a></div>';
	}

	private static function _convert_block_breadcrumb( array $block, API $notion_api ): string {
		return '<nav class="notion-breadcrumb" aria-label="Breadcrumb" data-notion-placeholder="true"></nav>';
	}

	private static function _convert_block_table_of_contents( array $block, API $notion_api ): string {
		return '<nav class="notion-table-of-contents" aria-label="Table of contents" data-notion-placeholder="true"></nav>';
	}

	private static function _convert_block_template( array $block, API $notion_api ): string {
		$text = self::extract_rich_text( $block['template']['rich_text'] ?? array() );
		return '<div class="notion-template"><div class="notion-template-label">' . $text . '</div>' . self::_convert_child_blocks( $block, $notion_api ) . '</div>';
	}

	private static function _convert_block_tab( array $block, API $notion_api ): string {
		$data    = $block['tab'] ?? array();
		$title   = self::extract_rich_text( $data['rich_text'] ?? ( $data['title'] ?? array() ) );
		$heading = '' !== $title ? '<div class="notion-tab-title">' . $title . '</div>' : '';
		return '<section class="notion-tab">' . $heading . self::_convert_child_blocks( $block, $notion_api ) . '</section>';
	}

	private static function _convert_block_meeting_notes( array $block, API $notion_api ): string {
		return self::convert_meeting_notes_block( $block, $notion_api, 'meeting_notes' );
	}

	private static function _convert_block_transcription( array $block, API $notion_api ): string {
		return self::convert_meeting_notes_block( $block, $notion_api, 'transcription' );
	}

	private static function convert_meeting_notes_block( array $block, API $notion_api, string $type ): string {
		$data  = $block[ $type ] ?? array();
		$title = self::extract_rich_text( $data['title'] ?? ( $data['rich_text'] ?? array() ) );
		$html  = '<section class="notion-meeting-notes">' . ( '' !== $title ? '<h4 class="notion-meeting-notes-title">' . $title . '</h4>' : '' );

		if ( isset( $block['children'] ) && is_array( $block['children'] ) ) {
			$html .= self::_convert_child_blocks( $block, $notion_api );
		} elseif ( isset( $data['children'] ) && is_array( $data['children'] ) ) {
			foreach ( $data['children'] as $child_block_id ) {
				if ( ! is_string( $child_block_id ) || '' === $child_block_id ) {
					continue;
				}
				try {
					$children = $notion_api->get_block_children( $child_block_id );
					$html    .= self::convert_blocks_to_html( $children, $notion_api, null, self::$gutenberg_mode ? 'gutenberg' : 'classic' );
				} catch ( \Exception $e ) {
					\NTWP\Core\Logger::warning_log( 'Unable to load a meeting-notes section: ' . $e->getMessage(), 'Meeting Notes' );
				}
			}
		} elseif ( $block['has_children'] ?? false ) {
			$html .= self::_convert_child_blocks( $block, $notion_api );
		}

		return $html . '</section>';
	}

	private static function _convert_block_unsupported( array $block, API $notion_api ): string {
		$underlying_type = (string) ( $block['unsupported']['block_type'] ?? 'unknown' );
		return '<div class="notion-unsupported" data-notion-block-type="' . esc_attr( $underlying_type ) . '"><!-- Unsupported Notion block: ' . esc_html( $underlying_type ) . ' --></div>';
	}

	private static function _convert_block_equation( array $block, API $notion_api ): string {
		return \NTWP\Core\Text_Processor::process_math_expression( $block['equation']['expression'] ?? '', 'block' );
	}

	private static function _convert_block_table( array $block, API $notion_api ): string {
		if ( isset( $block['children'] ) && is_array( $block['children'] ) ) {
			$rows = $block['children'];
		} elseif ( $block['has_children'] ?? false ) {
			try {
				$rows = $notion_api->get_block_children( $block['id'] );
			} catch ( \Exception $e ) {
				\NTWP\Core\Logger::error_log( '获取表格行失败: ' . $e->getMessage(), 'Table Block' );
				return '<!-- 表格加载失败 -->';
			}
		} else {
			return '<!-- 空表格 -->';
		}

		if ( empty( $rows ) ) {
			return '<!-- 空表格 -->';
		}

		$html              = '<table class="notion-table">';
		$has_row_header    = $block['table']['has_row_header'] ?? false;
		$has_column_header = $block['table']['has_column_header'] ?? false;

		foreach ( $rows as $index => $row ) {
			if ( 'table_row' !== $row['type'] ) {
				continue;
			}
			$is_header_row = $has_column_header && 0 === $index;
			$tag           = $is_header_row ? 'th' : 'td';
			$html         .= '<tr>';

			if ( isset( $row['table_row']['cells'] ) && is_array( $row['table_row']['cells'] ) ) {
				foreach ( $row['table_row']['cells'] as $cell_index => $cell ) {
					$cell_tag = ( $has_row_header && 0 === $cell_index && ! $is_header_row ) ? 'th' : $tag;
					$html    .= '<' . $cell_tag . '>' . self::extract_rich_text( $cell ) . '</' . $cell_tag . '>';
				}
			}
			$html .= '</tr>';
		}

		return $html . '</table>';
	}

	private static function _convert_block_table_row( array $block, API $notion_api ): string {
		$html = '<tr>';
		if ( isset( $block['table_row']['cells'] ) && is_array( $block['table_row']['cells'] ) ) {
			foreach ( $block['table_row']['cells'] as $cell ) {
				$html .= '<td>' . self::extract_rich_text( $cell ) . '</td>';
			}
		}
		return $html . '</tr>';
	}

	private static function render_video_platform_iframe( string $url, string $prefix_class ): ?string {
		if ( self::url_host_matches( $url, array( 'youtube.com', 'youtu.be' ) ) ) {
			if ( preg_match( '/(?:youtube\.com\/(?:[^\/]+\/.+\/|(?:v|e(?:mbed)?)\/|.*[?&]v=)|youtu\.be\/)([^"&?\/\s]{11})/', $url, $m ) ) {
				return "<div class=\"{$prefix_class} {$prefix_class}-youtube\"><iframe width=\"560\" height=\"315\" src=\"https://www.youtube.com/embed/" . esc_attr( $m[1] ) . '" frameborder="0" allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture" allowfullscreen></iframe></div>';
			}
		} elseif ( self::url_host_matches( $url, array( 'vimeo.com' ) ) ) {
			if ( preg_match( '/vimeo\.com\/(?:channels\/(?:\w+\/)?|groups\/([^\/]*)\/videos\/|)(\d+)(?:|\/\?)/', $url, $m ) ) {
				return "<div class=\"{$prefix_class} {$prefix_class}-vimeo\"><iframe src=\"https://player.vimeo.com/video/" . esc_attr( $m[2] ) . '" width="560" height="315" frameborder="0" allow="autoplay; fullscreen; picture-in-picture" allowfullscreen></iframe></div>';
			}
		} elseif ( self::url_host_matches( $url, array( 'bilibili.com' ) ) ) {
			if ( preg_match( '/bilibili\.com\/video\/([^\/\?&]+)/', $url, $m ) ) {
				return "<div class=\"{$prefix_class} {$prefix_class}-bilibili\"><iframe src=\"//player.bilibili.com/player.html?bvid=" . esc_attr( $m[1] ) . '&page=1" scrolling="no" border="0" frameborder="no" framespacing="0" allowfullscreen="true" width="560" height="315"></iframe></div>';
			}
		}
		return null;
	}

	private static function _convert_block_embed( array $block, API $notion_api ): string {
		$url = $block['embed']['url'] ?? '';
		if ( empty( $url ) ) {
			return '<!-- 嵌入URL为空 -->';
		}

		$video_iframe = self::render_video_platform_iframe( $url, 'notion-embed' );
		if ( null !== $video_iframe ) {
			return $video_iframe;
		}

		$caption = self::extract_rich_text( $block['embed']['caption'] ?? array() );
		$html    = '<div class="notion-embed">';
		if ( \NTWP\Core\Security::is_iframe_url_allowed( $url ) && self::allows_webpage_frame( $url ) ) {
			$html .= '<iframe src="' . esc_url( $url ) . '" width="100%" height="500" frameborder="0" loading="lazy" referrerpolicy="strict-origin-when-cross-origin"></iframe>';
		} else {
			$html .= self::render_embed_card( $url );
		}
		if ( ! empty( $caption ) ) {
			$html .= '<div class="notion-embed-caption">' . $caption . '</div>';
		}
		return $html . '</div>';
	}

	private static function allows_webpage_frame( string $url ): bool {
		if ( ! function_exists( 'wp_safe_remote_head' ) ) {
			return true;
		}
		$key    = 'ntwp_frame_' . hash( 'sha256', $url );
		$cached = get_transient( $key );
		if ( false !== $cached ) {
			return 'allowed' === $cached;
		}
		$response = wp_safe_remote_head( $url, array( 'timeout' => 3, 'redirection' => 0 ) );
		$allowed  = ! is_wp_error( $response ) && wp_remote_retrieve_response_code( $response ) >= 200 && wp_remote_retrieve_response_code( $response ) < 300;
		if ( $allowed ) {
			$frame       = strtolower( trim( (string) wp_remote_retrieve_header( $response, 'x-frame-options' ) ) );
			$csp         = (string) wp_remote_retrieve_header( $response, 'content-security-policy' );
			$parts       = parse_url( home_url() );
			$origin      = ( $parts['scheme'] ?? 'https' ) . '://' . ( $parts['host'] ?? '' ) . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' );
			$remote      = parse_url( $url );
			$same_origin = ( $remote['scheme'] ?? '' ) === ( $parts['scheme'] ?? '' )
				&& ( $remote['host'] ?? '' ) === ( $parts['host'] ?? '' )
				&& ( $remote['port'] ?? null ) === ( $parts['port'] ?? null );
			if ( str_contains( $frame, 'deny' ) || ( '' !== $frame && ! $same_origin ) ) {
				$allowed = false;
			}
			if ( preg_match( '/(?:^|;)\s*frame-ancestors\s+([^;]+)/i', $csp, $match ) ) {
				$sources = preg_split( '/\s+/', trim( $match[1] ) ) ?: array();
				$allowed = ! in_array( "'none'", $sources, true )
					&& ( in_array( '*', $sources, true ) || in_array( $origin, $sources, true ) || ( $same_origin && in_array( "'self'", $sources, true ) ) );
			}
		}
		set_transient( $key, $allowed ? 'allowed' : 'blocked', 60 * MINUTE_IN_SECONDS );
		return $allowed;
	}

	private static function render_embed_card( string $url ): string {
		$metadata  = array( 'title' => $url, 'image' => '' );
		$cache_key = 'ntwp_embed_' . hash( 'sha256', $url );
		if ( function_exists( 'wp_safe_remote_get' ) && function_exists( 'get_transient' ) ) {
			$cached = get_transient( $cache_key );
			if ( is_array( $cached ) ) {
				$metadata = $cached;
			} else {
				$response = wp_safe_remote_get(
					$url,
					array(
						'timeout'             => 3,
						'redirection'         => 3,
						'limit_response_size' => 262144,
						'headers'             => array( 'Accept' => 'text/html' ),
					)
				);
				if ( ! is_wp_error( $response ) && 200 === wp_remote_retrieve_response_code( $response ) ) {
					$metadata = self::parse_embed_metadata( wp_remote_retrieve_body( $response ), $url );
				}
				set_transient( $cache_key, $metadata, $metadata['title'] === $url ? 5 * MINUTE_IN_SECONDS : DAY_IN_SECONDS );
			}
		}
		$html = '<a class="notion-embed-card notion-embed-fallback" href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer">';
		if ( ! empty( $metadata['image'] ) ) {
			$metadata['image'] = Attachment_Processor::resolve_url( $metadata['image'], '', '', 'image' );
			$html             .= '<img class="notion-embed-card-cover" src="' . esc_url( $metadata['image'] ) . '" alt="" loading="lazy" referrerpolicy="no-referrer">';
		}
		return $html . '<span class="notion-embed-card-body"><strong>' . esc_html( $metadata['title'] ) . '</strong><span>' . esc_html( $url ) . '</span></span></a>';
	}

	private static function parse_embed_metadata( string $html, string $url ): array {
		$result = array( 'title' => $url, 'image' => '' );
		if ( '' === trim( $html ) || ! class_exists( '\\DOMDocument' ) ) {
			return $result;
		}
		$document = new \DOMDocument();
		$previous = libxml_use_internal_errors( true );
		try {
			$document->loadHTML( '<?xml encoding="UTF-8">' . $html, LIBXML_NONET );
			$titles = $document->getElementsByTagName( 'title' );
			if ( $titles->length > 0 ) {
				$result['title'] = trim( $titles->item( 0 )->textContent ) ?: $url;
			}
			foreach ( $document->getElementsByTagName( 'meta' ) as $meta ) {
				$property = strtolower( $meta->getAttribute( 'property' ) ?: $meta->getAttribute( 'name' ) );
				$content  = trim( $meta->getAttribute( 'content' ) );
				if ( 'og:title' === $property && '' !== $content ) {
					$result['title'] = $content;
				} elseif ( 'og:image' === $property && '' !== $content ) {
					if ( preg_match( '#^https?://#i', $content ) ) {
						$result['image'] = $content;
					} elseif ( ! preg_match( '#^[a-z][a-z0-9+.-]*:#i', $content ) ) {
						$parts  = parse_url( $url );
						$origin = ( $parts['scheme'] ?? 'https' ) . '://' . ( $parts['host'] ?? '' ) . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' );
						if ( str_starts_with( $content, '//' ) ) {
							$result['image'] = ( $parts['scheme'] ?? 'https' ) . ':' . $content;
						} else {
							$path            = str_starts_with( $content, '/' ) ? $content : rtrim( str_replace( '\\', '/', dirname( $parts['path'] ?? '/' ) ), '/' ) . '/' . $content;
							$result['image'] = $origin . $path;
						}
					}
				}
			}
		} finally {
			libxml_clear_errors();
			libxml_use_internal_errors( $previous );
		}
		return $result;
	}

	private static function _convert_block_video( array $block, API $notion_api ): string {
		$video_data    = $block['video'] ?? array();
		[$url, $type]  = self::extract_media_url( $video_data );
		if ( empty( $url ) ) {
			return '<!-- 无效的视频URL -->';
		}

		$caption = self::extract_rich_text( $video_data['caption'] ?? array() );
		if ( 'file' === $type ) {
			$url = Attachment_Processor::resolve_url( $url, '', $caption, 'video' );
		}

		$video_iframe = self::render_video_platform_iframe( $url, 'notion-video' );
		if ( null !== $video_iframe ) {
			return $video_iframe;
		}

		$html = '<div class="notion-video"><video controls><source src="' . esc_url( $url ) . '">您的浏览器不支持视频播放。</video>';
		if ( ! empty( $caption ) ) {
			$html .= '<div class="notion-video-caption">' . $caption . '</div>';
		}
		return $html . '</div>';
	}

	private static function _convert_block_audio( array $block, API $notion_api ): string {
		$audio_data    = $block['audio'] ?? array();
		[$url, $type]  = self::extract_media_url( $audio_data );
		if ( '' === $url ) {
			return '<!-- 音频URL为空 -->';
		}
		$caption = self::extract_rich_text( $audio_data['caption'] ?? array() );
		if ( 'file' === $type ) {
			$url = Attachment_Processor::resolve_url( $url, '', $caption, 'audio' );
		}
		$html = '<div class="notion-audio"><audio controls preload="metadata" src="' . esc_url( $url ) . '">您的浏览器不支持音频播放。</audio>';
		if ( '' !== $caption ) {
			$html .= '<div class="notion-audio-caption">' . $caption . '</div>';
		}
		return $html . '</div>';
	}

	private static function _convert_block_column_list( array $block, API $notion_api ): string {
		return '<div class="notion-column-list">' . self::_convert_child_blocks( $block, $notion_api ) . '</div>';
	}

	private static function _convert_block_column( array $block, API $notion_api ): string {
		$ratio = $block['column']['width_ratio'] ?? 1;
		return '<div class="notion-column" style="flex-grow: ' . esc_attr( $ratio ) . ';">' . self::_convert_child_blocks( $block, $notion_api ) . '</div>';
	}

	private static function _convert_block_file( array $block, API $notion_api ): string {
		$file_data     = $block['file'];
		[$url, $type]  = self::extract_media_url( $file_data );
		$name          = $file_data['name'] ?? ( basename( (string) parse_url( $url, PHP_URL_PATH ) ) ?: '下载文件' );
		$caption       = self::extract_rich_text( $file_data['caption'] ?? array() );

		if ( 'file' === $type && '' !== $url ) {
			$url = Attachment_Processor::resolve_url( $url, $name, $caption, 'file' );
		}

		$html = '<div class="notion-file"><a href="' . esc_url( $url ) . '" download><span class="notion-file-icon">📁</span><span class="notion-file-name">' . esc_html( $name ) . '</span></a>';
		if ( ! empty( $caption ) ) {
			$html .= '<div class="notion-file-caption">' . $caption . '</div>';
		}
		return $html . '</div>';
	}

	private static function _convert_block_pdf( array $block, API $notion_api ): string {
		$pdf_data      = $block['pdf'] ?? array();
		[$url, $type]  = self::extract_media_url( $pdf_data );
		if ( empty( $url ) ) {
			return '<!-- PDF URL为空 -->';
		}

		$caption = self::extract_rich_text( $pdf_data['caption'] ?? array() );
		if ( 'file' === $type ) {
			$name = basename( (string) parse_url( $url, PHP_URL_PATH ) ) ?: 'notion-document.pdf';
			$url  = Attachment_Processor::resolve_url( $url, $name, $caption, 'pdf' );
		}

		$html = '';
		if ( \NTWP\Core\Security::is_iframe_url_allowed( $url ) ) {
			$html .= '<div class="notion-pdf-container"><iframe src="' . esc_url( $url ) . '" width="100%" height="600" frameborder="0" type="application/pdf" loading="lazy" style="max-width: 100%; height: 600px;"></iframe></div>';
		}
		$html .= '<div class="notion-pdf-fallback"><a href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer">查看PDF文档</a></div>';
		if ( ! empty( $caption ) ) {
			$html .= '<div class="notion-pdf-caption">' . $caption . '</div>';
		}
		return $html;
	}

	private static function _convert_block_synced_block( array $block, API $notion_api ): string {
		return self::_convert_child_blocks( $block, $notion_api );
	}

	private static function _convert_block_link_to_page( array $block, API $notion_api ): string {
		$data = $block['link_to_page'] ?? array();
		if ( isset( $data['page_id'] ) ) {
			return '<div class="notion-link-to-page">链接到页面: ' . esc_html( $data['page_id'] ) . '</div>';
		}
		if ( isset( $data['database_id'] ) ) {
			return '<div class="notion-link-to-page">链接到数据库: ' . esc_html( $data['database_id'] ) . '</div>';
		}
		return '<div class="notion-link-to-page">未知页面链接</div>';
	}

	private static function _convert_block_child_database( array $block, API $notion_api ): string {
		$database_title = $block['child_database']['title'] ?? '未命名数据库';
		$database_id    = $block['id'];

		try {
			if ( isset( self::$preprocessed_database_data[ $database_id ] ) ) {
				return Database_Renderer::render_from_preprocessed_data( $database_id, $database_title, self::$preprocessed_database_data[ $database_id ] );
			}
			return Database_Renderer::render_child_database_with_timeout( $database_id, $database_title, $notion_api, 10 );
		} catch ( \Exception $e ) {
			\NTWP\Core\Logger::warning_log( "子数据库渲染失败: {$database_title} - " . $e->getMessage(), 'Child Database Error' );
			return '<div class="notion-child-database-error" style="border: 1px solid #e74c3c; padding: 10px; margin: 10px 0; background: #fdf2f2;">
                <strong>📊 数据库: ' . esc_html( $database_title ) . '</strong><br>
                <small style="color: #e74c3c;">渲染失败，请稍后重试</small>
            </div>';
		}
	}

	private static function _convert_block_child_database_with_data( array $block, API $notion_api, array $database_data ): string {
		$database_id = $block['id'];
		$data        = $database_data[ $database_id ] ?? null;
		if ( is_array( $data ) && isset( $data['info'], $data['records'] ) ) {
			$rendered = Database_Renderer::render_database_preview_records_with_data( $database_id, $data['info'], $data['records'] );
			if ( ! empty( $rendered ) ) {
				return $rendered;
			}
		}
		return self::_convert_block_child_database( $block, $notion_api );
	}

	private static function extract_rich_text( $rich_text ): string {
		if ( empty( $rich_text ) ) {
			return '';
		}

		$result = '';
		foreach ( $rich_text as $text ) {
			$content = ( 'equation' === ( $text['type'] ?? '' ) )
				? \NTWP\Core\Text_Processor::process_math_expression( $text['equation']['expression'] ?? '', 'inline' )
				: ( isset( $text['plain_text'] ) ? esc_html( $text['plain_text'] ) : '' );

			if ( empty( $content ) ) {
				continue;
			}

			$annotations = $text['annotations'] ?? array();
			foreach ( array( 'bold' => 'strong', 'italic' => 'em', 'strikethrough' => 'del', 'underline' => 'u', 'code' => 'code' ) as $flag => $tag ) {
				if ( ! empty( $annotations[ $flag ] ) ) {
					$content = "<{$tag}>{$content}</{$tag}>";
				}
			}
			if ( isset( $annotations['color'] ) && 'default' !== $annotations['color'] ) {
				$content = '<span class="notion-color-' . esc_attr( $annotations['color'] ) . '">' . $content . '</span>';
			}

			$href = $text['href'] ?? '';
			if ( ! empty( $href ) ) {
				if ( \NTWP\Core\Text_Processor::is_notion_anchor_link( $href ) ) {
					$content = '<a href="' . esc_attr( \NTWP\Core\Text_Processor::convert_notion_anchor_to_local( $href ) ) . '">' . $content . '</a>';
				} elseif ( \NTWP\Core\Text_Processor::is_notion_page_link( $href ) ) {
					$content = '<a href="' . esc_url( \NTWP\Core\Text_Processor::convert_notion_page_to_wordpress( $href ) ) . '">' . $content . '</a>';
				} else {
					$content = '<a href="' . esc_url( $href ) . '" target="_blank" rel="noopener noreferrer">' . $content . '</a>';
				}
			}

			$result .= $content;
		}
		return $result;
	}

	private static function url_host_matches( string $url, array $allowed_hosts ): bool {
		$host = strtolower( (string) parse_url( $url, PHP_URL_HOST ) );
		foreach ( $allowed_hosts as $allowed_host ) {
			if ( $host === $allowed_host || str_ends_with( $host, '.' . $allowed_host ) ) {
				return true;
			}
		}
		return false;
	}

	public static function convert_block_to_html( array $block, API $notion_api ): string {
		if ( empty( $block['type'] ) ) {
			return '<!-- 无效的块数据 -->';
		}

		$block_type       = $block['type'];
		$converter_method = '_convert_block_' . $block_type;

		if ( ! method_exists( self::class, $converter_method ) ) {
			return '<!-- 未支持的块类型: ' . esc_html( $block_type ) . ' -->';
		}

		return self::{$converter_method}( $block, $notion_api );
	}
}
