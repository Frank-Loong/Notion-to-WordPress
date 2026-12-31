**🏠 主页** • [📚 用户指南](docs/Wiki.zh_CN.md) • [📊 项目概览](docs/PROJECT_OVERVIEW-zh_CN.md) • [🚀 开发者指南](docs/DEVELOPER_GUIDE-zh_CN.md) • [🔄 更新日志](https://github.com/Frank-Loong/Notion-to-WordPress/commits)

**🌐 语言：** [English](README.md) • **中文**

---

# <img src="images/icon.svg" width="80" height="80" align="center"> Notion-to-WordPress

在 Notion 写作，在 WordPress 发布。数据库、子页面、图片和公式自动保持同步。

![GitHub Stars](https://img.shields.io/github/stars/Frank-Loong/Notion-to-WordPress?style=social) ![Release](https://img.shields.io/github/v/tag/Frank-Loong/Notion-to-WordPress) ![License](https://img.shields.io/github/license/frank-loong/notion-to-wordpress)

## 简介

**Notion-to-WordPress** 是一个 WordPress 插件，把 Notion 数据库中的页面发布为 WordPress 文章，并自动保持更新。你只在 Notion 中写作和管理，网站随之变化，不需要复制粘贴。

<p align="center">
  <img src="images/settings-overview-zh_CN.png" alt="插件概览" width="90%"><br/>
  <em>一个按钮开始同步，也可以完全交给定时任务</em>
</p>

<p align="center">
  <img src="images/published-page.webp" alt="发布后的页面" width="90%"><br/>
  <em>WordPress 中的效果：标注、待办、公式、化学式、流程图，以及画廊和看板视图</em>
</p>

<details>
<summary>录屏：Notion 中的页面，和同步后的 WordPress 文章</summary>
<p align="center"><img src="images/demo-notion-page-zh_CN.gif" alt="Notion 页面" width="90%"></p>
<p align="center"><img src="images/demo-wordpress-post-zh_CN.gif" alt="WordPress 文章" width="90%"></p>
</details>

## 特点

**自动保持同步**
- 默认每 10 分钟检查一次，也可以手动同步，或通过 Webhook 在页面变化后很快更新
- 只处理有变化的页面；同步期间或出错时的修改不会丢失，下次继续处理
- 分成短步骤在后台运行，超时或中断后从断点继续；自动应对 Notion 的限流和临时故障

**内容完整**
- 列表、表格、折叠、标注、分栏、嵌入等区块，不限长度和嵌套层数
- 代码按语法着色（约 50 种语言），并可一键复制
- KaTeX 公式、mhchem 化学式和 Mermaid 图表，从本站加载，并且只在需要的页面加载
- 内嵌数据库显示为表格、画廊、列表或看板，沿用 Notion 视图的筛选和排序
- 子页面独立发布并保留层级，已同步页面之间的链接自动改为本站链接
- 图片和附件保存在媒体库中，每个文件只保存一次
- 可以保存为 HTML，也可以保存为区块编辑器能够编辑的区块

**不会误删**
- 只有 Notion 明确返回“页面已在回收站”时，文章才移入 WordPress 回收站；网络故障或取消授权不会影响文章
- 在 Notion 中恢复页面，文章也会恢复

**适合你的网站**
- 可以映射标题、网址别名、状态、日期、作者、摘要、分类、标签、特色图片和访问密码
- 可以写入自定义字段、Advanced Custom Fields 和自定义分类法，以及 Yoast SEO、Rank Math、SEOPress 和 The SEO Framework 的标题、描述和关键词
- 支持多个数据库，每个数据库可以有自己的文章类型

**用起来舒服**
- 简洁的设置界面，适合电脑和手机，有浅色和深色、中文和英文。输入时自动匹配 Notion 属性，出错时在原处说明原因
- 可以在文章列表中更新单篇文章，用 WP-CLI 预览同步结果，在“站点健康”中查看问题
- 新版本会出现在 **仪表盘 → 更新** 中，一键安装

完整的区块支持情况见[内容兼容性](docs/CONTENT_COMPATIBILITY.md)。

## 快速上手

需要 WordPress 6.0 和 PHP 8.0 或更高版本。

1. **安装**：在 [Releases](https://github.com/Frank-Loong/Notion-to-WordPress/releases) 下载 ZIP，在 WordPress 后台上传并启用
2. **连接**：在 Notion 中创建集成并添加到数据库，把密钥和数据库链接粘贴到 WordPress
3. **同步**：点击“立即同步”

[📚 用户指南](docs/Wiki.zh_CN.md)包含图文步骤、数据库模板、Webhook 设置和问题排查。

> **在正式站点上首次同步之前**，请先在测试站点上用自己的数据库同步一次，并保留备份。自动化测试在真实的 WordPress 和 MySQL 上运行，但 Notion 一侧使用模拟的 API。

## 贡献 ⭐
如果这个项目帮助到了你，请 **点个 ⭐Star 支持一下**！同时欢迎 PR、Issue、翻译与任何形式的贡献。

* [参与贡献](CONTRIBUTING.md)和[🚀 开发者指南](./docs/DEVELOPER_GUIDE-zh_CN.md)
* [提交 Issue](https://github.com/Frank-Loong/Notion-to-WordPress/issues)
* [功能请求](https://github.com/Frank-Loong/Notion-to-WordPress/discussions)
* [报告安全漏洞](SECURITY.md)

## 致谢与参考

本项目的开发过程中参考了以下优秀的开源项目，在此表示感谢：

- **[NotionNext](https://github.com/tangly1024/NotionNext)** - 基于 Notion 的强大静态博客系统，为 Notion API 集成和内容处理提供了宝贵的参考
- **[Elog](https://github.com/LetTTGACO/elog)** - 支持多平台的开源博客写作客户端，为多平台内容同步提供了优秀的参考方案
- **[notion-content](https://github.com/pchang78/notion-content)** - 内容管理解决方案，帮助我们完善了 Notion 内容处理的方法

感谢这些项目及其维护者对开源社区的贡献，正是有了他们的努力，才让本项目得以实现。

## 📄 许可证

本项目基于 [GPL-3.0](LICENSE) 许可证开源。

## 🌟 Star 历史

[![Star History Chart](https://api.star-history.com/svg?repos=Frank-Loong/Notion-to-WordPress&type=Date)](https://www.star-history.com/#Frank-Loong/Notion-to-WordPress&Date)

---

<div align="center">

**[⬆️ 返回顶部](#简介) • [📚 用户指南](docs/Wiki.zh_CN.md) • [📊 项目概览](docs/PROJECT_OVERVIEW-zh_CN.md) • [🚀 开发者指南](docs/DEVELOPER_GUIDE-zh_CN.md) • [🔄 更新日志](https://github.com/Frank-Loong/Notion-to-WordPress/commits)**

© 2025–2026 Frank-Loong · GPL-3.0

</div>
