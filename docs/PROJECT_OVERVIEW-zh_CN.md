[Foldship](../README-zh_CN.md) · [使用指南](Wiki.zh_CN.md) · [支持的内容](CONTENT_COMPATIBILITY-zh_CN.md) · **架构与原理** · [开发者指南](DEVELOPER_GUIDE-zh_CN.md) · [English](PROJECT_OVERVIEW.md)

# 架构与原理

本文简要介绍 Foldship 的设计目标、核心取舍、可靠性保障以及代码结构，适合想了解插件内部机制的开发者阅读。

## 设计目标

- **单一内容源**：以 Notion 为唯一数据源。每次同步都会更新 WordPress 中受管的正文与映射字段，同时保留评论与未映射字段不动。
- **完整呈现**：数学公式、化学式、Mermaid 图表、全部 10 种内嵌数据库视图、任意层级的嵌套区块与子页面树都在本站本地渲染。
- **媒体本地化与瘦身**：上传至 Notion 的文件会自动转存至 WordPress 媒体库并按稳定链接哈希去重（也支持压缩转 WebP 或托管到 Cloudflare R2）；外链图片默认保持原地址，也可按需开启本地保存。没有特色图片的文章可选在服务器本地自动绘制 1200×630 带标题封面。
- **灵活的同步触发**：默认每 10 分钟增量定时同步，同时支持后台手动同步、WP-CLI 触发以及 Notion Webhook 实时推送。
- **零误删底线**：只有在 Notion API 明确确认页面已进入回收站时，才处理对应的 WordPress 文章。

### 刻意不做的功能

- **双向同步**：当两端都可以同时编辑同一篇正文时，冲突与互相覆盖迟早会发生。Foldship 唯一可选写回 Notion 的数据，只有已发布文章的固定链接。
- **强制第三方中转**：你的 WordPress 服务器直接请求 `api.notion.com`，无需注册外部账号或购买中转订阅。（可选的自托管工具——Cloudflare Worker [foldship-edge](https://github.com/Frank-Loong/foldship-edge) 与独立 Go 引擎 [foldship-engine](https://github.com/Frank-Loong/foldship-engine)——全部开源独立部署在你自己的账号或机器下。）
- **免费/付费拆分**：所有功能都在同一个开源代码库中，不设 Pro 版或付费限制。

## 可靠性保障机制

| 异常场景 | 处理策略 |
| --- | --- |
| Notion 限流（`429`）或临时 `5xx` 错误 | 严格遵守 `Retry-After` 并采用指数退避重试；触发限流时自动将并发度减半。重试仍失败时保留线上已有文章，留待下次同步续跑。 |
| PHP 超时或内存耗尽中断 | 同步按短步骤推进，每处理完一篇即持久化进度；下次前端轮询、Cron 或 Webhook 会从断点接续。连续多次导致崩溃的页面会被自动跳过并记录，直到该页面再次编辑或手动全量同步时才重新尝试。 |
| 多个同步同时触发 | 通过 `wp_options` 上的原子 CAS 锁（`Sync_Lock`）确保全站同一时刻只有一个同步任务运行，杜绝重复建文。 |
| 同步进行期间又有新编辑 | 记录本次同步开始时间（并预留 2 分钟重叠窗口），确保同步期间产生的修改一定会被下一次增量同步捕获。 |
| 页面区块读取不完整 | 完整拉取整棵区块树后才会进入转换与入库阶段；只要任意子请求失败，绝不写入残缺 HTML。 |
| 页面从数据库列表中消失 | 不做草率删除，而是逐个调用 `GET /v1/pages/{id}` 二次确认；仅当返回 `in_trash: true` 或 `archived: true` 时才移入回收站或转草稿。权限撤销（`404`/`403`）绝不删文。 |
| Notion 文件签名链接过期 | 上传文件永久存入媒体库（或已配置的 R2 桶）；下载失败的页面不会写入完成指纹，后续同步会自动重试（最多 3 次）。 |
| 伪造 Webhook 请求 | 回调接口同时校验高熵随机路径令牌与 HMAC-SHA256 签名（并支持可选 IP 白名单）。即便请求通过校验，也只会触发插件持自身令牌去 Notion 重新拉取内容，绝不直接写入请求体中的数据。 |

## 代码结构

```text
Notion API ◀── API（重试、限流降速、并发批请求、分页）
                  │
Sync_Manager ── Import_Coordinator ── Integrator ──▶ WordPress
（任务、锁、      （变更检测、队列、     （文章、分类法、
 断点持久化）       删除核验）           媒体与内链重写）
                  │
   Content_Converter · Database_Renderer · Metadata_Extractor · Attachment_Processor
         （区块转换、内嵌数据库视图、属性映射、本地媒体处理）
                  │
            Cache_Purger（同步后自动清理主流页面缓存插件）
```

| 目录 | 职责 |
| --- | --- |
| `includes/services` | Notion API 客户端、区块转换器、内嵌数据库视图渲染、元数据提取、媒体下载去重与 WebP/封面生成、同步任务管理 |
| `includes/handlers` | 导入编排、文章/字段/SEO/多语言写入（ACF、Meta Box、Pods、JetEngine 字段与 WooCommerce 商品）、Webhook 接收与队列、远程推送接口、网址写回 Notion、自动缓存清理、群聊消息通知 |
| `includes/framework` | 插件启动、安装/卸载/定时任务维护、前台按需资源加载、`[foldship_nav]` 与 `[foldship_database]` 短代码、WordPress 6.9 AI Abilities API、旧链接 301 重定向、WP-CLI 命令、GitHub 更新器、PSR-4 自动加载器 |
| `includes/core`、`includes/utils` | 配置项定义与校验、富文本与站内链解析、KSES 与 SSRF 安全防护、滚动日志、原子同步锁、并发 HTTP 传输、可选 `postmeta` 索引 |
| `admin`、`src` | 后台设置应用、文章列表/编辑器/工具栏快捷操作、站点健康检查；TypeScript 与 SCSS 源码 |

插件**没有任何 Composer 运行时依赖**，也**不创建任何自定义数据表**。

## 测试体系

| 测试层级 | 覆盖范围 |
| --- | --- |
| `tests/unit` | 内容转换快照、属性映射、增量指纹、删除证据、缓存清理、`[foldship_nav]` 目录树、配置校验以及 24 种语言译文完整性 |
| `tests/e2e/scenarios` | 在真实 WordPress + MySQL 上对接可编程 Mock Notion 服务（`mock-notion.js`）：数据完整性、增量同步、删除与恢复、断网/限流恢复、媒体处理、多层子页面、SEO/ACF/Polylang 集成、钩子、WP-CLI、升级迁移、多站点与彻底卸载 |
| `tests/e2e/browser.js` | 基于 Playwright + axe-core 的真实 Chromium 测试：文章排版、数学公式、Mermaid 图表、全部数据库视图、移动端宽度、深浅色主题对比度以及 LTR/RTL 后台界面 |

CI 会在每次推送和 PR 时，覆盖 PHP 8.0–8.5 以及最低支持版本（WordPress 6.0）与最新稳定版 WordPress。

## 已知限制

- **PR CI 使用 Mock API**：常规自动化测试通过本地 Mock 服务运行；每次发版前以及配置 Secrets 后的[每周实测工作流](DEVELOPER_GUIDE-zh_CN.md#每周实测真实-notion)会同步真实的 Notion 数据库。
- **子页面变更感知**：Notion 数据库查询不会反映子页面的编辑时间，因此定时同步采用轮询机制（每轮最多检查 100 个子页面）；启用 Webhook 后子页面改动会立即同步。
- **表单视图**：Notion 表单视图在站点上展示为跳转按钮，提交仍需前往 Notion 页面完成。
- **地图视图**：仅当 Notion `place` 属性包含经纬度坐标（即通过 Notion 地点下拉建议选定）时才会显示地图图钉。
- **单向同步**：在 WordPress 后台对文章做的修改不会写回 Notion。
- **WPML 测试方式**：Polylang 使用真实插件进行端到端测试；WPML 为付费商业插件，测试覆盖其公开文档约定的钩子。
- **多站点网络（Multisite）**：各子站各自独立维护 Notion 配置，不提供全网络统一设置页。
