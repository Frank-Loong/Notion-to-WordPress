<?php
declare(strict_types=1);

/**
 * One page with every kind of content, for tests/e2e/browser.js and for
 * checking a theme by eye. Prints the addresses as JSON.
 */
function e2e_showcase(): array {
	$file  = static fn( string $name ): array => array( 'type' => 'file', 'file' => array( 'url' => E2E::mock_origin() . '/files/' . $name . '?X-Amz-Algorithm=AWS4' ) );
	E2E::mock(
		'put',
		array(
			'files' => e2e_photos() + array(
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
		$text( 'callout', '标注可以包含图标、颜色和其他内容。', array( 'icon' => array( 'type' => 'emoji', 'emoji' => '💡' ), 'color' => 'yellow_background' ), array( $text( 'bulleted_list_item', '第一点' ), $text( 'bulleted_list_item', '第二点', array(), array( $text( 'bulleted_list_item', '嵌套内容' ) ) ) ) ),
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
	$views = E2E::id();
	E2E::set_option( 'embedded_database_tabs', 1 );
	E2E::add( E2E::page( $views, '写作计划', array( 'Tags' => E2E::multi( '示例' ) ) ), e2e_all_views() );
	E2E::sync();
	E2E::set_option( 'embedded_database_tabs', 0 );
	E2E::add( E2E::page( $views, '写作计划', array(), array( '__hidden' => true ) ) );
	$types = array( 'Title' => 'title', 'Status' => 'status', 'Date' => 'date', 'Slug' => 'rich_text', 'Author' => 'people', 'Summary' => 'rich_text', 'Tags' => 'multi_select', 'Category' => 'select', 'Reading time' => 'number' );
	$schema = array_map( static fn( string $type ): array => array( 'type' => $type ), $types );
	$schema['Status']['status'] = array( 'options' => array( array( 'name' => 'Published' ), array( 'name' => '已完成' ) ) );
	E2E::mock( 'put', array( 'databases' => array( E2E::database( E2E::DB, $schema, array( 'title' => array( $rich( '我的博客' ) ) ) ) ) ) );
	E2E::add( E2E::page( $parent, '我的知识库：内容示例', array( 'Tags' => E2E::multi( '示例' ) ) ), $blocks );
	E2E::sync();
	$site = (string) getenv( 'FOLDSHIP_TEST_BASE_URL' );
	return array(
		'page'   => add_query_arg( 'p', E2E::post( $parent )->ID, $site . '/' ),
		'views'  => add_query_arg( 'p', E2E::post( $views )->ID, $site . '/' ),
		'child'  => add_query_arg( 'p', E2E::post( $child['id'] )->ID, $site . '/' ),
		'placed' => add_query_arg( 'p', e2e_placed_database(), $site . '/' ),
		'blocks' => $site . '/wp-admin/post.php?action=edit&post=' . $copy,
		'admin'  => $site . '/wp-admin/admin.php?page=foldship',
	);
}

/** A page of the site itself, with 120 rows from Notion. */
function e2e_placed_database(): int {
	$id     = 'c0000000-0000-4000-8000-000000000106';
	$source = 'e0000000-0000-4000-8000-000000000106';
	$teas   = array( '龙井', '毛峰', '普洱', '铁观音', '大红袍', '正山小种' );
	$places = array( '杭州', '黄山', '云南', '安溪', '武夷山', '福建' );
	$rows   = array();
	for ( $i = 0; $i < 120; ++$i ) {
		$kind   = $i % 6;
		$rows[] = E2E::page(
			E2E::id(),
			$teas[ $kind ],
			array(),
			array(
				'parent'     => array( 'type' => 'data_source_id', 'database_id' => $id, 'data_source_id' => $source ),
				'properties' => array(
					'茶叶' => array( 'id' => 'title', 'type' => 'title', 'title' => E2E::rich( $teas[ $kind ] . ' ' . ( $i + 1 ) ) ),
					'产地' => array( 'id' => 'o', 'type' => 'select', 'select' => array( 'name' => $places[ $kind ], 'color' => array( 'green', 'blue', 'brown', 'orange', 'red', 'purple' )[ $kind ] ) ),
					'价格' => array( 'id' => 'n', 'type' => 'number', 'number' => 40 + ( $i * 37 ) % 260 ),
				),
			)
		);
	}
	$schema = array( '茶叶' => array( 'id' => 'title', 'type' => 'title' ), '产地' => array( 'id' => 'o', 'type' => 'select' ), '价格' => array( 'id' => 'n', 'type' => 'number', 'number' => array( 'format' => 'yuan' ) ) );
	E2E::mock(
		'put',
		array(
			'databases' => array( E2E::database( $id, $schema, array( 'title' => E2E::rich( '价目表' ) ) ) ),
			'sources'   => array( array( 'object' => 'data_source', 'id' => $source, 'properties' => $schema ) ),
			'pages'     => $rows,
			'views'     => array( array( 'id' => E2E::id(), 'object' => 'view', 'type' => 'table', 'parent' => array( 'type' => 'database_id', 'database_id' => $id ), 'data_source_id' => $source, 'configuration' => array( 'type' => 'table' ) ) ),
		)
	);
	E2E::set_option( 'placed_databases', array( str_replace( '-', '', $id ) ) );
	do_action( Foldship\Framework\Placed_Databases::REFRESH_HOOK );
	return (int) wp_insert_post( array( 'post_title' => '今日茶单', 'post_type' => 'page', 'post_status' => 'publish', 'post_content' => '<p>价格在 Notion 里更新，这里随之变化。</p>[foldship_database link="https://www.notion.so/' . str_replace( '-', '', $id ) . '"]' ) );
}

/** Blocks that need the script of the page, and one database with every kind of view. */
function e2e_all_views(): array {
	$rich   = static fn( string $value ): array => E2E::rich( $value )[0];
	$text   = static fn( string $type, string $value, array $more = array(), array $children = array() ): array => E2E::block( $type, array( 'rich_text' => E2E::rich( $value ) ) + $more, $children );
	$file   = static fn( string $name ): array => array( 'type' => 'file', 'file' => array( 'url' => E2E::mock_origin() . '/files/' . $name . '?X-Amz-Algorithm=AWS4' ) );
	$id     = 'c0000000-0000-4000-8000-000000000105';
	$source = 'e0000000-0000-4000-8000-000000000105';
	$option = static fn( string $name, string $color ): array => array( 'id' => md5( $name ), 'name' => $name, 'color' => $color );
	$states = array( $option( '未开始', 'gray' ), $option( '进行中', 'blue' ), $option( '已完成', 'green' ) );
	$kinds  = array( $option( '文章', 'blue' ), $option( '教程', 'orange' ), $option( '随笔', 'teal' ) );
	$schema = array(
		'名称'  => array( 'id' => 'title', 'type' => 'title', 'title' => array() ),
		'状态'  => array( 'id' => 's', 'type' => 'status', 'status' => array( 'options' => $states, 'groups' => array( array( 'name' => 'To-do', 'option_ids' => array( $states[0]['id'] ) ), array( 'name' => 'In progress', 'option_ids' => array( $states[1]['id'] ) ), array( 'name' => 'Complete', 'option_ids' => array( $states[2]['id'] ) ) ) ) ),
		'类型'  => array( 'id' => 'k', 'type' => 'select', 'select' => array( 'options' => $kinds ) ),
		'日期'  => array( 'id' => 'd', 'type' => 'date', 'date' => array() ),
		'字数'  => array( 'id' => 'n', 'type' => 'number', 'number' => array( 'format' => 'number_with_commas' ) ),
		'完成度' => array( 'id' => 'p', 'type' => 'number', 'number' => array( 'format' => 'percent' ) ),
		'地点'  => array( 'id' => 'l', 'type' => 'place', 'place' => array() ),
		'图片'  => array( 'id' => 'f', 'type' => 'files', 'files' => array() ),
	);
	$rows   = array(
		array( '春日阅读清单', 2, 0, '2026-01-12', '2026-01-20', 3200, 1, array( '杭州', 30.2741, 120.1551 ), 'dawn' ),
		array( 'Notion 模板入门', 2, 1, '2026-02-03', '2026-02-18', 5400, 1, array( '上海', 31.2304, 121.4737 ), 'sea' ),
		array( '城市散步笔记', 2, 2, '2026-02-22', '', 1800, 1, array( '苏州', 31.2989, 120.5853 ), 'forest' ),
		array( '用公式写作', 2, 1, '2026-03-09', '2026-03-27', 4100, 1, null, 'sea' ),
		array( '夏天的二十首歌', 1, 2, '2026-04-02', '2026-04-24', 900, 0.6, array( '南京', 32.0603, 118.7969 ), 'dawn' ),
		array( '搭建个人知识库', 1, 1, '2026-04-15', '2026-05-20', 6200, 0.45, array( '宁波', 29.8683, 121.544 ), 'forest' ),
		array( '年中回顾', 0, 0, '2026-06-01', '2026-06-12', 0, 0, null, 'dawn' ),
		array( '图表怎么选', 0, 1, '2026-06-08', '2026-07-03', 0, 0, null, 'sea' ),
	);
	$pages  = array();
	foreach ( $rows as list( $name, $state, $kind, $start, $end, $words, $share, $place, $image ) ) {
		$pages[] = E2E::page(
			E2E::id(),
			$name,
			array(),
			array(
				'parent'     => array( 'type' => 'data_source_id', 'database_id' => $id, 'data_source_id' => $source ),
				'cover'      => $file( $image . '.jpg' ),
				'properties' => array(
					'名称'  => array( 'id' => 'title', 'type' => 'title', 'title' => array( $rich( $name ) ) ),
					'状态'  => array( 'id' => 's', 'type' => 'status', 'status' => $states[ $state ] ),
					'类型'  => array( 'id' => 'k', 'type' => 'select', 'select' => $kinds[ $kind ] ),
					'日期'  => array( 'id' => 'd', 'type' => 'date', 'date' => array( 'start' => $start, 'end' => '' === $end ? null : $end ) ),
					'字数'  => array( 'id' => 'n', 'type' => 'number', 'number' => $words ),
					'完成度' => array( 'id' => 'p', 'type' => 'number', 'number' => $share ),
					'地点'  => array( 'id' => 'l', 'type' => 'place', 'place' => null === $place ? null : array( 'name' => $place[0], 'lat' => $place[1], 'lon' => $place[2], 'address' => null ) ),
					'图片'  => array( 'id' => 'f', 'type' => 'files', 'files' => array( array( 'name' => $image . '.jpg' ) + $file( $image . '.jpg' ) ) ),
				),
			)
		);
	}
	$show    = static fn( string ...$ids ): array => array_map( static fn( string $property ): array => array( 'property_id' => $property, 'visible' => in_array( $property, $ids, true ) ), array( 'title', 's', 'k', 'd', 'n', 'p', 'l', 'f' ) );
	$by      = static fn( string $type, string $property, array $more = array() ): array => array( 'type' => $type, 'property_id' => $property, 'sort' => array( 'type' => 'ascending' ), 'hide_empty_groups' => false ) + $more;
	$sum     = array( 'aggregator' => 'sum', 'property_id' => 'n' );
	$views   = array(
		array( '按类型', 'table', array( 'properties' => $show( 'title', 's', 'd', 'n', 'p', 'f' ), 'group_by' => $by( 'select', 'k' ) ) ),
		array( '进度', 'board', array( 'properties' => $show( 'title', 'k', 'd' ), 'group_by' => $by( 'status', 's', array( 'group_by' => 'option' ) ), 'cover' => array( 'type' => 'page_cover' ) ) ),
		array( '日历', 'calendar', array( 'properties' => $show( 'title', 'k' ), 'date_property_id' => 'd', 'view_range' => 'month', 'show_weekends' => true ) ),
		array( '排期', 'timeline', array( 'properties' => $show( 'title', 'k' ), 'date_property_id' => 'd', 'color_by' => true, 'preference' => array( 'zoom_level' => 'month' ) ) ),
		array( '清单', 'list', array( 'properties' => $show( 'title', 's', 'd' ) ) ),
		array( '每月字数', 'chart', array( 'chart_type' => 'column', 'x_axis' => $by( 'date', 'd', array( 'group_by' => 'month' ) ), 'y_axis' => $sum, 'stack_by' => $by( 'select', 'k' ), 'reference_lines' => array( array( 'value' => 5000, 'label' => '目标', 'color' => 'red', 'dash_style' => 'dash' ) ) ) ),
		array( '地图', 'map', array( 'properties' => $show( 'title', 'k' ), 'map_by' => 'l', 'height' => 'medium' ) ),
		array( '投稿', 'form', array( 'is_form_closed' => false ) ),
		array( '概览', 'dashboard', array( 'rows' => array( array( 'id' => 'r1', 'widgets' => array( array( 'view_id' => 'w1', 'width' => 3 ), array( 'view_id' => 'w2', 'width' => 9 ) ) ), array( 'id' => 'r2', 'widgets' => array( array( 'view_id' => 'w3', 'width' => 6 ), array( 'view_id' => 'w4', 'width' => 6 ) ) ) ) ) ),
	);
	$widgets = array(
		array( '总字数', 'chart', array( 'chart_type' => 'number', 'value' => $sum ) ),
		array( '字数趋势', 'chart', array( 'chart_type' => 'line', 'x_axis' => $by( 'date', 'd', array( 'group_by' => 'month' ) ), 'y_axis' => $sum, 'cumulative' => true, 'smooth_line' => true, 'height' => 'small' ) ),
		array( '类型分布', 'chart', array( 'chart_type' => 'donut', 'x_axis' => $by( 'select', 'k' ), 'y_axis' => array( 'aggregator' => 'count' ), 'height' => 'small' ) ),
		array( '平均字数', 'chart', array( 'chart_type' => 'bar', 'x_axis' => $by( 'select', 'k' ), 'y_axis' => array( 'aggregator' => 'average', 'property_id' => 'n' ), 'show_data_labels' => true ) ),
	);
	$items   = array();
	foreach ( array_merge( $views, $widgets ) as $index => list( $name, $type, $configuration ) ) {
		$is_widget = $index >= count( $views );
		$items[]   = array_merge(
			array( 'id' => $is_widget ? 'w' . ( $index - count( $views ) + 1 ) : E2E::id(), 'object' => 'view', 'name' => $name, 'type' => $type, 'url' => 'https://www.notion.so/' . $type, 'parent' => array( 'type' => 'database_id', 'database_id' => $id ), 'data_source_id' => 'dashboard' === $type ? null : $source, 'configuration' => array( 'type' => $type ) + $configuration ),
			$is_widget ? array( 'dashboard_view_id' => 'dashboard' ) : array()
		);
	}
	E2E::mock(
		'put',
		array(
			'databases' => array( E2E::database( $id, $schema, array( 'title' => array( $rich( '写作计划' ) ) ) ) ),
			'sources'   => array( array( 'object' => 'data_source', 'id' => $source, 'properties' => $schema ) ),
			'pages'     => $pages,
			'views'     => $items,
			'files'     => array( 'demo.html' => array( 'type' => 'text/html', 'base64' => base64_encode( "<!doctype html>\n<title>Demo</title>\n<p id=\"a\">[gallery] &lt;b&gt;</p>\nhttps://example.com/\n<script>document.body.style.background = 'rgb(200, 230, 255)'; try { parent.document.title = 'ESCAPED'; } catch (e) {}</script>" ) ) ),
		)
	);
	$cells = static fn( string ...$texts ): array => E2E::block( 'table_row', array( 'cells' => array_map( static fn( string $cell ): array => '' === $cell ? array() : array( $rich( $cell ) ), $texts ) ) );
	$block = E2E::block( 'child_database', array( 'title' => '写作计划' ) );
	return array(
		array_merge( $block, array( 'id' => $id ) ),
		$text( 'heading_2', '标签页' ),
		E2E::block(
			'tab',
			array(),
			array(
				$text( 'paragraph', '安装', array( 'icon' => array( 'type' => 'emoji', 'emoji' => '📦' ) ), array( E2E::p( '上传插件的 ZIP 文件并启用。' ) ) ),
				$text( 'paragraph', '配置', array( 'icon' => array( 'type' => 'emoji', 'emoji' => '🔧' ) ), array( E2E::p( '粘贴集成密钥和数据库链接。' ), $text( 'code', "graph LR\n  A[Notion] --> B[WordPress]", array( 'language' => 'mermaid' ) ) ) ),
			)
		),
		$text( 'heading_2', '合并单元格' ),
		E2E::block( 'table', array( 'has_column_header' => true, 'merged_cells' => array( array( 'row_index' => 0, 'column_index' => 1, 'row_span' => 1, 'column_span' => 2 ), array( 'row_index' => 1, 'column_index' => 0, 'row_span' => 2, 'column_span' => 1 ) ) ), array( $cells( '季度', '产量', '' ), $cells( '上半年', '一月', '4' ), $cells( '', '二月', '7' ) ) ),
		$text( 'heading_2', '嵌入的 HTML 和外链图片' ),
		E2E::block( 'embed', array( 'url' => $file( 'demo.html' )['file']['url'] ) ),
		E2E::block( 'image', array( 'type' => 'external', 'external' => array( 'url' => E2E::mock_origin() . '/files/forest.jpg' ) ) ),
	);
}

/** Three drawn landscapes, so that no picture belongs to somebody else. */
function e2e_photos(): array {
	$draw = static function ( array $sky, array $sun, array $hills, bool $boat = false ): array {
		$width  = 2400;
		$height = 1350;
		$image  = imagecreatetruecolor( $width, $height );
		$color  = static fn( array $rgb ): int => (int) imagecolorallocate( $image, ...$rgb );
		foreach ( range( 0, $height - 1 ) as $y ) {
			imageline( $image, 0, $y, $width, $y, $color( array_map( static fn( int $a, int $b ): int => (int) ( $a + ( $b - $a ) * $y / $height ), ...$sky ) ) );
		}
		imagefilledellipse( $image, $sun[0], $sun[1], $sun[2], $sun[2], $color( $sun[3] ) );
		foreach ( $hills as $index => list( $level, $swing, $waves, $rgb ) ) {
			if ( $boat && count( $hills ) - 1 === $index ) {
				// The icon of the plugin: a sheet of paper, folded into a boat.
				$fold = static fn( array $points, array $paper ) => imagefilledpolygon( $image, array_merge( ...array_map( static fn( array $point ): array => array( 760 + $point[0] * 7, 350 + $point[1] * 7 ), $points ) ), $color( $paper ) );
				$fold( array( array( 64, 26 ), array( 39, 71 ), array( 64, 81 ) ), array( 255, 255, 255 ) );
				$fold( array( array( 64, 26 ), array( 64, 81 ), array( 89, 71 ) ), array( 255, 217, 207 ) );
				$fold( array( array( 12, 58 ), array( 64, 78 ), array( 64, 98 ), array( 35, 98 ) ), array( 255, 234, 228 ) );
				$fold( array( array( 116, 58 ), array( 64, 78 ), array( 64, 98 ), array( 93, 98 ) ), array( 255, 255, 255 ) );
			}
			$points = array( 0, $height );
			foreach ( range( 0, $width, 20 ) as $x ) {
				array_push( $points, $x, (int) ( $level + $swing * sin( $x / $width * $waves * M_PI + $index * 1.7 ) + $swing / 3 * sin( $x / $width * $waves * 2.6 * M_PI ) ) );
			}
			array_push( $points, $width, $height );
			imagefilledpolygon( $image, $points, $color( $rgb ) );
		}
		ob_start();
		imagejpeg( imagescale( $image, 1200, 675 ), null, 85 );
		return array( 'type' => 'image/jpeg', 'base64' => base64_encode( (string) ob_get_clean() ) );
	};
	return array(
		'dawn.jpg'   => $draw( array( array( 255, 176, 136 ), array( 255, 232, 200 ) ), array( 1700, 560, 300, array( 255, 246, 226 ) ), array( array( 760, 120, 3, array( 226, 142, 138 ) ), array( 920, 90, 4, array( 168, 98, 126 ) ), array( 1110, 70, 3, array( 96, 62, 104 ) ) ) ),
		'sea.jpg'    => $draw( array( array( 150, 208, 226 ), array( 232, 244, 240 ) ), array( 560, 330, 220, array( 255, 250, 224 ) ), array( array( 880, 14, 9, array( 96, 172, 200 ) ), array( 1000, 20, 7, array( 46, 128, 170 ) ) ), true ),
		'forest.jpg' => $draw( array( array( 206, 226, 196 ), array( 246, 244, 220 ) ), array( 1240, 420, 240, array( 255, 250, 230 ) ), array( array( 700, 130, 2, array( 150, 190, 150 ) ), array( 880, 110, 3, array( 88, 146, 118 ) ), array( 1080, 80, 4, array( 38, 92, 82 ) ) ) ),
	);
}
