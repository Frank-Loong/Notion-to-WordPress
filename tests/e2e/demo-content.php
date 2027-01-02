<?php
declare(strict_types=1);

/**
 * The sample content: a blog about paper boats, in English and Chinese. It shows every kind of
 * content, and is used for the pictures of the documentation, the demo in WordPress Playground,
 * and the Notion templates.
 *
 * Nothing in it depends on WordPress or on the other tests. Addresses are placeholders:
 * {{file:name}} for a file, and {{page:key}} or {{page:key#block}} for a page or a block.
 */

/**
 * Text as Notion stores it, from **bold**, *italic*, __underlined__, ~~struck~~, `code`, ==marked==, {red|colored},
 * $formula$, [links](address), and mentions of a date, [[2026-10-02]], or of a page, [[key|title]].
 */
function e2e_demo_text( string $text ): array {
	$parts  = preg_split( '/(\*\*.+?\*\*|\*.+?\*|__.+?__|~~.+?~~|`.+?`|==.+?==|\$.+?\$|\[\[.+?\]\]|\{[a-z]+\|.+?\}|\[.+?\]\(.+?\))/u', $text, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY );
	$styles = array( '**' => 'bold', '__' => 'underline', '~~' => 'strikethrough', '==' => 'mark', '*' => 'italic', '`' => 'code' );
	return array_map(
		static function ( string $part ) use ( $styles ): array {
			$item = static fn( string $content, array $annotations = array(), ?string $href = null ): array => array(
				'type'        => 'text',
				'text'        => array( 'content' => $content, 'link' => null === $href ? null : array( 'url' => $href ) ),
				'annotations' => $annotations,
				'plain_text'  => $content,
				'href'        => $href,
			);
			if ( preg_match( '/^\[\[(\d{4}-\d\d-\d\d)\]\]$/', $part, $match ) ) {
				return array( 'type' => 'mention', 'mention' => array( 'type' => 'date', 'date' => array( 'start' => $match[1], 'end' => null ) ), 'plain_text' => $match[1], 'annotations' => array(), 'href' => null );
			}
			if ( preg_match( '/^\[\[(.+)\|(.+)\]\]$/u', $part, $match ) ) {
				return array( 'type' => 'mention', 'mention' => array( 'type' => 'page', 'page' => array( 'id' => "{{id:$match[1]}}" ) ), 'plain_text' => $match[2], 'annotations' => array(), 'href' => "{{page:$match[1]}}" );
			}
			if ( preg_match( '/^\{([a-z]+)\|(.+)\}$/u', $part, $match ) ) {
				return $item( $match[2], array( 'color' => $match[1] ) );
			}
			if ( preg_match( '/^\[(.+)\]\((.+)\)$/u', $part, $match ) ) {
				return $item( $match[1], array(), $match[2] );
			}
			if ( preg_match( '/^\$(.+)\$$/u', $part, $match ) ) {
				return array( 'type' => 'equation', 'equation' => array( 'expression' => $match[1] ), 'plain_text' => $match[1], 'annotations' => array(), 'href' => null );
			}
			foreach ( $styles as $mark => $style ) {
				$length = strlen( $mark );
				if ( strlen( $part ) > 2 * $length && 0 === strpos( $part, $mark ) && substr( $part, -$length ) === $mark ) {
					return $item( substr( $part, $length, -$length ), 'mark' === $style ? array( 'color' => 'yellow_background' ) : array( $style => true ) );
				}
			}
			return $item( $part );
		},
		$parts
	);
}

/**
 * @param string $language "en" or "zh".
 * @return array<string, mixed> The pages with their blocks, and the database of the fleet.
 */
function e2e_demo_content( string $language ): array {
	$say = static fn( string $english, string $chinese ): string => 'en' === $language ? $english : $chinese;

	$block  = static fn( string $type, array $data = array(), array $children = array(), string $key = '' ): array => array( 'type' => $type, 'data' => $data, 'children' => $children, 'key' => $key );
	$text   = static fn( string $type, string $english, string $chinese, array $data = array(), array $children = array(), string $key = '' ): array => $block( $type, array( 'rich_text' => e2e_demo_text( $say( $english, $chinese ) ) ) + $data, $children, $key );
	$p      = static fn( string $english, string $chinese, array $data = array() ): array => $text( 'paragraph', $english, $chinese, $data );
	$h      = static fn( string $english, string $chinese, string $key = '', int $level = 2 ): array => $text( "heading_$level", $english, $chinese, array(), array(), $key );
	$li     = static fn( string $english, string $chinese, array $children = array() ): array => $text( 'bulleted_list_item', $english, $chinese, array(), $children );
	$step   = static fn( string $english, string $chinese, array $children = array() ): array => $text( 'numbered_list_item', $english, $chinese, array(), $children );
	$todo   = static fn( string $english, string $chinese, bool $is_done ): array => $text( 'to_do', $english, $chinese, array( 'checked' => $is_done ) );
	$note   = static fn( string $emoji, string $color, string $english, string $chinese, array $children = array() ): array => $text( 'callout', $english, $chinese, array( 'icon' => array( 'type' => 'emoji', 'emoji' => $emoji ), 'color' => $color . '_background' ), $children );
	$file   = static fn( string $type, string $name, string $english = '', string $chinese = '' ): array => $block( $type, array( 'type' => 'file', 'file' => array( 'url' => "{{file:$name}}" ), 'caption' => '' === $english ? array() : e2e_demo_text( $say( $english, $chinese ) ) ) );
	$code   = static fn( string $code_language, string $code, string $caption = '' ): array => $block( 'code', array( 'language' => $code_language, 'rich_text' => array( array( 'type' => 'text', 'text' => array( 'content' => $code ), 'plain_text' => $code, 'annotations' => array(), 'href' => null ) ), 'caption' => '' === $caption ? array() : e2e_demo_text( $caption ) ) );
	$column = static fn( array ...$columns ): array => $block( 'column_list', array(), array_map( static fn( array $blocks ): array => $block( 'column', array( 'width_ratio' => 1 / count( $columns ) ), $blocks ), $columns ) );
	$table  = static fn( array ...$rows ): array => $block( 'table', array( 'table_width' => count( $rows[0] ), 'has_column_header' => true, 'has_row_header' => false ), array_map( static fn( array $row ): array => $block( 'table_row', array( 'cells' => array_map( 'e2e_demo_text', $row ) ) ), $rows ) );

	// Every kind of block on one page.
	$paper = static fn( string $english, string $chinese, string $color ): array => array( $text( 'callout', $english, $chinese, array( 'icon' => array( 'type' => 'emoji', 'emoji' => '⛵' ), 'color' => $color . '_background' ) ) );
	$tab   = static fn( string $emoji, string $english, string $chinese, array ...$blocks ): array => $text( 'paragraph', $english, $chinese, array( 'icon' => array( 'type' => 'emoji', 'emoji' => $emoji ) ), $blocks );
	$rule  = static fn(): array => array( $text( 'callout', '**Synced block.** Change it here, and every copy follows.', '**同步块**，改一处，处处都变。', array( 'icon' => array( 'type' => 'emoji', 'emoji' => '🔁' ), 'color' => 'red_background' ) ) );
	$view  = static fn( string $name, string $english, string $chinese ): array => $block( 'linked', array( 'view' => $name, 'title' => $say( $english, $chinese ) ) );
	$all   = array(
		$note( '⛵', 'blue', 'This page is written in Notion. Foldship made it a WordPress post: **the text, the media, the math, and all ten database views**.', '这一页写在 Notion 里，由 Foldship 变成 WordPress 文章：**文字、媒体、公式，还有全部十种数据库视图**。' ),
		$block( 'table_of_contents', array( 'color' => 'gray' ) ),

		$h( 'Text', '文字', 'text' ),
		$p( '**Bold**, *italic*, __underlined__, ~~struck out~~, `code`, a [link](https://www.youtube.com/watch?v=dQw4w9WgXcQ), $E = mc^2$, {red|red}, {blue|blue}, {green|green}, and ==highlighted==.', '**粗体**、*斜体*、__下划线__、~~删除线~~、`行内代码`、[链接](https://www.youtube.com/watch?v=dQw4w9WgXcQ)、$E = mc^2$、{red|红色}、{blue|蓝色}、{green|绿色}，还有==高亮==。' ),
		$p( 'Mention a page, [[log|The launch log]], or a date, [[2026-10-02]].', '提到一个页面：[[log|下水记录]]，或者一个日期：[[2026-10-02]]。' ),
		$p( 'A whole paragraph in color.', '整段都可以有颜色。', array( 'color' => 'purple_background' ) ),
		$text( 'quote', 'A quote. *We’re gonna need a bigger boat.*', '引用。*我们需要一艘更大的船。*' ),
		$note( '💡', 'yellow', 'A callout, with more blocks inside:', '标注，里面还能放别的区块：', array( $li( 'a list', '列表' ), $li( 'or anything else', '或者任何内容' ) ) ),
		$h( 'Heading 1', '一级标题', '', 1 ),
		$h( 'Heading 2', '二级标题' ),
		$h( 'Heading 3', '三级标题', '', 3 ),
		$h( 'Heading 4', '四级标题', '', 4 ),
		$block( 'divider' ),

		$h( 'Lists', '列表', 'lists' ),
		$column(
			array( $li( 'Bullets', '项目符号', array( $li( 'inside bullets', '里面还有一层', array( $li( 'as deep as you like', '想嵌多深都行' ) ) ) ) ), $li( 'Paper', '纸' ), $li( 'Water', '水' ) ),
			array( $step( 'Numbers', '编号', array( $step( 'then letters', '接着是字母', array( $step( 'then numerals', '再是罗马数字' ) ) ) ) ), $step( 'Fold', '折' ), $step( 'Float', '放' ) )
		),
		$todo( 'A to-do that is done', '做完的待办', true ),
		$todo( 'A to-do that is not', '没做完的待办', false ),
		$text( 'toggle', 'A toggle', '折叠列表', array(), array( $p( 'The cake is a lie.', '蛋糕是个谎言。' ) ) ),
		$text( 'heading_3', 'A toggle heading', '折叠标题', array( 'is_toggleable' => true ), array( $p( 'A whole chapter fits in here.', '这里能放下一整章。' ) ) ),

		$h( 'Layout', '布局', 'layout' ),
		$column( $paper( 'Three', '三栏', 'red' ), $paper( 'in a row', '并排摆放', 'yellow' ), $paper( 'or a stack, on a phone', '手机上叠成一列', 'green' ) ),
		$block( 'tab', array(), array(
			$tab( '📄', 'Tabs', '标签页', $p( 'Each tab holds its own blocks. Click the next one.', '每个标签里都有自己的内容。点点下一个。' ) ),
			$tab( '🕯️', 'Wax', '打蜡', $p( 'Rub a candle over the paper before you fold it.', '折之前，先用蜡烛在纸上涂一遍。' ) ),
			$tab( '🌊', 'Launch', '下水', $p( 'Bow first. Then let go.', '船头朝前，然后松手。' ) ),
		) ),
		array( 'key' => 'synced' ) + $block( 'synced_block', array( 'synced_from' => null ), $rule() ),
		$block( 'synced_block', array( 'synced_from' => array( 'type' => 'block_id', 'block_id' => '{{id:all#synced}}' ) ), $rule() ),
		array( 'data' => array( 'table_width' => 3, 'has_column_header' => true, 'has_row_header' => true ) ) + $table(
			array( $say( 'A table', '表格' ), $say( 'Floats', '能浮' ), $say( 'Sinks', '会沉' ) ),
			array( $say( 'Paper', '纸' ), $say( 'for an hour', '一小时' ), $say( 'after that', '之后' ) ),
			array( $say( 'A door', '门板' ), $say( '==always==', '==一直能==' ), $say( 'room for ~~two~~ one', '只够~~两个~~一个人' ) )
		),

		$h( 'Code, math, and diagrams', '代码、公式和图表', 'code' ),
		$code( 'python', $say( "def launch(boat):\n    while boat.floats:  # about an hour\n        boat.sail()\n    return \"floats on my machine\"", "def launch(boat):\n    while boat.floats:  # 大约一小时\n        boat.sail()\n    return \"在我电脑上能浮\"" ), $say( 'Code with colors, and a button to copy it', '代码有高亮，还能一键复制' ) ),
		$column(
			array( $block( 'equation', array( 'expression' => 'F_b = \\rho g \\int_V \\mathrm{d}V' ) ) ),
			array( $block( 'equation', array( 'expression' => '\\ce{2H2 + O2 -> 2H2O}' ) ) )
		),
		$code( 'mermaid', $say( "graph LR\n  A[Notion] --> B{Changed?}\n  B -->|Yes| C[Foldship]\n  C --> D[WordPress]\n  B -->|No| E[Nap]", "graph LR\n  A[Notion] --> B{有改动?}\n  B -->|有| C[Foldship]\n  C --> D[WordPress]\n  B -->|没有| E[打盹]" ) ),

		$h( 'Pictures and files', '图片和文件', 'media' ),
		$column(
			array( $file( 'image', 'forest.jpg', 'An image, kept in your media library', '图片，存进你的媒体库' ) ),
			array( $file( 'video', 'voyage.mp4', 'A video', '视频' ) )
		),
		$file( 'audio', 'horn.mp3', 'Audio: a very small ship', '音频：一艘很小的船' ),
		array( 'data' => array( 'name' => 'ducks.csv' ) + $file( 'file', 'ducks.csv' )['data'] ) + $file( 'file', 'ducks.csv' ),
		$file( 'pdf', 'paper-boat.pdf', 'A PDF, to read right here', 'PDF，直接在页面里看' ),

		$h( 'Links and embeds', '链接和嵌入', 'embeds' ),
		$block( 'bookmark', array( 'url' => $say( 'https://en.wikipedia.org/wiki/Ship_of_Theseus', 'https://zh.wikipedia.org/wiki/忒修斯之船' ), 'caption' => e2e_demo_text( $say( 'A bookmark. Replace every plank: is it still the same boat?', '书签。木板全换了一遍，还是原来那条船吗？' ) ) ) ),
		$block( 'embed', array( 'type' => 'file', 'url' => '{{file:pond.html}}', 'caption' => e2e_demo_text( $say( 'An embedded HTML file. Click the water!', '嵌入的 HTML 文件。点一下水面！' ) ) ) ),
		$block( 'video', array( 'type' => 'external', 'external' => array( 'url' => 'https://www.youtube.com/watch?v=jNQXAC9IVRw' ), 'caption' => e2e_demo_text( $say( 'The first video on YouTube. 19 seconds, and it changed everything', 'YouTube 上的第一个视频，只有 19 秒' ) ) ) ),
		$block( 'embed', array( 'url' => 'https://open.spotify.com/track/2JzZzZUQj3Qff7wapcbKjc', 'caption' => e2e_demo_text( $say( 'Spotify. Every 10 minutes: see you again', 'Spotify。每 10 分钟，see you again' ) ) ) ),
		$block( 'link_to_page', array( 'type' => 'page_id', 'page_id' => '{{id:story}}' ) ),
		$block( 'child_page', array( 'title' => $say( 'A subpage, which becomes a page of its own', '子页面，会成为独立的页面' ) ), array( $block( 'breadcrumb' ), $p( 'The line above is a breadcrumb. It knows the way back.', '上面那一行是面包屑，顺着它就能回去。' ), $p( 'Or jump straight to [the lists]({{page:all#lists}}).', '也可以直接跳到[列表]({{page:all#lists}})那一节。' ) ), 'margin' ),

		$h( 'One database, ten views', '一个数据库，十种视图', 'views' ),
		$p( 'These are linked views of the fleet from [the launch log]({{page:log}}). Filters, sorting, and colors come from Notion.', '下面都是[下水记录]({{page:log}})里那支船队的关联视图。筛选、排序和颜色都来自 Notion。' ),
		$view( 'gallery', 'Gallery', '画廊' ),
		$view( 'board', 'Board', '看板' ),
		$view( 'table', 'Table', '表格' ),
		$view( 'list', 'List', '列表' ),
		$view( 'calendar', 'Calendar', '日历' ),
		$view( 'timeline', 'Timeline', '时间线' ),
		$view( 'chart', 'Chart', '图表' ),
		$view( 'map', 'Map', '地图' ),
		$view( 'dashboard', 'Dashboard', '仪表盘' ),
		$block( 'form', array( 'title' => $say( 'Form', '表单' ) ) ),

		$h( 'Every kind of property', '各种属性', 'properties' ),
		$block( 'crew' ),
		$note( '👉', 'green', 'Your turn: change a line in Notion and sync, as in [this page]({{page:edit}}).', '该你了：在 Notion 里改一行字再同步，就像[这一页]({{page:edit}})说的那样。' ),
	);

	$guide = array(
		$p( 'One sheet, four folds, no glue. Here is how to make a boat that floats, why it does, and [what sinks it]({{page:guide#sink}}).', '一张纸，四步，不用胶水。这里讲怎样折一只能浮的船、它为什么能浮，以及[它怎么沉]({{page:guide#sink}})。' ),
		$note( '💡', 'yellow', 'Use **fresh printer paper**. It holds a crease and takes a while to soak.', '用**新的打印纸**。折痕清楚，也不容易湿透。' ),
		$h( 'Fold it', '动手折', 'fold' ),
		$column(
			array( $file( 'image', 'fold-1.jpg', '**1.** Fold the sheet in half', '**1.** 把纸对折' ) ),
			array( $file( 'image', 'fold-2.jpg', '**2.** Corners to the middle', '**2.** 两角折向中线' ) ),
			array( $file( 'image', 'fold-3.jpg', '**3.** Brims up, you have a hat', '**3.** 翻起下边，得到一顶帽子' ) ),
			array( $file( 'image', 'fold-4.jpg', '**4.** Flatten it, pull it open', '**4.** 压平，再拉开' ) )
		),
		$todo( 'Write a name on the hull', '在船身写上名字', true ),
		$todo( 'Check the wind', '看看风向', true ),
		$todo( 'Say goodbye', '和它道别', false ),
		$h( 'Why it floats', '为什么能浮', 'why' ),
		$p( 'A boat floats when the water it pushes aside, $\rho V$, weighs as much as the boat and everything in it. For A4 that means:', '排开的水重 $\rho V$ 等于船和货物的总重时，船就浮着。用 A4 纸折的船：' ),
		$block( 'equation', array( 'expression' => 'm_{\max} = \rho \, l \, w \, d = 1\,\tfrac{\mathrm{g}}{\mathrm{cm}^3} \cdot 12\,\mathrm{cm} \cdot 5\,\mathrm{cm} \cdot 2\,\mathrm{cm} = 120\,\mathrm{g}' ) ),
		$code( 'javascript', $say( "// Sizes in centimetres, result in grams\nconst load = (length, width, depth) => length * width * depth;\n\nconsole.log(`\${load(12, 5, 2)} g`); // 120 g, or 24 sugar cubes", "// 尺寸单位为厘米，结果单位为克\nconst load = (length, width, depth) => length * width * depth;\n\nconsole.log(`\${load(12, 5, 2)} g`); // 120 克，约 24 块方糖" ) ),
		$h( 'What sinks it', '它怎么沉', 'sink' ),
		$p( 'Water creeps into the paper and pulls the fibres apart. Wax keeps it out.', '水钻进纸里，把纤维一根根拆开。蜡能把水挡在外面。' ),
		$table(
			array( $say( 'Paper', '纸' ), $say( 'Afloat for', '能浮多久' ), $say( 'Verdict', '评价' ) ),
			array( $say( 'Receipt', '购物小票' ), $say( '1 minute', '1 分钟' ), $say( 'A brave idea', '勇气可嘉' ) ),
			array( $say( 'Newspaper', '报纸' ), $say( '4 minutes', '4 分钟' ), $say( 'Old news', '旧闻一则' ) ),
			array( $say( 'Printer paper', '打印纸' ), $say( '1 hour', '1 小时' ), $say( 'Honest work', '老实可靠' ) ),
			array( $say( '**Waxed paper**', '**打蜡的纸**' ), $say( '**3 hours**', '**3 小时**' ), $say( '==The flagship==', '==旗舰==' ) )
		),
		$code( 'mermaid', $say( "graph LR\n  A[Fold] --> B{Does it float?}\n  B -->|Yes| C[Set sail]\n  B -->|No| D[Add wax]\n  D --> A", "graph LR\n  A[折纸] --> B{能浮吗?}\n  B -->|能| C[出发]\n  B -->|不能| D[打点蜡]\n  D --> A" ) ),
		$text( 'toggle', 'And if it rains?', '下雨怎么办？', array(), array( $p( 'Then it rains on everybody. Rub a candle over the paper before you fold it.', '那就大家一起淋雨。折之前，先用蜡烛在纸上涂一遍。' ) ) ),
		$h( 'Take it with you', '带走' ),
		$file( 'pdf', 'paper-boat.pdf', 'The fold lines, to print on A4', '折线图，用 A4 纸打印' ),
		$p( 'Ready? See how far the others got in [the launch log]({{page:log}}), or read about [forty minutes on the pond]({{page:story}}).', '折好了？去[下水记录]({{page:log}})看看别的船走了多远，或者读一读[池塘上的四十分钟]({{page:story}})。' ),
	);

	$log = array(
		$p( 'Twelve boats, nine launches, one of them a crane. This is **one Notion database**. The tabs are its views.', '十二只船，九次下水，其中一只其实是纸鹤。下面是**同一个 Notion 数据库**，每个标签是它的一个视图。' ),
		$block( 'fleet' ),
		$note( '🏆', 'green', '**The record is 86 metres**, held by the *Wax Museum*. She was last seen near the ducks.', '**最远纪录 86 米**，由“打蜡号”保持。最后一次有人见到它，是在鸭子附近。' ),
		$p( 'Want to beat it? Start with [the field guide]({{page:guide#fold}}).', '想破纪录？先从[折法指南]({{page:guide#fold}})开始。' ),
	);

	$story = array(
		$text( 'quote', 'There is nothing, absolutely nothing, half so much worth doing as simply messing about in boats.', '野渡无人舟自横。', array(), array( $p( '*Kenneth Grahame, The Wind in the Willows, 1908*', '*韦应物《滁州西涧》*' ) ) ),
		$p( '**14:02.** The *Tax Return* leaves the jetty. Wind: two dandelions per minute.', '**14:02** “报税单号”离开码头。风力：每分钟两朵蒲公英。' ),
		$file( 'video', 'voyage.mp4', 'Calm seas, no comments from the crew', '风平浪静，船员没有意见' ),
		$p( '**14:09.** First contact with a duck. ~~We surrender.~~ The duck loses interest.', '**14:09** 第一次遇到鸭子。~~我们投降。~~ 鸭子没了兴趣。' ),
		$column(
			array( $file( 'image', 'harbour.jpg', 'The competition', '竞争对手' ) ),
			array( $file( 'image', 'night.jpg', 'What we had planned', '我们原本的计划' ) )
		),
		$p( '**14:31.** Water in the hull. An emergency meeting is held:', '**14:31** 船身进水，召开紧急会议：' ),
		$step( 'Throw the cargo overboard', '把货物扔下船', array( $li( 'two raisins', '两粒葡萄干' ), $li( 'one acorn, sentimental value only', '一颗橡子，只有纪念意义' ) ) ),
		$step( 'Bail with a bottle cap', '用瓶盖往外舀水' ),
		$step( 'Ask the captain to blow', '请船长吹气' ),
		$p( '**14:42.** Land! Wet to the deck, 41 metres travelled, no losses except the raisins.', '**14:42** 靠岸！甲板全湿，航行 41 米，除了葡萄干没有损失。' ),
		$block( 'divider' ),
		$h( 'Was it the water?', '是水的错吗？' ),
		$p( 'Chemically speaking, water does not dissolve paper. It only loosens the bonds between the cellulose, $\ce{(C6H10O5)_n}$.', '从化学上说，水溶解不了纸，只是松开了纤维素 $\ce{(C6H10O5)_n}$ 之间的氢键。' ),
		$text( 'callout', 'The harbour master advises: read [the rules of the pond]({{page:rules}}) before your first launch.', '港务长提醒：第一次下水前，请先读[池塘守则]({{page:rules}})。', array( 'icon' => array( 'type' => 'emoji', 'emoji' => '⚓' ), 'color' => 'blue_background' ) ),
		$block( 'bookmark', array( 'url' => $say( 'https://en.wikipedia.org/wiki/Ever_Given', 'https://zh.wikipedia.org/wiki/長賜號' ), 'caption' => e2e_demo_text( $say( 'Lesson learned elsewhere: never park sideways.', '前车之鉴：别横着停。' ) ) ) ),
	);

	$handbook = array(
		$p( 'Everything a small harbour needs. Each chapter is a **subpage in Notion** and a page of its own here.', '一座小港口需要的一切。每一章在 Notion 里是**子页面**，在这里是独立的页面。' ),
		$block( 'child_page', array( 'title' => $say( 'Before you launch', '下水之前' ) ), array(
			$p( 'Three questions for every captain:', '每位船长先回答三个问题：' ),
			$step( 'Is it dry?', '船是干的吗？' ),
			$step( 'Does it have a name?', '起名字了吗？' ),
			$step( 'Who will get it back?', '谁负责捞回来？' ),
		), 'before' ),
		$block( 'child_page', array( 'title' => $say( 'Rules of the pond', '池塘守则' ) ), array(
			$text( 'quote', 'Ducks have the right of way. Always.', '鸭子优先，永远优先。' ),
			$li( 'No racing in the reeds', '芦苇丛中禁止比赛' ),
			$li( 'Bigger boats wait for smaller ones', '大船让小船' ),
			$li( 'What you launch, you pick up', '谁放的船，谁捞回来' ),
		), 'rules' ),
		$block( 'child_page', array( 'title' => $say( 'When it sinks', '沉了怎么办' ) ), array(
			$p( 'Stay calm. It is paper.', '保持冷静，它只是纸。' ),
			$text( 'toggle', 'How to dry a boat', '怎样把船晾干', array(), array( $step( 'Unfold it', '拆开' ), $step( 'Press it between two books', '夹进两本书之间' ), $step( 'Read one of the books', '读其中一本' ) ) ),
			$p( 'Then [fold a new one]({{page:guide#fold}}).', '然后[再折一只]({{page:guide#fold}})。' ),
		), 'sinks' ),
	);

	$page  = static fn( string $key, string $icon, string $cover, string $title, string $summary, int $days, array $blocks, array $more = array() ): array => array_merge(
		array( 'key' => $key, 'icon' => $icon, 'cover' => $cover, 'title' => $title, 'summary' => $summary, 'days' => $days, 'blocks' => $blocks, 'type' => 'Post', 'status' => 'Published', 'category' => $say( 'Logbook', '航海日志' ), 'tags' => array(), 'slug' => '', 'password' => '', 'sticky' => false ),
		$more
	);
	$pages = array(
		$page( 'all', '🧭', 'sea.jpg', $say( 'Every Notion block, on one page', '一页看完 Notion 的所有区块' ), $say( 'Text, media, math, tabs, and ten database views, as they arrive in WordPress.', '文字、媒体、公式、标签页和十种数据库视图，看看它们到了 WordPress 是什么样。' ), 0, $all, array( 'category' => $say( 'Folding', '折纸' ), 'tags' => array( $say( 'Guide', '教程' ), $say( 'Database', '数据库' ) ), 'slug' => 'every-block', 'sticky' => true ) ),
		$page( 'guide', '⛵', 'dawn.jpg', $say( 'A field guide to paper boats', '纸船折法指南' ), $say( 'One sheet, four folds, and the physics of staying dry.', '一张纸，四步，以及不湿透的物理学。' ), 1, $guide, array( 'category' => $say( 'Folding', '折纸' ), 'tags' => array( $say( 'Guide', '教程' ), $say( 'Physics', '物理' ) ), 'slug' => 'paper-boats' ) ),
		$page( 'log', '📒', 'harbour.jpg', $say( 'The launch log', '下水记录' ), $say( 'Every boat, every metre, every duck.', '每一只船，每一米，每一只鸭子。' ), 3, $log, array( 'tags' => array( $say( 'Database', '数据库' ) ), 'slug' => 'launch-log' ) ),
		$page( 'story', '🦆', 'forest.jpg', $say( 'Forty minutes on the pond', '池塘上的四十分钟' ), $say( 'The voyage of the Tax Return, minute by minute.', '“报税单号”航行实录，精确到分钟。' ), 6, $story, array( 'tags' => array( $say( 'Story', '故事' ) ), 'slug' => 'forty-minutes' ) ),
		$page( 'handbook', '⚓', 'dawn.jpg', $say( 'The harbour handbook', '港务手册' ), $say( 'For harbours up to one pond in size.', '适用于不超过一个池塘的港口。' ), 9, $handbook, array( 'type' => 'Page', 'category' => $say( 'Folding', '折纸' ), 'slug' => 'handbook' ) ),
		$page( 'letter', '🍾', 'night.jpg', $say( 'A letter in a bottle', '瓶中信' ), $say( 'Locked. The password is what this blog is about: boat', '已上锁。密码就是这个博客写的东西：boat' ), 12, array( $p( 'You found it! This page has a password in Notion, and WordPress asks for it.', '你找到了！这个页面在 Notion 里设了密码，所以 WordPress 会先问你。' ), $p( 'Write back soon.', '盼复。' ) ), array( 'password' => 'boat', 'slug' => 'letter' ) ),
		$page( 'edit', '✏️', 'rain.jpg', $say( 'Change this line', '改一改这行字' ), $say( 'The quickest way to see a sync.', '看懂同步的最快办法。' ), 15, array( $note( '👇', 'orange', 'Change the next line in Notion, then click **Sync now** in WordPress.', '在 Notion 里改掉下面这行字，再到 WordPress 点**立即同步**。' ), $p( 'The duck is now the captain.', '现在，鸭子是船长。' ), $p( 'With a webhook, it changes by itself.', '开了 Webhook，它会自己变。' ) ), array( 'category' => $say( 'Folding', '折纸' ), 'slug' => 'change-me' ) ),
		$page( 'draft', '📐', '', $say( 'Still on the desk', '还在书桌上' ), $say( 'A draft. Visitors do not see it.', '草稿，访客看不到。' ), 0, array( $p( 'Idea: a submarine. It is a boat that has already sunk, so nothing can go wrong.', '想法：折一艘潜水艇。它本来就在水下，不会再出问题。' ) ), array( 'status' => 'Draft' ) ),
		$page( 'secret', '🤫', '', $say( 'Where I keep the good paper', '好纸藏在哪里' ), $say( 'Private. Only you see it when you are signed in.', '私密，只有登录的你能看到。' ), 0, array( $p( 'Second drawer, under the tax returns. Nobody looks there.', '第二个抽屉，压在报税单下面。没人会翻。' ) ), array( 'status' => 'Private' ) ),
	);

	$papers = array( 'receipt' => array( $say( 'Receipt', '小票' ), 'gray' ), 'news' => array( $say( 'Newspaper', '报纸' ), 'brown' ), 'printer' => array( $say( 'Printer paper', '打印纸' ), 'blue' ), 'waxed' => array( $say( 'Waxed paper', '蜡纸' ), 'yellow' ), 'card' => array( $say( 'Cardboard', '纸板' ), 'orange' ) );
	$states = array( array( $say( 'Folding', '折叠中' ), 'gray' ), array( $say( 'Afloat', '漂浮中' ), 'blue' ), array( $say( 'Sunk', '已沉没' ), 'red' ) );
	$ponds  = 'en' === $language
		? array( array( 'Jardin du Luxembourg, Paris', 48.8471, 2.3371 ), array( 'The Serpentine, London', 51.5053, -0.1664 ), array( 'Vondelpark, Amsterdam', 52.358, 4.8686 ), array( 'Tiergarten, Berlin', 52.5145, 13.3501 ), array( 'Parc de Bruxelles', 50.8449, 4.3643 ) )
		: array( array( '杭州西湖', 30.246, 120.1437 ), array( '南京玄武湖', 32.0731, 118.796 ), array( '苏州金鸡湖', 31.307, 120.703 ), array( '上海世纪公园', 31.2157, 121.5517 ), array( '宁波东钱湖', 29.7742, 121.6618 ) );
	$fleet  = array();
	foreach ( array(
		array( '🧾', 'Receipt No. 1', '小票一号', 'receipt', 2, '2026-08-03', '2026-08-03', 1, 0.02, 0, 'rain.jpg' ),
		array( '📰', 'Unsinkable II', '不沉二号', 'news', 2, '2026-08-16', '2026-08-17', 3, 0.05, 1, 'sea.jpg' ),
		array( '📖', 'Page 394', '第 394 页', 'printer', 2, '2026-09-05', '2026-09-07', 12, 0.2, 0, 'forest.jpg' ),
		array( '✏️', 'Homework', '没写完的作业', 'printer', 2, '2026-09-19', '2026-09-22', 17, 0.3, 2, 'dawn.jpg' ),
		array( '💼', 'Tax Return', '报税单号', 'printer', 1, '2026-10-02', '2026-10-09', 41, 0.7, 3, 'harbour.jpg' ),
		array( '💌', 'Love Letter', '情书', 'printer', 1, '2026-10-14', '2026-10-20', 28, 0.5, 0, 'dawn.jpg' ),
		array( '🍕', 'Pizza Box', '披萨盒', 'card', 1, '2026-11-01', '2026-11-12', 54, 0.8, 4, 'harbour.jpg' ),
		array( '🕯️', 'Wax Museum', '打蜡号', 'waxed', 1, '2026-11-15', '2026-12-02', 86, 1, 1, 'sea.jpg' ),
		array( '🕊️', 'Actually a Crane', '其实是纸鹤', 'printer', 2, '2026-12-05', '2026-12-05', 2, 0.04, 2, 'forest.jpg' ),
		array( '🌙', 'Night Ferry', '夜航', 'waxed', 0, '2026-12-12', '2026-12-20', 0, 0, null, 'night.jpg' ),
		array( '🧊', 'Iceberg Ahead', '前方冰山', 'card', 0, '2026-12-18', '2026-12-28', 0, 0, null, 'rain.jpg' ),
		array( '🌉', 'Under the Bridge', '船到桥头', 'waxed', 0, '2026-12-21', '2026-12-30', 0, 0, null, 'night.jpg' ),
	) as list( $icon, $english, $chinese, $paper, $state, $start, $end, $distance, $share, $pond, $photo ) ) {
		$fleet[] = array( 'icon' => $icon, 'name' => $say( $english, $chinese ), 'paper' => $papers[ $paper ][0], 'state' => $states[ $state ][0], 'start' => $start, 'end' => $start === $end ? '' : $end, 'distance' => $distance, 'goal' => $share, 'pond' => null === $pond ? null : $ponds[ $pond ], 'photo' => $photo );
	}

	// One property of each type.
	$crew = array(
		array( '🐭', 'Pip', '小皮', array( 'Captain', '船长' ), array( array( 'Navigation', '领航' ), array( 'Cheese', '奶酪' ) ), '2026-08-03', true, 12, 'Wax Museum', '打蜡号' ),
		array( '🐸', 'Olive', '阿绿', array( 'Engineer', '轮机长' ), array( array( 'Swimming', '游泳' ), array( 'Repairs', '修补' ) ), '2026-09-05', true, 8, 'Tax Return', '报税单号' ),
		array( '🐌', 'Turbo', '闪电', array( 'Lookout', '瞭望员' ), array( array( 'Patience', '耐心' ) ), '2026-10-14', false, 5, 'Pizza Box', '披萨盒' ),
	);
	$ranks  = array( array( $say( 'Captain', '船长' ), 'red' ), array( $say( 'Engineer', '轮机长' ), 'green' ), array( $say( 'Lookout', '瞭望员' ), 'purple' ) );
	$skills = array( array( $say( 'Navigation', '领航' ), 'blue' ), array( $say( 'Cheese', '奶酪' ), 'yellow' ), array( $say( 'Swimming', '游泳' ), 'green' ), array( $say( 'Repairs', '修补' ), 'orange' ), array( $say( 'Patience', '耐心' ), 'pink' ) );
	$sailors = array();
	foreach ( $crew as $index => list( $icon, $english, $chinese, $rank, $can, $joined, $swims, $raisins, $boat, $ship ) ) {
		$sailors[] = array( 'icon' => $icon, 'name' => $say( $english, $chinese ), 'rank' => $say( ...$rank ), 'skills' => array_map( static fn( array $skill ): string => $say( ...$skill ), $can ), 'joined' => $joined, 'swims' => $swims, 'raisins' => $raisins, 'boat' => $say( $boat, $ship ), 'mail' => strtolower( $english ) . '@example.com', 'phone' => '555-010' . ( $index + 1 ), 'site' => 'https://example.com/' . strtolower( $english ), 'photo' => array( 'sea.jpg', 'harbour.jpg', 'rain.jpg' )[ $index ] );
	}

	return array(
		'name'  => $say( 'Paper Boat', '纸船笔记' ),
		'pages' => $pages,
		'fleet' => array(
			'title'  => $say( 'The fleet', '船队' ),
			'fields' => array( 'name' => $say( 'Boat', '船名' ), 'state' => $say( 'Status', '状态' ), 'paper' => $say( 'Paper', '用纸' ), 'date' => $say( 'Voyage', '航期' ), 'distance' => $say( 'Metres', '航程（米）' ), 'goal' => $say( 'Of the pond', '横渡进度' ), 'pond' => $say( 'Pond', '水域' ), 'photo' => $say( 'Photo', '照片' ) ),
			'papers' => array_values( $papers ),
			'states' => $states,
			'rows'   => $fleet,
			'views'  => array( 'gallery' => $say( 'Fleet', '船队' ), 'board' => $say( 'Status', '状态' ), 'table' => $say( 'Logbook', '日志' ), 'calendar' => $say( 'Calendar', '日历' ), 'timeline' => $say( 'Voyages', '航期' ), 'list' => $say( 'List', '清单' ), 'chart' => $say( 'Metres', '航程' ), 'map' => $say( 'Ponds', '水域' ), 'form' => $say( 'Register', '登记' ), 'dashboard' => $say( 'Harbour', '港口' ), 'total' => $say( 'Metres in total', '总航程（米）' ), 'months' => $say( 'Metres so far', '累计航程' ), 'kinds' => $say( 'What they are made of', '都是什么纸' ), 'average' => $say( 'Average by paper', '各种纸的平均航程' ), 'record' => $say( 'Record', '纪录' ) ),
		),
		'crew'  => array(
			'title'  => $say( 'The crew', '船员' ),
			'more'   => $say( 'The crew, continued', '船员（续）' ),
			'fields' => array( 'name' => $say( 'Name', '姓名' ), 'rank' => $say( 'Select', '单选' ), 'skills' => $say( 'Multi-select', '多选' ), 'joined' => $say( 'Date', '日期' ), 'swims' => $say( 'Checkbox', '勾选' ), 'raisins' => $say( 'Number', '数字' ), 'note' => $say( 'Text', '文本' ), 'photo' => $say( 'Files', '文件' ), 'number' => $say( 'ID', '编号' ), 'boat' => $say( 'Relation', '关联' ), 'metres' => $say( 'Rollup', '汇总' ), 'year' => $say( 'Formula', '公式' ), 'mail' => $say( 'Email', '邮箱' ), 'phone' => $say( 'Phone', '电话' ), 'site' => $say( 'URL', '网址' ), 'edited' => $say( 'Last edited', '最后编辑' ) ),
			'note'   => $say( '**Paid** in raisins', '工资是**葡萄干**' ),
			'ranks'  => $ranks,
			'skills' => $skills,
			'rows'   => $sailors,
		),
		'form'  => array( 'title' => $say( 'Form', '表单' ), 'fields' => array( $say( 'Name of your boat', '船名' ), $say( 'Any ducks?', '附近有鸭子吗？' ) ) ),
	);
}
