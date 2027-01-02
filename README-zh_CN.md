<div align="center">

<img src="assets/icon.svg" width="96" height="96" alt="Foldship">

# Foldship

**在 Notion 写作，在 WordPress 发布。**

免费开源的 WordPress 同步插件，完整还原 Notion 全部区块、10 种数据库视图、多级子页面与媒体文件。直连同步、不经第三方中转、告别图片失效，也没有付费墙。

[![Release](https://img.shields.io/github/v/release/Frank-Loong/Foldship?color=ea3f2b)](https://github.com/Frank-Loong/Foldship/releases)
[![Checks](https://img.shields.io/github/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/Frank-Loong/Foldship/actions/workflows/ci.yml)
[![License](https://img.shields.io/github/license/Frank-Loong/Foldship)](LICENSE)

[10 秒在线体验](https://playground.wordpress.net/?blueprint-url=https://raw.githubusercontent.com/Frank-Loong/Foldship/main/demo/blueprint-zh_CN.json) · [下载安装包](https://github.com/Frank-Loong/Foldship/releases/latest) · [使用指南](docs/Wiki.zh_CN.md) · [支持的内容](docs/CONTENT_COMPATIBILITY-zh_CN.md) · [全家桶生态](#foldship-全家桶) · [English](README.md)

<picture>
  <source media="(prefers-reduced-motion: reduce)" srcset="images/hero-still-zh_CN.webp">
  <source type="image/avif" srcset="images/hero-zh_CN.avif">
  <img src="images/hero-zh_CN.webp" alt="同一个页面在 Notion 和 WordPress 中的实时对照：文字、列表、分栏、标签页、代码、公式、媒体、嵌入与全部 10 种数据库视图" width="100%">
</picture>

</div>

> [!TIP]
> **免安装直接看真机效果**：点开 [WordPress Playground 在线演示](https://playground.wordpress.net/?blueprint-url=https://raw.githubusercontent.com/Frank-Loong/Foldship/main/demo/blueprint-zh_CN.json)，再对照打开 [Notion 原文](https://frankloong.notion.site/4487544376be818c869ff088c7cba625)——上面动图里的每一种区块和全部 10 种数据库视图，都在这篇线上文章里完整呈现。

## 为什么选 Foldship？

Foldship 就运行在你的 WordPress 站点里，直接连 Notion。它和同类工具的区别主要有两点：内嵌数据库会按你在 Notion 里搭好的视图呈现，10 种全部支持；WooCommerce、ACF、SEO、多语言和 Webhook 都包含在免费开源的插件里。

## 与同类方案对比

*竞品价格与状态核实于 2027 年 1 月 2 日。*

| 能力 | Foldship | [Pagerail](https://wordpress.org/plugins/pagerail/) | [WP Sync for Notion](https://wpconnect.co/downloads/notion-wordpress-integration/) | [Notipo](https://notipo.com/) |
| :--- | :--- | :--- | :--- | :--- |
| **费用与许可** | **完全免费开源（GPL-3.0）** | 免费插件（GPL-2.0+），不限数据库和行数；Pro 扩展一次性 $79 起 | 免费版限 1 个连接、仅同步页面；Pro $149/年起，或 $16/月 | 开源（AGPL-3.0），可免费自托管；托管版免费 5 篇/月，Pro $19/月 |
| **运行架构** | **WordPress 插件，直连 Notion** | WordPress 插件，直连 Notion | WordPress 插件，直连 Notion | 托管 SaaS，或独立的自托管应用 |
| **WordPress.org 状态** | 尚未上架 | 已上架 | 免费版临时关闭，等待审核 | 无需插件 |
| **Notion 数据库视图** | **表格、看板、画廊、列表、日历、时间线、图表、地图、表单（以链接呈现）、仪表盘** | 跳过内嵌数据库 | 仅表格 | 不支持内嵌数据库 |
| **上传的图片** | **下载去重到媒体库（可选 R2）** | 下载去重到媒体库 | 下载到媒体库 | 上传到媒体库 |
| **ACF / 自定义文章类型 / SEO 插件** | **全部免费内置** | 自定义文章类型免费；ACF、Yoast SEO、Rank Math 需 Pro | 需 Pro | SEO 字段、分类和标签 |
| **WooCommerce 商品 / 多语言** | **全部免费内置（Polylang、WPML）** | 未列出 | Pro 支持 Weglot、TranslatePress；未列出 WooCommerce | 未列出 |
| **同步方式** | **增量同步 + Webhook + 断点续传** | 增量 + 定时 + 断点续传；Webhook 需 Pro | 手动或定时；即时同步需 Pro | 改状态触发；即时 Webhook 需 Pro |
| **接管已有 WordPress 文章** | **可按 Slug 认领（需开启）** | 可按 Slug 或 WP ID 认领（需开启） | 只能更新由它创建的文章 | 文档未说明 |
| **AI / MCP** | **WordPress Abilities API (6.9+ / 7.x) + MCP Adapter** | 未提及 | 未提及 | 自带 MCP 服务 |

## 两步即可上手

粘贴 Notion 连接的 API 令牌，从列表里勾选数据库或页面，点击**连接并开始同步**。其余选项都已配好合理的默认值，不改也能直接用。

<img src="images/demo-setup-zh_CN.webp" alt="演示：粘贴 API 令牌并一键同步整个博客" width="100%">

**已经在用 NotionNext？** Foldship 直接识别 NotionNext 默认的属性名（`type`、`title`、`status`、`slug`、`summary`、`category`、`tags`、`date`、`password`），不用改名，同一个数据库就能同时驱动 NotionNext 和 WordPress。如果库里还有 `Menu`、`Notice` 这类行，在**只发布部分页面**里加一条 `type` 为 `Post, Page` 的条件，它们就不会进入 WordPress。

## 原汁原味的 10 种数据库视图

内嵌数据库与链接数据库支持表格、看板、画廊、列表、日历、时间线、图表、地图、表单和仪表盘，完整保留你在 Notion 里配好的筛选、排序、分组与配色。访客可以点击表头排序、在 10 行以上的数据库里即时搜索；开启**显示全部视图**后还能像 Notion 一样用标签页切换最多 20 个视图。想在站内其他页面放一份价目表、更新日志或团队成员表，直接插入 `[foldship_database]` 短代码即可。

<img src="images/demo-views-zh_CN.webp" alt="演示：同一个内嵌数据库以画廊、看板、表格、日历、时间线、图表和仪表盘视图呈现" width="100%">

## 页面里的所有区块，嵌套多深都完整保留

分栏、折叠列表、标注块、标签页、同步块、待办清单、约 50 种语言的 Prism 代码高亮、KaTeX 数学公式、化学方程式（`\ce` / `\pu`）、Mermaid 图表、网页嵌入和 PDF 均可原生还原。子页面会按原层级发布为独立页面（并附零 JS 的 `[foldship_nav]` 知识库目录树）；站内页面互链——哪怕精确指向某一个区块——都会直接跳转到本站并自动展开沿途包裹它的折叠块或标签页。

<img src="images/published-page-zh_CN.webp" alt="同步后的文章效果：包含封面、标注、分栏、待办、KaTeX 公式、代码高亮和表格" width="100%">

## 深度融入 WordPress 真实工作流

- **字段、自定义类型与主流构建生态**：映射别名、发布日期、作者、多级分类（`父分类 > 子分类`）、标签、特色图片、访问密码、置顶和评论开关；原生支持自定义文章类型、自定义分类法、自定义字段，以及 **ACF**、**Meta Box**、**Pods** 和 **JetEngine**。支持按数据库覆盖属性名，并可组合多个筛选条件，让多个站点共用同一个 Notion 数据库。
- **WooCommerce 商品同步**：将 Notion 页面同步为 WooCommerce 商品，支持价格、促销价、货号（SKU）、图集和库存（下单扣减的线上库存绝不会被同步覆盖）。
- **SEO 与多语言**：自动写入 **Yoast SEO**、**All in One SEO**、**Rank Math**、**SEOPress** 与 **The SEO Framework**；配合 **Polylang** 或 **WPML** 自动关联多语言译文。
- **AI 助手与群聊通知**：在 WordPress 6.9+ 中，Claude 等支持 MCP 的 AI 助手可以通过 Abilities API 与 [MCP Adapter](https://wordpress.org/plugins/mcp-adapter/) 帮你预览、同步、发布并自动巡检已发布的页面。新文章上线和同步异常还可直接推送到**飞书、企业微信、钉钉、Slack、Discord、Telegram** 或自定义 Webhook。

## 挂在后台就能放心忘掉它

- **增量同步，快且省资源**：只拉取有改动的页面。默认每 10 分钟定时同步，也支持手动、WP-CLI 触发，或通过 Notion Webhook 与页面按钮实现即时更新。
- **断点续传，不怕超时崩溃**：同步按短步骤推进并实时保存进度，遇到超时、接口限流或进程崩溃会自动从断点续跑；任何页面只要读取不完整，绝不会覆盖线上已有内容。
- **严格删除核验，绝不误删文章**：只有 Notion 明确确认页面进入回收站时，才会移入回收站或转为草稿；断网、限流或令牌失效绝不删文。在 Notion 恢复页面后，文章也会连同原链接和评论一起回来。
- **图片持久化与瘦身**：Notion 上传文件的签名链接约一小时后过期，因此上传的图片和附件会自动去重存入 WordPress 媒体库（也可配合 [foldship-edge](https://github.com/Frank-Loong/foldship-edge) 直存 Cloudflare R2）。支持上传前自动转 WebP 限宽压缩，还能为无图文章自动绘制 1200×630 带标题封面图。
- **轻量克制，不添负担**：无需注册外部账号、不收集遥测、不建自定义数据表。同步后自动清理主流页面缓存（WP Rocket、LiteSpeed、W3TC、FlyingPress 等），前台样式脚本按需加载；后台界面内置 24 种语言（含 RTL 语种）。

## Foldship 全家桶

同一套高保真 Notion 渲染内核，按你的站点架构自由选择：

| 项目 | 适用场景 | 解决什么问题 |
| --- | --- | --- |
| **Foldship**（本仓库） | WordPress 站点 | 零运维主力插件：上传一个 ZIP 即可使用，完整覆盖 Gutenberg / HTML、WooCommerce、5 大 SEO、Polylang / WPML 与 MCP AI 发布，无需额外服务器。 |
| [**foldship-engine**](https://github.com/Frank-Loong/foldship-engine) | Hugo、Astro、VitePress、Ghost，或连不上 Notion 的 WP 服务器 | 零依赖单一 Go 二进制程序，复用完全一致的 10 种数据库视图与区块渲染引擎；可跑在 GitHub Actions、定时任务或本地，也支持远程推送至 Foldship 2.15+ 插件。 |
| [**foldship-edge**](https://github.com/Frank-Loong/foldship-edge) | 多站共用连接、低流量站点或 R2 图床 | 可选的 Cloudflare Worker 伴侣，[一键部署](https://github.com/Frank-Loong/foldship-edge/blob/main/README-zh_CN.md#部署步骤)，Cloudflare 免费套餐最多可带 50 个站：通过 Webhook 分发让多站共用一个 Notion 连接，每 5 分钟唤醒一次 `wp-cron.php`，还可开启编辑防抖与 Cloudflare R2 图床托管。 |

## 安装与配置

需要 WordPress 6.0+ 与 PHP 8.0+。

1. 前往 [Releases](https://github.com/Frank-Loong/Foldship/releases/latest) 下载 `foldship-<版本>.zip`，在 WordPress 后台「**插件 → 安装插件 → 上传插件**」中上传并启用。
2. 在 Notion 的[**开发者连接**](https://app.notion.com/developers/connections)中新建连接，从「**配置**」复制 API 令牌，再到「**内容访问权限**」勾选目标数据库或页面。
3. 在 WordPress 后台打开 **Foldship**，粘贴令牌、选择来源，点击**连接并开始同步**即可。

后续新版本会直接出现在「**仪表盘 → 更新**」中一键升级。数据库模板、字段映射、Webhook、短代码、AI 助手与排查详见[使用指南](docs/Wiki.zh_CN.md)。

> [!TIP]
> 如果线上站点已有大量存量内容，建议先在测试站点试跑一次同步。

## 常见问题

**会修改 Notion 里的数据吗？**
不会，只给“读取内容”权限就够了。唯一的例外是可选的“把文章网址写回 Notion”功能，默认关闭，开启后也只会写入你指定的那个属性。

**在 WordPress 后台直接改了文章会怎样？**
Foldship 以 Notion 为唯一内容源。下次同步时，正文和已映射的字段会以 Notion 为准更新；评论以及未映射的 WordPress 字段不受影响。

**挑主题或编辑器吗？**
不挑。正文支持保存为纯 HTML，也支持保存为原生区块编辑器（Gutenberg）区块。样式自动继承当前主题的字体与配色，深色浅色模式都能自然融入。

**卸载插件后文章还在吗？**
默认保留所有已同步的文章和媒体文件；如果需要彻底清理，可以先在**高级**设置中勾选卸载时一并删除。

## 参与贡献

欢迎提 Issue 反馈 Bug、交流想法，或直接提交 PR。如果你发现某句翻译读起来别扭，或者想补充新的语言，欢迎查看[翻译说明](languages/README.md)。本地开发环境、钩子列表、REST 接口与测试方式见[开发者指南](docs/DEVELOPER_GUIDE-zh_CN.md)。安全漏洞请通过 [SECURITY.md](SECURITY.md) 私下反馈。

如果 Foldship 对你有帮助，点个 Star 可以让更多人看到它。

<!-- Star 满 100 后恢复：
[![Star history](https://api.star-history.com/svg?repos=Frank-Loong/Foldship&type=Date)](https://www.star-history.com/#Frank-Loong/Foldship&Date)
-->

## 致谢

感谢 [NotionNext](https://github.com/tangly1024/NotionNext)、[Elog](https://github.com/LetTTGACO/elog) 和 [notion-content](https://github.com/pchang78/notion-content) 带来的思路启发，也感谢负责渲染公式、图表和代码高亮的 [KaTeX](https://katex.org)、[Mermaid](https://mermaid.js.org) 与 [Prism](https://prismjs.com)。

<sub>[GPL-3.0](LICENSE) © Frank-Loong。本项目为独立开源项目，与 Notion Labs, Inc. 及 WordPress 基金会没有任何关联或背书关系。Notion 和 WordPress 均为各自所有者的注册商标。</sub>
