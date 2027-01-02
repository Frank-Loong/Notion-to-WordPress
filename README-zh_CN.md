<div align="center">

<img src="assets/icon.svg" width="96" height="96" alt="">

# Foldship

**在 Notion 写作，在 WordPress 发布。**

[![Release](https://img.shields.io/github/v/release/Frank-Loong/Foldship?color=ea3f2b)](https://github.com/Frank-Loong/Foldship/releases)
[![Checks](https://github.com/Frank-Loong/Foldship/actions/workflows/ci.yml/badge.svg)](https://github.com/Frank-Loong/Foldship/actions/workflows/ci.yml)
[![License](https://img.shields.io/github/license/Frank-Loong/Foldship)](LICENSE)

[下载安装包](https://github.com/Frank-Loong/Foldship/releases/latest) · [在线演示](https://playground.wordpress.net/?blueprint-url=https://raw.githubusercontent.com/Frank-Loong/Foldship/main/demo/blueprint-zh_CN.json) · [使用指南](docs/Wiki.zh_CN.md) · [支持的内容](docs/CONTENT_COMPATIBILITY-zh_CN.md) · [更新日志](https://github.com/Frank-Loong/Foldship/releases) · [English](README.md)

<picture>
  <source media="(prefers-reduced-motion: reduce)" srcset="images/hero-still-zh_CN.webp">
  <source type="image/avif" srcset="images/hero-zh_CN.avif">
  <img src="images/hero-zh_CN.webp" alt="同一个页面在 Notion 和 WordPress 里的对照：文字、列表、分栏、标签页、代码、公式、媒体、嵌入和所有数据库视图" width="100%">
</picture>

</div>

Foldship 是一款免费开源的 WordPress 插件。它既能把 Notion 数据库同步成 WordPress 文章，也能把单个 Notion 页面连同所有子页面同步成结构化的手册或知识库。平时只管在 Notion 里专心写作，WordPress 站点会自动保持更新——不用复制粘贴，不经过任何第三方中转服务，也没有付费墙。

想先看看效果，可以打开[在线演示](https://playground.wordpress.net/?blueprint-url=https://raw.githubusercontent.com/Frank-Loong/Foldship/main/demo/blueprint-zh_CN.json)：不用安装，浏览器里就会打开一篇文章，上面动图里的每种区块都在其中。也可以和 [Notion 里的原文](https://frankloong.notion.site/4487544376be818c869ff088c7cba625)对照着看。

## 两步即可上手

粘贴 Notion 连接的 API 令牌，从列表里勾选数据库或页面即可开始同步。其余配置都已设好默认值，不改也能直接用。

<img src="images/demo-setup-zh_CN.webp" alt="演示：粘贴 API 令牌并一键同步整个博客" width="100%">

## 原汁原味的数据库视图

内嵌数据库支持表格、看板、画廊、列表、日历、时间线、图表、地图、表单和仪表盘，完整还原你在 Notion 里配好的筛选、排序、分组与配色。访客可以点击表头排序、在较长的数据库里搜索；开启**显示全部视图**后，还能像 Notion 一样用标签页切换视图。用 `[foldship_database]` 短代码，也可以把数据库放进站内任意页面。

<img src="images/demo-views-zh_CN.webp" alt="演示：同一个内嵌数据库以画廊、看板、表格、日历、时间线、图表和仪表盘视图呈现" width="100%">

## 页面里的所有区块同样完整保留

分栏、折叠列表、标注块、标签页、同步块、待办清单、代码语法高亮、KaTeX 数学公式、化学方程式（`\ce` / `\pu`）、Mermaid 图表、网页嵌入和 PDF 均可还原，嵌套多少层都没问题。子页面会按原层级发布为独立页面（并支持用 `[foldship_nav]` 输出知识库目录树），站内页面互链——哪怕精确指向某一个区块——也能直接跳转。

<img src="images/published-page-zh_CN.webp" alt="同步后的文章效果：包含封面、标注、分栏、待办、KaTeX 公式、代码高亮和表格" width="100%">

## 挂在后台就能放心忘掉它

- **增量同步，快且省资源**：只拉取有改动的页面。默认每 10 分钟定时同步，也支持手动触发，或通过 Notion Webhook 实现秒级更新。
- **断点续传，不怕超时中断**：同步按短步骤推进并实时保存进度，遇到超时、接口限流或进程崩溃会自动从断点续跑；任何页面只要读取不完整，绝不会覆盖线上已有内容。
- **谨慎处理删除，绝不误删文章**：只有 Notion 接口明确确认页面已进入回收站时，才会将对应文章移入回收站；在 Notion 恢复页面后，文章也会原样回来。
- **图片本地化，告别链接过期**：Notion 上传文件的签名链接大约一小时就会过期，因此上传的图片和附件会自动去重并保存到 WordPress 媒体库；外链图片默认保持原地址，也可以按需开启本地保存。没有图片的文章，可以自动生成带标题的封面。
- **发布流程完全由你掌控**：自定义发布/待审/私密对应的状态词，也可以让未完成的草稿只留在 Notion 里。文章更新后会自动清理主流缓存插件的页面缓存；如果同步连续一天无法连通，会发一封邮件提醒管理员。新文章发布和同步出错也可以通知到飞书、企业微信、钉钉、Telegram、Slack 或 Discord。
- **轻量克制，不添负担**：无需注册账号、不收集任何遥测数据、不新建自定义数据表；前台样式和脚本只在真正用到它们的文章里按需加载。

别名（Slug）、发布日期、作者、多级分类、标签、特色图片、访问密码、置顶和评论开关都支持直接从 Notion 属性映射；同时也支持自定义字段（包括 Advanced Custom Fields、Meta Box、Pods 和 JetEngine）、自定义分类法、自定义文章类型、WooCommerce 商品（含价格和库存），以及 Yoast SEO、All in One SEO、Rank Math、SEOPress、The SEO Framework 的 SEO 字段。配合 Polylang 或 WPML，还能自动关联多语言译文。

Claude 等 AI 助手可以通过 WordPress 自带的 Abilities API 和 [MCP Adapter](https://wordpress.org/plugins/mcp-adapter/) 插件，替你预览同步、执行同步或发布某个页面。

后台设置界面内置 24 种语言，支持阿拉伯语、希伯来语等 RTL 语种。

## 安装与配置

需要 WordPress 6.0+ 与 PHP 8.0+。

1. 前往 [Releases](https://github.com/Frank-Loong/Foldship/releases/latest) 下载 `foldship-<版本>.zip`，在 WordPress 后台「**插件 → 安装插件 → 上传插件**」中上传并启用。
2. 在 Notion 的[**开发者连接**](https://app.notion.com/developers/connections)里新建一个连接，从「**配置**」复制 API 令牌，再到「**内容访问权限**」里选择要同步的数据库和页面。
3. 在 WordPress 后台打开 **Foldship**，粘贴令牌、选择要发布的内容，点击**连接并开始同步**即可。

后续新版本会直接出现在「**仪表盘 → 更新**」中，像常规插件一样一键升级。数据库模板、字段映射、Webhook、短代码、AI 助手与问题排查详见[使用指南](docs/Wiki.zh_CN.md)。

> [!TIP]
> 如果你的线上站点已经有大量存量内容，建议先在测试站点试跑一次同步。

## 常见问题

**会修改 Notion 里的数据吗？**
不会，只给“读取内容”权限就够了。唯一的例外是可选的“把文章网址写回 Notion”功能，默认关闭，开启后也只会写入你指定的那个属性。

**在 WordPress 后台直接改了文章会怎样？**
Foldship 以 Notion 为唯一内容源。下次同步时，正文和已映射的字段会以 Notion 为准覆盖更新；评论以及未映射的 WordPress 字段不受影响。

**挑主题或编辑器吗？**
不挑。正文支持保存为纯 HTML，也支持保存为原生区块编辑器（Gutenberg）区块。样式自动继承当前主题的字体与配色，深色浅色模式都能自然融入。

**卸载插件后文章还在吗？**
默认保留所有已同步的文章和媒体文件；如果需要彻底清理，可以先在**高级**设置中勾选卸载时一并删除。

## 参与贡献

欢迎提 Issue 反馈 Bug、交流想法，或直接提交 PR。如果你发现某句翻译读起来别扭，或者想补充新的语言，欢迎查看[翻译说明](languages/README.md)。本地开发环境、钩子列表与测试方式见[开发者指南](docs/DEVELOPER_GUIDE-zh_CN.md)。安全漏洞请通过 [SECURITY.md](SECURITY.md) 私下反馈。

如果 Foldship 对你有帮助，点个 Star 可以让更多人看到它。

[![Star history](https://api.star-history.com/svg?repos=Frank-Loong/Foldship&type=Date)](https://www.star-history.com/#Frank-Loong/Foldship&Date)

## 致谢

感谢 [NotionNext](https://github.com/tangly1024/NotionNext)、[Elog](https://github.com/LetTTGACO/elog) 和 [notion-content](https://github.com/pchang78/notion-content) 带来的思路启发，也感谢负责渲染公式、图表和代码高亮的 [KaTeX](https://katex.org)、[Mermaid](https://mermaid.js.org) 与 [Prism](https://prismjs.com)。

<sub>[GPL-3.0](LICENSE) © Frank-Loong。本项目为独立开源项目，与 Notion Labs, Inc. 及 WordPress 基金会没有任何关联或背书关系。Notion 和 WordPress 均为各自所有者的注册商标。</sub>
