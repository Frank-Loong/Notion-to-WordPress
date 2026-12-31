<?php
declare(strict_types=1);

/**
 * One page with every kind of content, for tests/e2e/browser.js and for
 * checking a theme by eye. Prints the addresses as JSON.
 */
function e2e_showcase(): array {
	$file  = static fn( string $name ): array => array( 'type' => 'file', 'file' => array( 'url' => E2E::mock_origin() . '/files/' . $name . '?X-Amz-Algorithm=AWS4' ) );
	$photo = static function ( array $from, array $to ): string {
		$image = imagecreatetruecolor( 1200, 675 );
		for ( $y = 0; $y < 675; $y++ ) {
			$mix = array_map( static fn( int $a, int $b ): int => (int) ( $a + ( $b - $a ) * $y / 675 ), $from, $to );
			imageline( $image, 0, $y, 1199, $y, (int) imagecolorallocate( $image, ...$mix ) );
		}
		ob_start();
		imagejpeg( $image, null, 80 );
		return base64_encode( (string) ob_get_clean() );
	};
	$jpeg = static fn( string $data ): array => array( 'type' => 'image/jpeg', 'base64' => $data );
	E2E::mock(
		'put',
		array(
			'files' => array(
				'dawn.jpg'   => $jpeg( $photo( array( 255, 183, 130 ), array( 92, 80, 150 ) ) ),
				'sea.jpg'    => $jpeg( $photo( array( 125, 200, 220 ), array( 20, 70, 120 ) ) ),
				'forest.jpg' => $jpeg( $photo( array( 190, 215, 150 ), array( 30, 90, 70 ) ) ),
				'guide.pdf'  => array( 'type' => 'application/pdf', 'base64' => base64_encode( "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj 2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj 3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 300 200]>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF" ) ),
			),
		)
	);

	$rich = static fn( string $text, array $annotations = array(), ?string $href = null ): array => E2E::rich( $text, $annotations, $href )[0];
	$text = static fn( string $type, string $text, array $data = array(), array $children = array() ): array => E2E::block( $type, array_merge( array( 'rich_text' => E2E::rich( $text ) ), $data ), $children );
	$db   = static function ( string $id, string $title, string $view, array $configuration = array() ) use ( $rich ): array {
		$source = substr_replace( $id, 'e', 0, 1 );
		$schema = array(
			'名称' => array( 'id' => 'title', 'type' => 'title' ),
			'状态' => array( 'id' => 's', 'type' => 'status', 'status' => array( 'options' => array( array( 'id' => '1', 'name' => '进行中' ), array( 'id' => '2', 'name' => '已完成' ) ) ) ),
			'标签' => array( 'id' => 't', 'type' => 'multi_select' ),
			'日期' => array( 'id' => 'd', 'type' => 'date' ),
			'完成' => array( 'id' => 'c', 'type' => 'checkbox' ),
			'内部备注' => array( 'id' => 'h', 'type' => 'rich_text' ),
		);
		$rows  = array( array( '整理读书笔记', '进行中', '阅读', 'blue', 'dawn' ), array( '搭建知识库', '已完成', '工具', 'green', 'sea' ), array( '撰写年度总结', '进行中', '写作', 'orange', 'forest' ), array( '学习线性代数', '已完成', '数学', 'purple', 'sea' ) );
		$pages = array();
		foreach ( $rows as $index => list( $name, $status, $tag, $color, $cover ) ) {
			$pages[] = array_merge(
				E2E::page( E2E::id(), $name ),
				array(
					'parent'     => array( 'type' => 'data_source_id', 'database_id' => $id, 'data_source_id' => $source ),
					'cover'      => array( 'type' => 'file', 'file' => array( 'url' => E2E::mock_origin() . "/files/$cover.jpg?X-Amz-Algorithm=AWS4" ) ),
					'icon'       => array( 'type' => 'emoji', 'emoji' => array( '📚', '🛠️', '✍️', '📐' )[ $index ] ),
					'properties' => array(
						'名称' => array( 'id' => 'title', 'type' => 'title', 'title' => array( $rich( $name ) ) ),
						'状态' => array( 'id' => 's', 'type' => 'status', 'status' => array( 'name' => $status, 'color' => '已完成' === $status ? 'green' : 'blue' ) ),
						'标签' => array( 'id' => 't', 'type' => 'multi_select', 'multi_select' => array( array( 'name' => $tag, 'color' => $color ), array( 'name' => '2026', 'color' => 'gray' ) ) ),
						'日期' => array( 'id' => 'd', 'type' => 'date', 'date' => array( 'start' => '2026-0' . ( $index + 1 ) . '-15' ) ),
						'完成' => array( 'id' => 'c', 'type' => 'checkbox', 'checkbox' => '已完成' === $status ),
						'内部备注' => array( 'id' => 'h', 'type' => 'rich_text', 'rich_text' => array( $rich( 'HIDDEN_SENTINEL' ) ) ),
					),
				)
			);
		}
		$visible = static fn( string $property, bool $is ): array => array( 'property_id' => $property, 'visible' => $is );
		E2E::mock(
			'put',
			array(
				'databases' => array( E2E::database( $id, $schema, array( 'title' => array( $rich( $title ) ) ) ) ),
				'pages'     => $pages,
				'views'     => array( array( 'id' => E2E::id(), 'object' => 'view', 'type' => $view, 'parent' => array( 'type' => 'database_id', 'database_id' => $id ), 'data_source_id' => $source, 'configuration' => array_merge( array( 'type' => $view, 'properties' => array( $visible( 'title', true ), $visible( 's', 'board' !== $view ), $visible( 't', true ), $visible( 'd', 'gallery' !== $view ), $visible( 'c', 'table' === $view ), $visible( 'h', false ) ) ), $configuration ) ) ),
			)
		);
		$block       = E2E::block( 'child_database', array( 'title' => $title ) );
		$block['id'] = $id;
		return $block;
	};

	// Everything that the block editor can edit natively, kept as a post that later syncs do not change.
	$editable = array(
		$text( 'heading_1', 'One' ),
		$text( 'heading_2', 'Two', array( 'color' => 'blue' ) ),
		$text( 'heading_4', 'Four' ),
		$text( 'paragraph', "Text <b> & \"more\"\nsecond line [gallery]" ),
		$text( 'paragraph', '' ),
		E2E::block( 'paragraph', array( 'rich_text' => array( $rich( 'bold', array( 'bold' => true ) ), $rich( 'link', array(), 'https://example.com/?a=1&b=2' ), $rich( 'red', array( 'color' => 'red' ) ), array( 'type' => 'equation', 'plain_text' => 'a<b', 'equation' => array( 'expression' => 'a<b' ), 'annotations' => array() ) ) ) ),
		$text( 'paragraph', 'parent', array(), array( E2E::p( 'indented' ) ) ),
		$text( 'bulleted_list_item', 'a', array(), array( $text( 'bulleted_list_item', 'a1' ), $text( 'numbered_list_item', 'a2' ) ) ),
		$text( 'bulleted_list_item', 'b', array(), array( E2E::p( 'text in a list' ), $text( 'code', 'x', array( 'language' => 'bash' ) ) ) ),
		$text( 'numbered_list_item', 'three', array( 'list_start_index' => 3, 'list_format' => 'letters' ) ),
		$text( 'numbered_list_item', 'four' ),
		$text( 'to_do', 'done', array( 'checked' => true ) ),
		$text( 'to_do', 'open' ),
		$text( 'quote', 'plain' ),
		$text( 'quote', 'with more', array( 'color' => 'blue_background' ), array( E2E::p( 'inside' ), $text( 'bulleted_list_item', 'item' ), $text( 'quote', 'deeper' ) ) ),
		E2E::block( 'divider', array() ),
		E2E::block( 'image', array_merge( $file( 'sea.jpg' ), array( 'caption' => E2E::rich( 'The <sea>' ) ) ) ),
		E2E::block( 'image', array( 'type' => 'external', 'external' => array( 'url' => E2E::mock_origin() . '/files/forest.jpg' ) ) ),
		E2E::block( 'synced_block', array( 'synced_from' => null ), array( $text( 'heading_3', 'synced' ), $text( 'quote', 'quote' ) ) ),
		$text( 'toggle', 'more', array(), array( E2E::p( 'hidden' ), $text( 'bulleted_list_item', 'item' ) ) ),
		$text( 'code', "a < b\n[gallery]", array( 'language' => 'c++' ) ),
	);
	$id       = E2E::id();
	E2E::set_option( 'output_format', 'gutenberg' );
	E2E::add( E2E::page( $id, 'Blocks' ), $editable );
	E2E::sync();
	$copy = wp_insert_post( wp_slash( array( 'post_title' => 'Blocks', 'post_content' => E2E::content( $id ) ) ) );
	E2E::set_option( 'output_format', 'classic' );
	E2E::add( E2E::page( $id, 'Blocks', array(), array( 'in_trash' => true ) ) );

	$child  = E2E::block( 'child_page', array( 'title' => '子页面：参考资料' ) );
	$parent = E2E::id();
	E2E::add( array( 'id' => $child['id'], 'parent' => array( 'type' => 'page_id', 'page_id' => $parent ), 'created_time' => '2026-01-05T08:00:00.000Z', 'last_edited_time' => gmdate( 'c', time() - 7200 ), 'url' => 'https://www.notion.so/' . str_replace( '-', '', $child['id'] ), 'properties' => array( 'title' => array( 'type' => 'title', 'title' => array( $rich( '子页面：参考资料' ) ) ) ) ), array( E2E::block( 'breadcrumb', array() ), E2E::p( '子页面独立发布，并保留返回上级的链接。' ) ) );

	$blocks = array(
		E2E::block( 'table_of_contents', array() ),
		$text( 'heading_2', '文字' ),
		E2E::block( 'paragraph', array( 'rich_text' => array( $rich( '在 Notion 中写作，' ), $rich( '粗体', array( 'bold' => true ) ), $rich( '、' ), $rich( '斜体', array( 'italic' => true ) ), $rich( '、' ), $rich( '行内代码', array( 'code' => true ) ), $rich( '、' ), $rich( '链接', array(), 'https://example.com/' ), $rich( '、' ), $rich( '红色文字', array( 'color' => 'red' ) ), $rich( '和' ), $rich( '黄色背景', array( 'color' => 'yellow_background' ) ), $rich( '都会原样发布。行内公式 ' ), array( 'type' => 'equation', 'plain_text' => 'e^{i\\pi}+1=0', 'equation' => array( 'expression' => 'e^{i\\pi}+1=0' ), 'annotations' => array() ), $rich( ' 也一样。' ) ) ) ),
		$text( 'paragraph', '整段蓝色背景的段落。', array( 'color' => 'blue_background' ) ),
		$text( 'callout', '标注可以包含图标、颜色和其他内容。', array( 'icon' => array( 'type' => 'emoji', 'emoji' => '💡' ), 'color' => 'gray_background' ), array( $text( 'bulleted_list_item', '第一点' ), $text( 'bulleted_list_item', '第二点', array(), array( $text( 'bulleted_list_item', '嵌套内容' ) ) ) ) ),
		$text( 'quote', '好的工具让人忘记它的存在。' ),
		$text( 'to_do', '写好的任务', array( 'checked' => true ) ),
		$text( 'to_do', '还没完成的任务', array( 'checked' => false ) ),
		$text( 'toggle', '点开查看更多', array(), array( E2E::p( '折叠块里的内容。' ) ) ),
		$text( 'heading_2', '代码、公式和图表' ),
		$text( 'code', "function greet(name) {\n  return `你好，\${name}`;\n}", array( 'language' => 'javascript' ) ),
		$text( 'code', "<!-- comment -->\n<a href=\"/\" title=\"A &amp; B\">text</a>\n<style>@media print { p { margin: 0 !important } }</style>\n<?php echo \"{\$name}\"; ?>", array( 'language' => 'php', 'caption' => E2E::rich( '带说明的代码' ) ) ),
		E2E::block( 'equation', array( 'expression' => '\\begin{aligned}\\int_0^1 x^2\\,dx&=\\frac{1}{3}\\\\\\sum_{n=1}^{\\infty}\\frac{1}{n^2}&=\\frac{\\pi^2}{6}\\end{aligned}' ) ),
		E2E::block( 'equation', array( 'expression' => '\\ce{2H2 + O2 -> 2H2O}' ) ),
		E2E::block( 'equation', array( 'expression' => '\\begin{pmatrix}1&2\\\\3&4\\end{pmatrix}' ) ),
		$text( 'code', "graph LR\n  A[Notion] --> B{有变化?}\n  B -->|是| C[更新文章]\n  B -->|否| D[跳过]", array( 'language' => 'mermaid' ) ),
		$text( 'heading_2', '布局和媒体' ),
		E2E::block( 'column_list', array(), array( E2E::block( 'column', array( 'width_ratio' => 0.4 ), array( E2E::block( 'image', array_merge( $file( 'dawn.jpg' ), array( 'caption' => E2E::rich( '清晨' ) ) ) ) ) ), E2E::block( 'column', array( 'width_ratio' => 0.6 ), array( $text( 'heading_3', '并排内容' ), E2E::p( '屏幕变窄时，两列会自动变为上下排列，不会挤压文字。' ) ) ) ) ),
		E2E::block( 'bookmark', array( 'url' => E2E::mock_origin() . '/site/article', 'caption' => E2E::rich( '书签说明' ) ) ),
		E2E::block( 'video', array( 'type' => 'external', 'external' => array( 'url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ' ) ) ),
		E2E::block( 'file', array_merge( $file( 'guide.pdf' ), array( 'name' => '使用指南.pdf' ) ) ),
		E2E::block( 'table', array( 'has_column_header' => true, 'has_row_header' => true ), array( E2E::block( 'table_row', array( 'cells' => array( E2E::rich( '项目' ), E2E::rich( '一月' ), E2E::rich( '二月' ) ) ) ), E2E::block( 'table_row', array( 'cells' => array( E2E::rich( '阅读' ), E2E::rich( '4' ), E2E::rich( '0' ) ) ) ), E2E::block( 'table_row', array( 'cells' => array( E2E::rich( '写作' ), E2E::rich( '2' ), E2E::rich( '7' ) ) ) ) ) ),
		$child,
		$text( 'heading_2', '数据库视图' ),
		$db( 'c0000000-0000-4000-8000-000000000101', '表格', 'table' ),
		$db( 'c0000000-0000-4000-8000-000000000102', '画廊', 'gallery', array( 'cover' => array( 'type' => 'page_cover' ) ) ),
		$db( 'c0000000-0000-4000-8000-000000000103', '看板', 'board', array( 'group_by' => array( 'type' => 'status', 'property_id' => 's', 'sort' => array( 'type' => 'manual' ) ) ) ),
		$db( 'c0000000-0000-4000-8000-000000000104', '列表', 'list' ),
	);
	$types  = array( 'Title' => 'title', 'Status' => 'status', 'Date' => 'date', 'Slug' => 'rich_text', 'Author' => 'people', 'Summary' => 'rich_text', 'Tags' => 'multi_select', 'Category' => 'select', 'Reading time' => 'number' );
	$schema = array_map( static fn( string $type ): array => array( 'type' => $type ), $types );
	E2E::mock( 'put', array( 'databases' => array( E2E::database( E2E::DB, $schema, array( 'title' => array( $rich( '我的博客' ) ) ) ) ) ) );
	E2E::add( E2E::page( $parent, '我的知识库：内容示例', array( 'Tags' => E2E::multi( '示例' ) ) ), $blocks );
	E2E::sync();
	$site = (string) getenv( 'NTWP_TEST_BASE_URL' );
	return array(
		'page'   => add_query_arg( 'p', E2E::post( $parent )->ID, $site . '/' ),
		'child'  => add_query_arg( 'p', E2E::post( $child['id'] )->ID, $site . '/' ),
		'blocks' => $site . '/wp-admin/post.php?action=edit&post=' . $copy,
		'admin'  => $site . '/wp-admin/admin.php?page=notion-to-wordpress',
	);
}
