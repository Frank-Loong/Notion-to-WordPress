[🏠 主页](../README-zh_CN.md) • **📚 用户指南** • [📊 项目概览](PROJECT_OVERVIEW-zh_CN.md) • [🧩 内容兼容性](CONTENT_COMPATIBILITY.md) • [🚀 开发者指南](DEVELOPER_GUIDE-zh_CN.md)

**🌐 语言：** [English](Wiki.md) • **中文**

---

# 用户指南

- [环境要求](#环境要求)
- [快速开始](#快速开始)
- [同步方式](#同步方式)
- [字段映射](#字段映射)
- [内容如何显示](#内容如何显示)
- [删除与恢复](#删除与恢复)
- [排查问题](#排查问题)
- [高级](#高级)
- [获取帮助](#获取帮助)

## 环境要求

| 项目 | 要求 |
| --- | --- |
| WordPress | 6.0 或更高 |
| PHP | 8.0 或更高，启用 `curl`、`mbstring`、`json`；建议启用 `dom`（读取网页卡片信息） |
| 数据库 | MySQL 或 MariaDB |
| 网络 | 服务器能访问 `api.notion.com`，以及 Notion 的文件地址（`*.amazonaws.com`） |
| Notion | 能创建集成，并能把集成添加到数据库 |

首次使用建议先在测试站点上同步一次，确认效果后再用于正式站点。

## 快速开始

### 1. 准备 Notion 数据库

可以使用现有的数据库，也可以复制模板：

- [中文模板](https://frankloong.notion.site/22a7544376be808abbadc3d09fde153d?v=22a7544376be813dba3c000c778c0099&source=copy_link)
- [英文模板](https://frankloong.notion.site/22a7544376be80799930fc75da738a5b?v=22a7544376be819793c8000cc2623ae3&source=copy_link)
- [NotionNext](https://github.com/tangly1024/NotionNext) 的[中文模板](https://tanghh.notion.site/02ab3b8678004aa69e9e415905ef32a5?v=b7eb215720224ca5827bfaa5ef82cf2d)：字段名相同，同一个数据库可以同时用于两个站点

<img src="../images/template-zh_CN.png" alt="中文模板" width="600">

数据库只需要一个标题属性。没有“状态”属性时，所有页面都会保存为草稿。

### 2. 创建集成

1. 打开 [Notion 集成页面](https://www.notion.so/profile/integrations)，新建一个内部集成，并选择数据库所在的工作区。
2. 权限只需要“读取内容”。如果要把“人员”属性写入 WordPress，还需要允许读取用户信息。插件从不修改 Notion 中的内容。
3. 复制集成的密钥（以 `ntn_` 或 `secret_` 开头）。

<img src="../images/notion-internal-integration-key-zh_CN.png" alt="复制集成密钥" width="600">

### 3. 授权数据库

打开数据库，在右上角“···”菜单的“连接”中添加刚才的集成，然后复制数据库的链接。

<img src="../images/notion-database-id-zh_CN.png" alt="把集成连接到数据库" width="600">

### 4. 安装插件

在 [Releases](https://github.com/Frank-Loong/Notion-to-WordPress/releases) 下载 ZIP，在 WordPress 后台的“插件 → 安装插件 → 上传插件”中上传并启用。

也可以使用 WP-CLI：

```bash
wp plugin install notion-to-wordpress-<版本>.zip --activate
```

### 5. 连接并同步

1. 打开 **Notion to WordPress → 连接与同步**，粘贴密钥和数据库链接。
2. 点击“测试连接”，成功后保存。
3. 回到“概览”，点击“智能同步”。

<img src="../images/settings-connection-zh_CN.png" alt="连接与同步" width="720">

同步开始后可以离开页面，它会在后台继续。结束后，“概览”会显示新增、更新、移除和失败的数量；失败的页面会列出原因。

需要同步多个数据库时，在“更多数据库”中每行填写一个链接，或 `名称|链接`。所有数据库使用同一套字段映射。

## 同步方式

| 方式 | 说明 |
| --- | --- |
| **智能同步** | 只处理有变化的页面。适合日常使用 |
| **完全同步** | 重新导入所有页面。怀疑内容不一致时使用 |
| **定时同步** | 默认每 10 分钟一次，可改为每小时到每月，或仅手动 |
| **Webhook** | Notion 中的页面变化后很快更新，不必等待定时同步 |

同一时间只有一个同步在运行。同步分成多个短步骤，超时或中断后从断点继续。遇到 Notion 限流或临时故障会自动重试；仍然失败的页面，会在下次同步时再次处理。

### 定时同步没有按时运行

WordPress 的定时任务依赖网站访问。访问量较少，或设置了 `DISABLE_WP_CRON` 时，请让服务器定期请求一次 `wp-cron.php`：

```
*/5 * * * * curl -s https://你的域名/wp-cron.php >/dev/null
```

### 设置 Webhook

网站需要能从互联网访问，并使用 HTTPS。

1. 在“连接与同步”中启用“接收 Notion 的变更通知”，然后**保存设置**。
2. 复制显示的地址。在 Notion 集成的 **Webhooks** 页面创建订阅，粘贴该地址，并选择页面、数据库和数据源的事件。
3. Notion 会向网站发送验证令牌。回到插件设置，点击“刷新”，复制令牌并填回 Notion。

地址中包含密钥，请不要公开。保存令牌后，插件只接受签名正确的通知。如果在 Notion 中重新创建了订阅，请先点击“重新接收”。

建议同时保留定时同步：Webhook 通知可能延迟或丢失，定时同步会补上遗漏的变化。

## 字段映射

在“字段映射”中填写 Notion 属性的名称。多个备选名称用英文逗号分隔，使用第一个存在的属性。

| WordPress 字段 | 默认的属性名称 | Notion 属性类型 | 说明 |
| --- | --- | --- | --- |
| 标题 | `Title`、`标题` | 标题 | 找不到时使用数据库的标题属性 |
| 状态 | `Status`、`状态` | 选择、状态 | 见下表 |
| 文章类型 | `Type`、`类型` | 选择 | `Post`、`Page`、`文章`、`页面`，或自定义文章类型的名称；其他值按文章处理 |
| 发布日期 | `Date`、`日期` | 日期 | 没有时间的日期按网站时区的零点处理；将来的日期会定时发布 |
| 摘要 | `Summary`、`摘要`、`Excerpt` | 文本 | |
| 特色图片 | `Featured Image`、`特色图片` | 文件、URL | |
| 分类 | `Categories`、`分类`、`Category` | 多选、选择 | 不存在的分类会自动创建 |
| 标签 | `Tags`、`标签`、`Tag` | 多选、选择 | |
| 访问密码 | `Password`、`密码` | 文本 | 有值时发布为密码保护的文章 |

| Notion 状态 | WordPress |
| --- | --- |
| `Published`、`Publish`、`Public`、`Live`、`已发布`、`公开`、`上线` | 已发布 |
| `Private`、`私密` | 私密 |
| 其他值或留空 | 草稿 |

**谁说了算？** Notion 是唯一的内容来源。正文和数据库中存在的映射字段始终与 Notion 一致，在 Notion 中清空，WordPress 中也会清空。数据库中没有的字段、作者、评论，以及其他插件的数据不会改变。

### 自定义字段

可以把任意 Notion 属性保存为 WordPress 自定义字段，供主题或其他插件使用。例如把“阅读时间”（数字）保存到 `reading_time`。支持的类型：文本、数字、日期、复选框、选择、多选、URL、电子邮件、电话、富文本。

## 内容如何显示

各类 Notion 区块的转换方式见[内容兼容性](CONTENT_COMPATIBILITY.md)。

- **公式和图表**：KaTeX、mhchem 和 Mermaid 随插件提供，只在包含公式或图表的页面加载。也可以改为从 CDN 加载。
- **内嵌数据库**：显示为表格、画廊、列表或看板，沿用 Notion 视图的筛选、排序和可见属性。可以在“内容显示”中为单个数据库指定视图或布局。
- **子页面**：作为独立页面发布，保留上下级关系，公开状态和密码与父页面相同。
- **链接**：指向已同步页面的链接会改为本站链接，指向单个区块的链接会保留位置。其他 Notion 页面仍链接到 Notion。
- **图片和附件**：保存在媒体库中，每个文件只保存一次，最大 50 MB。出于安全考虑，不保存 SVG 和 HTML 文件。
- **网页嵌入**：允许列表中的网站直接嵌入，其他网站显示为带标题和封面的卡片。
- **保存格式**：可以选择 HTML 或区块编辑器的区块，前台显示相同。

## 删除与恢复

- 只有 Notion 明确返回“页面已在回收站”时，对应的文章才会移入 WordPress 回收站（也可以改为草稿，或不处理）。
- 网络故障、限流、取消授权或更改密钥都不会移除任何文章。
- 在 Notion 中恢复页面后，原来的文章也会恢复，链接和评论不变。
- 在 WordPress 中移入回收站的文章会保持删除状态，直到 Notion 中的页面再次被编辑。
- 给文章添加自定义字段 `_notion_protect_from_deletion`，值为 `yes`，可以避免它被插件移除。

## 排查问题

先看“概览”中的失败原因，再看“高级与日志”中的日志。需要更多信息时，把“记录内容”改为“全部”，重现问题后改回来。

| 现象 | 检查 |
| --- | --- |
| 密钥无效 | 重新复制密钥，确认集成没有被删除 |
| 找不到数据库 | 在 Notion 中把集成添加到该数据库的“连接”；链接应指向原始数据库，而不是包含它的页面 |
| 页面成了草稿 | 检查状态属性的名称和值，见[字段映射](#字段映射) |
| 子页面更新较慢 | Notion 不会随数据库一起报告子页面的变化，定时同步每次最多检查 100 个。启用 Webhook 后很快更新 |
| 图片仍来自外部地址 | 服务器无法下载该文件，或类型不允许、超过 50 MB。原因见日志 |
| 公式或图表显示为源代码 | 语法有误时会显示原文；否则检查浏览器控制台，并确认主题调用了 `wp_footer()` |
| 提示区域显示“定时任务没有按时运行” | 见[定时同步没有按时运行](#定时同步没有按时运行) |
| Webhook 返回 403 | 签名不匹配：点击“重新接收”，再在 Notion 中重新验证。也请检查“允许的 IP” |
| Webhook 返回 404 | 尚未启用或保存；或地址已改变，请重新复制 |
| 前台内容没有更新 | 清空页面缓存插件或 CDN 的缓存 |

检查服务器能否访问 Notion：

```bash
curl -sS -o /dev/null -w '%{http_code}\n' https://api.notion.com/v1/users/me
```

返回 `401` 表示可以访问（请求中没有密钥）。

## 高级

- **同时进行的请求数**：默认 5。遇到限流时会自动降低，通常不需要修改。
- **数据库索引**：文章有数万篇时，可以在“高级与日志”中创建索引，加快查找。
- **WP-CLI**：立即执行一次定时同步：

  ```bash
  wp cron event run notion_cron_import
  ```

- **过滤器**：

  | 名称 | 作用 |
  | --- | --- |
  | `notion_to_wordpress_load_math_assets` | 返回 `false` 时不加载 KaTeX 和 Mermaid，例如主题已经提供 |
  | `notion_to_wordpress_use_external_featured_image` | 返回 `true` 时，外部网站的特色图片只保存地址（自定义字段 `_notion_featured_image_url`），不下载 |

- **日志**保存在 `wp-content/uploads/notion-to-wordpress-logs/`，文件名不可猜测，默认保留 30 天。密钥不会写入日志。
- **卸载**：删除插件时会清除设置和日志。文章和附件默认保留，重新安装后可以继续同步。如需一并删除，请先在“高级与日志”中选择。

## 获取帮助

请在 [GitHub Issues](https://github.com/Frank-Loong/Notion-to-WordPress/issues) 报告问题，并附上 WordPress、PHP 和插件的版本、重现步骤，以及相关的日志。发布日志前，请检查其中是否有不想公开的页面标题或链接。
