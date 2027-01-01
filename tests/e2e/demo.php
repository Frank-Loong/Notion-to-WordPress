<?php
declare(strict_types=1);

/**
 * A small blog about paper boats, for the pictures in the documentation. See demo.js.
 *
 * The site is not connected yet, because the recording begins with that.
 *
 * @param string $language "en" or "zh".
 * @return array<string, string> What demo.js types and opens.
 */
function e2e_demo( string $language ): array {
	$is_english = 'en' === $language;
	$say        = static fn( string $english, string $chinese ): string => $is_english ? $english : $chinese;
	if ( $is_english ) {
		E2E::$words = array(
			'春日阅读清单'    => 'Spring reading list',
			'Notion 模板入门' => 'Templates, step by step',
			'城市散步笔记'    => 'Notes from a city walk',
			'用公式写作'      => 'Writing with formulas',
			'夏天的二十首歌'  => 'Twenty songs of summer',
			'搭建个人知识库'  => 'A knowledge base of my own',
			'年中回顾'        => 'Half the year in review',
			'图表怎么选'      => 'Which chart, and when',
			'写作计划'        => 'Writing plan',
			'每月字数'        => 'Words per month',
			'字数趋势'        => 'Words so far',
			'平均字数'        => 'Average length',
			'类型分布'        => 'Kinds of posts',
			'总字数'          => 'Words in total',
			'按类型'          => 'By kind',
			'未开始'          => 'Idea',
			'进行中'          => 'Writing',
			'已完成'          => 'Done',
			'完成度'          => 'Progress',
			'名称'            => 'Name',
			'状态'            => 'Status',
			'类型'            => 'Kind',
			'日期'            => 'Dates',
			'字数'            => 'Words',
			'地点'            => 'Place',
			'图片'            => 'Picture',
			'文章'            => 'Essay',
			'教程'            => 'Guide',
			'随笔'            => 'Notes',
			'进度'            => 'Board',
			'日历'            => 'Calendar',
			'排期'            => 'Timeline',
			'清单'            => 'List',
			'地图'            => 'Map',
			'投稿'            => 'Submit',
			'概览'            => 'Dashboard',
			'目标'            => 'Goal',
			'杭州'            => 'Hangzhou',
			'上海'            => 'Shanghai',
			'苏州'            => 'Suzhou',
			'南京'            => 'Nanjing',
			'宁波'            => 'Ningbo',
		);
	}
	E2E::reset(
		array(
			'notion_api_key'         => '',
			'databases'              => array(),
			'plugin_language'        => $is_english ? 'en_US' : 'zh_CN',
			'embedded_database_tabs' => 1,
			'webhook_signature_verification' => 1,
		)
	);
	wp_update_user( array( 'ID' => 1, 'display_name' => $say( 'Robin', '小舟' ) ) );
	wp_update_term( (int) get_option( 'default_category' ), 'category', array( 'name' => $say( 'Making', '手工' ) ) );
	update_option( 'WPLANG', $say( '', 'zh_CN' ) );
	update_option( 'blogname', $say( 'Paper Boat', '纸船笔记' ) );
	update_option( 'date_format', $say( 'F j, Y', 'Y 年 n 月 j 日' ) );

	$rich  = static fn( string $text, array $annotations = array() ): array => E2E::rich( $text, $annotations )[0];
	$math  = static fn( string $formula ): array => array( 'type' => 'equation', 'plain_text' => $formula, 'equation' => array( 'expression' => $formula ) );
	$file  = static fn( string $name ): array => array( 'type' => 'file', 'file' => array( 'url' => E2E::mock_origin() . "/files/$name.jpg?X-Amz-Algorithm=AWS4" ) );
	$text  = static fn( string $type, string $text, array $more = array(), array $children = array() ): array => E2E::block( $type, array( 'rich_text' => E2E::rich( $text ) ) + $more, $children );
	$row   = static fn( string ...$cells ): array => E2E::block( 'table_row', array( 'cells' => array_map( static fn( string $cell ): array => E2E::rich( $cell ), $cells ) ) );
	$todo  = static fn( string $task, bool $done ): array => $text( 'to_do', $task, array( 'checked' => $done ) );
	$emoji = static fn( string $icon ): array => array( 'icon' => array( 'type' => 'emoji', 'emoji' => $icon ) );
	$post  = static function ( string $title, string $cover, string $tag, int $days, array $blocks ) use ( $file ): string {
		return E2E::add(
			E2E::page(
				E2E::id(),
				$title,
				array(
					'Tags' => E2E::multi( $tag ),
					'Date' => array( 'id' => 'date', 'type' => 'date', 'date' => array( 'start' => gmdate( 'Y-m-d', time() - $days * DAY_IN_SECONDS ), 'end' => null ) ),
				),
				array( 'cover' => $file( $cover ) )
			),
			$blocks
		);
	};

	$short = array(
		array( 'A desk by the window', '窗边的书桌', 'dawn' ),
		array( 'Letters I never sent', '没有寄出的信', 'forest' ),
		array( 'What the tide brings', '潮水带来什么', 'sea' ),
		array( 'Bread on a Sunday', '周日的面包', 'dawn' ),
		array( 'Seven kinds of green', '七种绿色', 'forest' ),
		array( 'The slow train north', '北上的慢车', 'dawn' ),
		array( 'Rain, second draft', '雨，第二稿', 'sea' ),
		array( 'Learning to whittle', '学做木工', 'forest' ),
	);
	E2E::mock( 'put', array( 'files' => e2e_photos(), 'databases' => array( E2E::database( E2E::DB, array( 'Title' => array( 'type' => 'title' ), 'Status' => array( 'type' => 'select', 'select' => array( 'options' => array( array( 'name' => 'Published' ), array( 'name' => 'Draft' ) ) ) ), 'Tags' => array( 'type' => 'multi_select' ), 'Date' => array( 'type' => 'date' ) ), array( 'title' => array( $rich( $say( 'Paper Boat', '纸船笔记' ) ) ) ) ) ), 'latency' => 60 ) );
	foreach ( $short as $index => $titles ) {
		$post( $titles[ $is_english ? 0 : 1 ], $titles[2], $say( 'Notes', '随笔' ), 10 + $index, array( E2E::p( $say( 'A few lines for later.', '先写几行。' ) ) ) );
	}

	$article = $post(
		$say( 'A field guide to paper boats', '纸船折法指南' ),
		'sea',
		$say( 'Guide', '教程' ),
		1,
		array(
			E2E::p( $say( 'One sheet, five steps, no glue. This is how to fold a boat that floats, and why it does.', '一张纸，五步，不用胶水。这里介绍怎样折出一只能浮起来的船，以及它为什么能浮。' ) ),
			$text( 'callout', $say( 'Use fresh printer paper. It holds a crease and takes a while to soak.', '用新的打印纸。折痕清楚，也不容易湿透。' ), $emoji( '💡' ) + array( 'color' => 'yellow_background' ) ),
			$text( 'heading_2', $say( 'Fold it', '动手折' ) ),
			E2E::block(
				'column_list',
				array(),
				array(
					E2E::block( 'column', array( 'width_ratio' => 0.5 ), array( E2E::block( 'image', $file( 'sea' ) + array( 'caption' => E2E::rich( $say( 'Ready to sail', '准备出发' ) ) ) ) ) ),
					E2E::block( 'column', array( 'width_ratio' => 0.5 ), array( $todo( $say( 'Fold the sheet in half', '把纸对折' ), true ), $todo( $say( 'Fold the corners to the middle', '两角折向中线' ), true ), $todo( $say( 'Turn up both edges', '翻起下边两侧' ), true ), $todo( $say( 'Open the hat into a square', '撑开，压成方形' ), false ), $todo( $say( 'Pull the two points apart', '拉开两个尖角' ), false ) ) ),
				)
			),
			$text( 'heading_2', $say( 'Why it floats', '为什么能浮' ) ),
			E2E::block( 'paragraph', array( 'rich_text' => array( $rich( $say( 'A boat floats when the water it pushes aside, ', '排开的水重 ' ) ), $math( '\\rho V' ), $rich( $say( ', weighs as much as the boat. For a sheet of A4 that means:', ' 等于船重时，船就能浮起来。一张 A4 纸折成的船：' ) ) ) ) ),
			E2E::block( 'equation', array( 'expression' => 'm_{\\max} = \\rho \\, l \\, w \\, d = 1\\,\\tfrac{\\mathrm{g}}{\\mathrm{cm}^3} \\cdot 12\\,\\mathrm{cm} \\cdot 5\\,\\mathrm{cm} \\cdot 2\\,\\mathrm{cm} = 120\\,\\mathrm{g}' ) ),
			$text( 'code', $say( "// Sizes in centimetres, result in grams\nconst load = (length, width, depth) => length * width * depth;\n\nconsole.log(`\${load(12, 5, 2)} g`); // 120 g", "// 尺寸单位为厘米，结果单位为克\nconst load = (length, width, depth) => length * width * depth;\n\nconsole.log(`\${load(12, 5, 2)} g`); // 120 g" ), array( 'language' => 'javascript' ) ),
			$text( 'code', $say( "graph LR\n  A[Fold] --> B{Does it float?}\n  B -->|Yes| C[Set sail]\n  B -->|No| D[Try thicker paper]\n  D --> A", "graph LR\n  A[折纸] --> B{能浮吗?}\n  B -->|能| C[出发]\n  B -->|不能| D[换厚一点的纸]\n  D --> A" ), array( 'language' => 'mermaid' ) ),
			$text( 'toggle', $say( 'And if it rains?', '下雨怎么办？' ), array(), array( E2E::p( $say( 'Rub a candle over the paper before folding.', '折之前用蜡烛涂一遍。' ) ) ) ),
		)
	);
	$views   = $post( $say( 'Writing plan', '写作计划' ), 'forest', $say( 'Notes', '随笔' ), 3, array_slice( e2e_all_views(), 0, 1 ) );
	return array(
		'key'     => 'ntn_' . str_repeat( 'paperboat', 5 ),
		'link'    => 'https://www.notion.so/' . str_replace( '-', '', E2E::DB ),
		'article' => $article,
		'views'   => $views,
	);
}
