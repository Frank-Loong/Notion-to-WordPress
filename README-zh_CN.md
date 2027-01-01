<div align="center">

<img src="assets/icon.svg" width="96" height="96" alt="">

# Foldship

**在 Notion 写作，在 WordPress 发布。**

[![Release](https://img.shields.io/github/v/release/Frank-Loong/Foldship?color=ea3f2b)](https://github.com/Frank-Loong/Foldship/releases)
[![Checks](https://github.com/Frank-Loong/Foldship/actions/workflows/ci.yml/badge.svg)](https://github.com/Frank-Loong/Foldship/actions/workflows/ci.yml)
[![License](https://img.shields.io/github/license/Frank-Loong/Foldship)](LICENSE)

[下载](https://github.com/Frank-Loong/Foldship/releases/latest) · [使用指南](docs/Wiki.zh_CN.md) · [支持的内容](docs/CONTENT_COMPATIBILITY.md) · [更新日志](https://github.com/Frank-Loong/Foldship/releases) · [English](README.md)

<img src="images/hero-zh_CN.webp" alt="在 Notion 中写的文章，以及插件的设置界面" width="100%">

</div>

Foldship 是一个免费开源的 WordPress 插件。它把 Notion 数据库里的页面变成文章，也能把一个页面连同子页面变成手册或知识库。你只管在 Notion 里写，网站会自己跟上，不用复制粘贴，也不经过第三方服务。

## 两步就能开始

粘贴集成密钥，再从列表里选一个数据库或页面。其他设置不动也能用。

<img src="images/demo-setup-zh_CN.webp" alt="录屏：粘贴密钥和链接，发布十个页面" width="100%">

## 数据库还是 Notion 里的样子

表格、看板、画廊、列表、日历、时间线、图表、地图、表单和仪表盘，都保留你设置的筛选、分组和颜色。打开“显示全部视图”，访客也能自己切换。

<img src="images/demo-views-zh_CN.webp" alt="录屏：同一个数据库的表格、看板、日历、时间线、图表和仪表盘" width="100%">

## 页面里的其他内容也是

分栏、折叠、标注、标签页、同步块、待办、代码着色、KaTeX 公式、化学式、Mermaid 图表、网页嵌入、PDF 都支持，嵌套多少层都行。子页面会单独发布。页面之间的链接，哪怕指向某一段，在你的网站上也照样能点。

<img src="images/published-page-zh_CN.webp" alt="发布后的页面，包含标注、分栏、公式、代码和流程图" width="100%">

## 可以放心交给它

- **更新快**：只读取改过的页面。默认每 10 分钟一次，也可以手动点一下，或者用 Webhook 即时更新。
- **断了能接上**：遇到超时、限流或崩溃，下次从断的地方继续。页面没读完整，文章就保持原样。
- **不乱删**：只有 Notion 确认页面在回收站里，文章才会移入回收站。页面恢复，文章也跟着恢复。
- **图片不会失效**：Notion 的文件链接很快过期，所以上传的文件会存进媒体库。其他网站的图片直接引用原地址。
- **发不发布你说了算**：状态用什么词由你定，可以先送审，也可以把草稿留在 Notion。万一同步停了，会发邮件告诉你。
- **不添负担**：不用注册，不收集数据，不加数据表。脚本只在用得到的页面加载。

网址别名、日期、作者、分类、标签、特色图片和密码都来自 Notion 属性，置顶和评论开关用复选框控制。自定义字段、Advanced Custom Fields、自定义分类法，以及 Yoast SEO、All in One SEO、Rank Math、SEOPress 和 The SEO Framework 的 SEO 信息也可以。装了 Polylang 或 WPML，还能把各语言的译文关联起来。

设置界面有 24 种语言。

## 安装

需要 WordPress 6.0 和 PHP 8.0 或更高版本。

1. 在 [Releases](https://github.com/Frank-Loong/Foldship/releases/latest) 下载 `foldship-<版本>.zip`，在“插件 → 安装插件 → 上传插件”中上传并启用。
2. 在 Notion 中创建一个[内部集成](https://www.notion.so/profile/integrations)，并在数据库或页面的“··· → 连接”中添加它。
3. 在 WordPress 中打开 **Foldship**，粘贴密钥，选择要发布的内容，点击“连接并开始同步”。

新版本会出现在“仪表盘 → 更新”中。数据库模板、字段名称、Webhook 和问题排查见[使用指南](docs/Wiki.zh_CN.md)。

> [!TIP]
> 如果网站上已经有内容，建议先在测试站点上试一次。

## 常见问题

**会改动 Notion 里的内容吗？** 不会，有读取权限就够了。只有一个例外，默认关闭：可以把文章的网址写回对应的页面。

**在 WordPress 里改了文章会怎样？** 以 Notion 为准：那边再有改动时，正文和对应的字段会被替换。评论和其他数据不受影响。

**需要特定的编辑器或主题吗？** 不需要。页面可以保存为 HTML，也可以保存为区块编辑器的区块；字体和颜色跟随主题，浅色深色都适用。

**卸载后内容还在吗？** 文章和图片都会保留。

## 参与贡献

欢迎报告问题、提想法、提交 PR。翻译也很需要帮忙：哪句话读着别扭，或者缺你的语言，可以[看这里](languages/README.md)。开发环境、钩子和测试见[开发者指南](docs/DEVELOPER_GUIDE-zh_CN.md)。[安全问题](SECURITY.md)请私下报告。

如果觉得有用，点个 Star，能让更多人看到它。

[![Star history](https://api.star-history.com/svg?repos=Frank-Loong/Foldship&type=Date)](https://www.star-history.com/#Frank-Loong/Foldship&Date)

## 致谢

感谢 [NotionNext](https://github.com/tangly1024/NotionNext)、[Elog](https://github.com/LetTTGACO/elog) 和 [notion-content](https://github.com/pchang78/notion-content) 带来的启发，以及负责绘制公式、图表和代码的 [KaTeX](https://katex.org)、[Mermaid](https://mermaid.js.org) 和 [Prism](https://prismjs.com)。

<sub>[GPL-3.0](LICENSE) © Frank-Loong。本项目独立开发，与 Notion Labs, Inc. 和 WordPress 基金会没有关联，也未获其认可。Notion 和 WordPress 是其各自所有者的商标。</sub>
