# Content compatibility / 内容兼容性

How each kind of Notion block appears in WordPress. The same content can be stored as HTML or as blocks of the
block editor. Paragraphs, headings, lists, quotes, images and dividers then become the editor's own blocks, and everything
else an HTML block.

各类 Notion 区块在 WordPress 中的呈现方式。同样的内容可以保存为 HTML，也可以保存为区块编辑器的区块：段落、标题、列表、引用、图片和分割线会成为编辑器自己的区块，其他内容为 HTML 区块。

## Blocks / 区块

| Notion | WordPress | Notes / 说明 |
| --- | --- | --- |
| Cover of the page / 页面封面 | Featured image | Unless a property names another one / 除非属性指定了其他图片 |
| Paragraph, headings 1–4, quote, divider / 段落、标题、引用、分割线 | The matching HTML elements | Text and background colors are kept / 保留文字和背景颜色 |
| Bulleted and numbered lists / 列表 | Nested lists | Start number and number format are kept / 保留起始编号和编号格式 |
| To-do / 待办 | Read-only checkbox | |
| Toggle, toggle heading / 折叠列表、折叠标题 | `<details>`, works without JavaScript | |
| Callout / 标注 | Box with icon, color and nested blocks | |
| Code / 代码 | `<pre><code class="language-…">` | Highlighted for about 50 languages, with a button to copy it / 约 50 种语言按语法着色，带复制按钮 |
| Code in the language Mermaid / Mermaid 代码块 | Diagram | The source is shown if it contains an error / 语法有误时显示源代码 |
| Equation, inline equation / 公式、行内公式 | KaTeX, with `\ce` and `\pu` for chemistry | The source is shown if it contains an error / 语法有误时显示原文 |
| Simple table / 简单表格 | Table with header row and column | |
| Columns / 分栏 | Columns, below one another on narrow screens | |
| Table of contents / 目录 | Links to the headings of the page | |
| Breadcrumb / 面包屑 | Links to the parent pages on your site | |
| Image / 图片 | Media library, with responsive sizes | The caption becomes the alternative text; scripts are removed from SVG images / 说明文字同时用作替代文本；SVG 会先去掉脚本 |
| Video, audio, file, PDF / 视频、音频、文件、PDF | Player, download link or viewer | Uploads are stored in the media library / 上传的文件保存到媒体库 |
| Embed / 嵌入 | Embedded website, or a link card | Websites that WordPress supports, and those in the list of allowed websites if they permit it / WordPress 支持的网站，以及允许列表中允许嵌入的网站 |
| Bookmark, link preview / 书签、链接预览 | Card with title, description and image | |
| Inline database / 内嵌数据库 | Table, gallery, list or board | See below / 见下文 |
| Subpage / 子页面 | Link to the page on your site | Published as a page of its own / 作为独立页面发布 |
| Link to page, page mention / 页面链接、提及 | Link to your site if the page is synced, otherwise to Notion | |
| Synced block / 同步区块 | Its current content | Checked again about once an hour / 约每小时重新检查 |
| Template, tabs, meeting notes, transcription / 模板、标签页、会议记录、转写 | Titled sections, one after another | Not interactive / 不可交互 |
| Unsupported and future blocks / 不支持或将来新增的区块 | HTML comment that names the type | The rest of the page is imported as usual / 页面其余内容照常导入 |

## Inline databases / 内嵌数据库

- The filter, order, visible properties and grouping come from the view in Notion. By default this is the first view;
  the settings can name another one for each database.
  筛选、排序、可见属性和分组来自 Notion 的视图，默认使用第一个视图，也可以在设置中为单个数据库指定。
- Cards show the cover of the page, or the first image of the property that the view uses for its card preview.
  卡片显示页面封面，或视图中“卡片预览”所选属性的第一张图片。
- Table, gallery, list and board are supported. Other views, such as calendar, timeline, chart, form and map, are shown
  as a table.
  支持表格、画廊、列表和看板。日历、时间线、图表、表单和地图等其他视图显示为表格。
- All property types are shown, including formulas, rollups, relations, people, files, unique IDs and buttons (empty).
  支持所有属性类型，包括公式、汇总、关联、人员、文件、唯一 ID 和按钮（留空）。
- Rows link to your site if their page is synced, otherwise to Notion.
  条目所在页面已同步时链接到本站，否则链接到 Notion。
- The content is refreshed about once an hour, or right away with a manual sync, because Notion does not report changes
  of an embedded database together with the page that shows it.
  Notion 不会随页面一起报告内嵌数据库的变化，所以内容约每小时更新一次；手动同步会立即更新。

## Notion API

Pages, blocks and databases are read with `Notion-Version: 2022-06-28`; views and databases with several data sources
use `2026-03-11`. New block types are handled defensively, so an unknown type never stops the import of a page.

## Tests / 测试

- `tests/unit/ContentConverterSnapshotTest.php`: the complete output for `tests/fixtures/notion/core-content-blocks.json`
- `tests/unit/CurrentContentCompatibilityTest.php`: newer block types
- `tests/e2e/scenarios/40-rendering.php`, `60-media.php` and `70-wordpress.php`: the result after WordPress has saved it
- `tests/e2e/browser.js`: the page in a browser, on a desktop and a phone, in light and dark colors, and every native block in the block editor
