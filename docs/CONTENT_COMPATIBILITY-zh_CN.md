[Foldship](../README-zh_CN.md) · [使用指南](Wiki.zh_CN.md) · **支持的内容** · [架构与原理](PROJECT_OVERVIEW-zh_CN.md) · [开发者指南](DEVELOPER_GUIDE-zh_CN.md) · [English](CONTENT_COMPATIBILITY.md)

# 支持的内容

本页列出了各类 Notion 区块和内嵌数据库视图在 WordPress 中的呈现效果。正文支持保存为纯 HTML，也支持保存为原生区块编辑器（Gutenberg）区块：选择区块格式时，段落、标题、列表、引用、图片和分割线会转为 WordPress 核心区块，更复杂的 Notion 结构则保存在 HTML 区块中。

想一次看全，可以对照同一篇文章：[Notion 里的原文](https://frankloong.notion.site/4487544376be818c869ff088c7cba625)和 [WordPress 里的效果](https://playground.wordpress.net/?blueprint-url=https://raw.githubusercontent.com/Frank-Loong/Foldship/main/demo/blueprint-zh_CN.json)。

## 区块对照表

| Notion 区块 | WordPress 呈现 | 说明 |
| --- | --- | --- |
| 页面封面 | 特色图片 | 除非映射到其他特色图片属性，否则自动采用页面封面 |
| 段落、1–4 级标题、引用、分割线 | 对应语义化 HTML / 原生区块 | 保留文字颜色与背景色 |
| 无序列表、有序列表 | 嵌套 `<ul>` / `<ol>` | 保留起始编号与编号格式（字母、罗马数字等） |
| 待办列表 | 只读复选框列表 | 保留勾选状态 |
| 折叠列表、折叠标题 | 原生 `<details>` / `<summary>` | 无需 JavaScript 即可展开收起 |
| 标注块（Callout） | 带图标、底色与嵌套内容的卡片 | 支持 Emoji、Notion 内置图标及上传图标 |
| 代码块 | `<pre><code class="language-…">` | 内置 Prism 语法高亮（约 50 种语言）与一键复制按钮 |
| Mermaid 代码块 | SVG 图表 | 自动适配深色/浅色主题；语法有误时回退显示源码 |
| 块级公式、行内公式 | KaTeX（含 `mhchem` 化学式 `\ce` / `\pu`） | 语法有误时回退显示原公式文本 |
| 简单表格 | HTML `<table>`（含表头行/列） | 保留合并单元格 |
| 分栏 | 响应式多栏布局 | 窄屏/移动端自动纵向堆叠 |
| 目录（TOC） | 页面标题锚点导航 | 直接跳转对应标题 |
| 面包屑导航 | 动态父级路径 | 渲染时实时读取当前父页面的标题与链接 |
| 上传到 Notion 的图片 | WordPress 媒体库附件（响应式 `srcset`） | 图片说明自动写入 Alt 文本；SVG 会先清洗潜在脚本 |
| 外链图片 | 直接引用原图（`no-referrer` + 懒加载） | 可在设置中开启“把外链图片也存到媒体库” |
| 视频、音频、附件、PDF | 原生播放器、下载链接或预览器 | 上传至 Notion 的文件会自动转存至媒体库 |
| 标签页（Tabs） | 可切换的标签面板 | 无 JS 或打印时自动按顺序平铺展示 |
| 嵌入的 HTML 文件 | 沙箱隔离的 `<iframe srcdoc>` | 与主站域名和 Cookie 完全隔离，不写入媒体库 |
| 网页嵌入（Embed） | oEmbed / 白名单 `<iframe>` / 链接卡片 | 自动兼容 WordPress 内置 oEmbed 站点与自定义允许列表 |
| 书签、链接预览 | 带标题、摘要与封面的卡片 | 指向本站已同步 Notion 页面的书签会自动转为站内链接 |
| 内嵌数据库 / 链接数据库 | 完整支持全部 10 种 Notion 视图 | 详见下方[内嵌数据库](#内嵌数据库) |
| 子页面（`child_page`） | 指向对应站内页面的链接 | 递归发布为独立 WordPress 页面，保留上下级层级 |
| 页面链接、页面提及 | 站内文章链接 | 目标页面已同步时指向本站，未同步时保持指向 Notion |
| 区块锚点链接 | 精准定位至对应区块 | 目标位于折叠块或非当前标签页内时会自动展开并跳转 |
| 同步块（Synced block） | 同步后的实时内容 | 约每小时刷新一次，手动同步时立即刷新 |
| 模板、会议记录、转写 | 带标题的静态分区 | 只读展示 |
| 不支持或未来新增的区块 | 标明类型的 HTML 注释 | 防御性跳过，绝不影响页面其余内容导入 |

## 内嵌数据库

- **视图还原**：筛选条件、快捷筛选、排序、可见列与分组均直接读取 Notion 视图配置，链接数据库视图也完全一致。默认渲染第一个视图，也可以在「**内容**」设置中为单个数据库指定视图链接或布局。
- **卡片封面**：画廊和看板卡片会自动使用页面封面，或视图中“卡片预览”所选属性里的第一张图片。
- **属性类型**：支持 Notion 全部属性类型，包括公式、汇总（Rollup）、关联、人员、文件、唯一 ID、地点以及按钮（留空显示）。
- **多视图切换**：在「**内容**」中开启**显示全部视图**后，访客可通过标签页切换最多 20 个视图。
- **无法读取的视图**：Notion 接口不提供“动态（Feed）”这类视图，这样的视图会被跳过，其余视图照常显示。
- **搜索与分页**：达到 10 行的数据库自带前端搜索框；长列表首屏展示 50 行（点击**显示更多**展开），打印页面时会包含全部行。
- **条目链接**：已同步到本站的条目直接链接至站内文章，未同步条目保留指向 Notion。
- **更新周期**：由于 Notion 在内嵌数据库变动时不会更新宿主页面的编辑时间，含内嵌数据库的页面默认约每小时检查刷新一次，手动同步则立即更新；通过 `[foldship_database]` 嵌入的独立数据库会在每次同步完成后自动刷新。

| Notion 视图 | WordPress 呈现效果 |
| --- | --- |
| 表格（Table） | 支持访客点击表头进行前端排序，支持可折叠分组 |
| 列表、画廊（List / Gallery） | 支持分组、封面尺寸（小/中/大）与图片裁剪方式（填充/完整适应） |
| 看板（Board） | 按 Notion 原列顺序与选项配色渲染 |
| 日历（Calendar） | 支持按月翻页；移动端窄屏自动切换为紧凑日期列表 |
| 时间线（Timeline） | 横向甘特条，按日、周、月或年自动缩放刻度 |
| 图表（Chart） | 纯 HTML/SVG 绘制柱形图、条形图、折线图、环形图与指标卡片，并附可展开的原始数据表 |
| 地图（Map） | 基于 OpenStreetMap 瓦片与编号图钉展示地点，附完整地点列表 |
| 仪表盘（Dashboard） | 按 Notion 行列布局并排呈现各个统计与数据组件 |
| 表单（Form） | 展示跳转按钮，引导访客前往 Notion 填写表单 |

## Notion API 版本

页面、区块和普通数据库查询使用 `Notion-Version: 2022-06-28`；视图与多数据源数据库使用 `2026-03-11`。对于 `2026-12-01` 引入的无姓名用户（`name: null`）已做邮箱回退兼容，遇到未知区块类型也会安全降级，不会阻断同步。

## 对应测试

- `tests/unit/ContentConverterSnapshotTest.php`：针对 `tests/fixtures/notion/core-content-blocks.json` 的 HTML / Gutenberg 完整快照测试
- `tests/unit/CurrentContentCompatibilityTest.php`：覆盖标签页、4 级标题、会议记录、模板等新区块类型
- `tests/e2e/scenarios/40-rendering.php`、`60-media.php`、`70-wordpress.php`：真实 WordPress 入库与前台渲染验证
- `tests/e2e/browser.js`：Playwright 浏览器实测（桌面/移动端响应式、深色/浅色主题、axe-core 无障碍检查及区块编辑器兼容性）
