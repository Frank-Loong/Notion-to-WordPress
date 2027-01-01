[Foldship](../README-zh_CN.md) · [使用指南](Wiki.zh_CN.md) · [支持的内容](CONTENT_COMPATIBILITY.md) · **工作原理** · [开发者指南](DEVELOPER_GUIDE-zh_CN.md) · [English](PROJECT_OVERVIEW.md)

# 工作原理

Foldship 把 Notion 页面发布为 WordPress 文章，并保持同步。这一页写给想了解内部原理的人。

## 目标

- Notion 是唯一的内容来源，同步覆盖 WordPress 中受管的内容。
- 内容完整、准确，包括公式、图表、内嵌数据库和子页面。
- 上传到 Notion 的图片和附件保存在自己的网站上，外链图片仍引用原地址。
- 默认每 10 分钟自动同步，也可以手动同步或使用 Webhook。
- 只有确认来源已删除，才移除文章。

有几件事是有意不做的：

- **双向同步**：两边都能改，迟早有一边的修改会丢。唯一能写回 Notion 的，是文章的网址。
- **经过第三方服务**：你的服务器直接访问 Notion。
- **付费版**：所有功能都在插件里。

## 如何保证

| 可能出现的问题 | 处理方式 |
| --- | --- |
| Notion 限流或临时故障 | 按 Notion 要求的时间等待并重试。仍然失败时，保留已发布的内容，下次继续 |
| 进程超时或崩溃 | 同步分成短步骤，并保存进度，由下一个请求继续。反复导致崩溃的页面会被跳过并报告 |
| 多个同步同时触发 | 数据库中的锁保证同一时间只有一个同步，不会产生重复的文章 |
| 同步期间又有修改 | 记录开始时间，下一次同步会再次检查这段时间内修改的页面 |
| 读取不完整 | 页面中任何一部分读取失败时，都不会保存不完整的内容 |
| 页面从数据库中消失 | 逐个读取，只有 Notion 明确返回“已在回收站”时才处理 |
| 文件链接过期 | 文件保存到媒体库；下载失败时会在之后的同步中重试 |
| 伪造的 Webhook | 校验秘密地址和签名；即使通知是伪造的，也只会触发一次读取，不会改变内容 |

## 结构

```
Notion API ← API（重试、限流、并发、分页）
                │
Sync_Manager ── Import_Coordinator ── Integrator → WordPress
（任务、锁、进度） （决定导入哪些页面）  （写入文章、分类、图片）
                │
       Content_Converter、Database_Renderer、Metadata_Extractor、Attachment_Processor
                （区块、内嵌数据库及其视图、字段、文件）
```

| 目录 | 内容 |
| --- | --- |
| `includes/services` | Notion API、内容转换、文件，以及同步任务 |
| `includes/handlers` | 导入页面、写入文章、字段和语言、Webhook |
| `includes/framework` | 启动、安装和升级、前台资源、WP-CLI、自动加载 |
| `includes/core`、`includes/utils` | 设置、文本、安全、日志、锁、并发请求 |
| `admin`、`src` | 设置界面、文章列表和站点健康；TypeScript 和 SCSS |

不需要 Composer 的运行时依赖，也不创建数据表。

## 测试

| 测试 | 范围 |
| --- | --- |
| `tests/unit` | 内容转换、字段、增量判断、删除依据和设置 |
| `tests/e2e/scenarios` | 真实的 WordPress 和 MySQL，模拟的 Notion API：数据完整性、增量同步、删除、故障恢复、媒体、层级、字段、多语言、钩子、WP-CLI、更新和卸载 |
| `tests/e2e/browser.js` | 浏览器中的文章、设置界面、文章列表和编辑器：公式、图表、全部视图、手机宽度、深色主题、对比度、从左到右和从右到左的语言 |

CI 在最低支持的版本（WordPress 6.0、PHP 8.0）和最新的 WordPress 上运行这些测试。

## 已知限制

- 自动化测试使用模拟的 Notion API。每次发布之前，以及[设置后](DEVELOPER_GUIDE-zh_CN.md#每周用真实的-notion-检查)的每周，还会同步真实 Notion 中的一个数据库。
- Notion 不会主动报告子页面的变化，定时同步每次最多检查 100 个；启用 Webhook 后很快更新。
- 表单需要在 Notion 的网页上填写。
- 地图只显示有坐标的地点；在 Notion 的建议中选择地点时，会自动带上坐标。
- 同步是单向的，在 WordPress 中的修改不会出现在 Notion 中。
- 多语言用真实的 Polylang 测试过。WPML 是付费插件，只按它公开的钩子测试。
- 在 WordPress 多站点网络中，每个站点单独设置，没有整个网络的统一设置。
