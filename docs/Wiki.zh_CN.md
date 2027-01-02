[Foldship](../README-zh_CN.md) · **使用指南** · [支持的内容](CONTENT_COMPATIBILITY-zh_CN.md) · [架构与原理](PROJECT_OVERVIEW-zh_CN.md) · [开发者指南](DEVELOPER_GUIDE-zh_CN.md) · [English](Wiki.md)

# 使用指南

- [环境要求](#环境要求)
- [快速开始](#快速开始)
- [同步方式与 Webhook](#同步方式与-webhook)
- [字段映射](#字段映射)
- [让 AI 助手帮你发布](#让-ai-助手帮你发布)
- [多语言站点](#多语言站点)
- [内容渲染与知识库](#内容渲染与知识库)
- [删除与恢复](#删除与恢复)
- [问题排查](#问题排查)
- [高级选项](#高级选项)
- [获取帮助](#获取帮助)

## 环境要求

| 项目 | 要求 |
| --- | --- |
| WordPress | 6.0 及以上 |
| PHP | 8.0 及以上，需启用 `curl`、`mbstring`、`json` 扩展；建议启用 `dom`（用于抓取书签卡片信息） |
| 数据库 | MySQL 或 MariaDB |
| 出站网络 | 服务器能够正常访问 `api.notion.com` 及 Notion 文件域名（`*.amazonaws.com`、`*.notionusercontent.com`） |
| Notion 权限 | 可以创建连接，并授权它访问目标数据库或页面 |

> [!TIP]
> 如果你的线上站点已经有存量内容，建议先在测试站点试跑一次同步，再接入生产环境。

## 快速开始

### 1. 准备 Notion 数据库（或根页面）

你可以直接接入现有的 Notion 数据库，也可以复制下面现成的模板快速开始：

- [中文模板](https://frankloong.notion.site/22a7544376be808abbadc3d09fde153d?v=22a7544376be813dba3c000c778c0099&source=copy_link)
- [英文模板](https://frankloong.notion.site/22a7544376be80799930fc75da738a5b?v=22a7544376be819793c8000cc2623ae3&source=copy_link)
- [NotionNext 中文模板](https://tanghh.notion.site/02ab3b8678004aa69e9e415905ef32a5?v=b7eb215720224ca5827bfaa5ef82cf2d)——字段名称完全兼容，同一个数据库可以[同时喂给两个站点](#与-notionnext-共用数据库)

Foldship 模板是一个写纸船的小博客，其中《一页看完 Notion 的所有区块》列出了 Foldship 能发布的每种内容，包括全部十种数据库视图；其余几篇演示子页面、访问密码、草稿和私密文章。

<img src="../images/template-zh_CN.webp" alt="Notion 里的 Foldship 模板：每行一个页面，带有类型、状态、摘要、分类、标签、密码和日期" width="720">

数据库唯一必需的只有标题属性。如果没有“状态”属性，同步后的页面默认存为草稿（可在数据源里修改默认状态）。

**做手册或知识库不需要数据库**：也可以直接选一个普通 Notion 页面作为来源，Foldship 会把它连同下方的所有子页面按原层级同步发布。普通页面没有数据库属性，仅提取标题与封面图。

### 2. 在 Notion 中新建连接

1. 在数据库所在的工作区中打开「**开发者工具 → [开发者连接](https://app.notion.com/developers/connections)**」，点击**新连接**，填写名称，**验证方式**选择 **API 令牌**，**令牌过期**保持“无过期时间”。侧边栏里没有开发者工具时，先到 Notion 的「**设置 → 开发者**」中启用开发者功能。
2. 在连接的「**配置**」里，功能只需要勾选**读取内容**。如果希望通过 Notion 人员属性匹配 WordPress 作者，再额外勾选“读取用户信息（含邮箱）”。除非开启了[把文章网址写回 Notion](#把文章网址写回-notion)，否则插件绝不会改动 Notion 中的任何内容。
3. 同样在「**配置**」里复制 **API 令牌**（以 `ntn_` 开头）。

> [!IMPORTANT]
> 令牌默认永不过期。如果你设置了有效期，或者在 Notion 里更换了令牌，同步会停止，直到你把新令牌粘贴到 Foldship；已发布的文章不受影响。

### 3. 选择连接可以访问的内容

打开这个连接的「**内容访问权限**」，编辑访问权限，选中要同步的数据库和页面。选中一个页面，它下面的所有内容也会包含在内。

也可以从页面里授权：打开页面右上角的「**···**」菜单，在**连接**中添加你的连接。

<img src="../images/notion-connect-zh_CN.webp" alt="演示：新建连接、复制 API 令牌，再到“内容访问权限”里选中数据库" width="600">

*第 2、3 步的简化示意，实际界面以 Notion 为准。*

### 4. 安装插件

前往 [Releases](https://github.com/Frank-Loong/Foldship/releases) 下载 `foldship-<版本>.zip`，在 WordPress 后台「**插件 → 安装插件 → 上传插件**」中上传并启用。

也可以使用 WP-CLI 安装：

```bash
wp plugin install foldship-<版本>.zip --activate
```

### 5. 连接并执行首次同步

1. 在 WordPress 后台打开 **Foldship**，粘贴 API 令牌。下方会自动列出该令牌有权限读取的数据库和顶层页面，直接点选即可。刚授权的内容可能需要等几秒才出现在 Notion 搜索索引中，可以点一下**重新查找**，或直接粘贴其 Notion 链接。
2. 点击**连接并开始同步**。如果令牌或权限有问题，报错原因会直接提示在输入框下方。

同步启动后可以随时离开页面，任务会在后台继续运行。完成后，**概览**会展示新增、更新、移除与失败的统计数量，以及每条失败记录的具体原因。下面列出最近更新的文章，并附上对应的 Notion 页面链接。如果全部存成了草稿，概览会说明原因和修改的位置。

<img src="../images/settings-overview-zh_CN.png" alt="Foldship 概览界面" width="720">

<img src="../images/demo-setup-zh_CN.webp" alt="演示：连接 Notion 数据库并完成首次同步" width="720">

如需接入多个数据库或页面，前往**连接**标签页添加即可；已授权但尚未添加的来源会直接列在下方供一键加入。每个来源都支持单独配置默认文章类型、默认状态、筛选条件与属性名覆盖。

<img src="../images/settings-connection-zh_CN.png" alt="Foldship 连接设置界面" width="720">

### 只发布数据库中的部分页面

在**连接**中展开目标数据库，在**只发布部分页面**里添加一条或多条筛选条件。例如：

| 属性名 | 筛选值 | 会发布哪些页面 |
| --- | --- | --- |
| `站点` | `博客` | 选了“博客”的页面（同时勾选其他标签也算）。另一个 WordPress 站可以复用同一个数据库，把筛选值改成 `商店`。 |
| `分类` | `新闻, 活动` | 满足其中任意一个值的页面。 |
| `发布` | *（留空）* | 复选框类型：仅同步已勾选的行；其他属性类型：仅同步非空的行。 |

不符合条件的页面会留在 Notion 中不导入。如果已发布的文章在 Notion 中不再符合筛选条件，对应文章会自动转为草稿。若筛选属性在 Notion 中被重命名或删除，同步会立刻中止并报错提示，不会误改线上文章。

添加了多条条件时，页面需同时满足全部条件才会发布——例如 `站点` 是 `博客` **且** `归档` 未勾选（选择**不是**并将筛选值留空）。

### 按数据库覆盖属性名称

**字段**中的属性名默认对所有数据库生效。如果某个数据库的列名与众不同，只需在**连接**中展开该数据库，打开**使用不同的属性名称**，仅填写不同的几项即可，其余留空自动继承**字段**里的默认设置。

### 把 API 令牌写在 `wp-config.php` 中

如果不希望把 API 令牌存入 WordPress 数据库，可以在 `wp-config.php` 中定义常量：

```php
define( 'FOLDSHIP_API_KEY', 'ntn_…' );
```

### 接管站点里已有的历史文章

默认情况下，每篇 Notion 页面都会新建一篇 WordPress 文章。如果你想让 Notion 接管站点里原本就存在的文章，请先在**字段**中开启**接管别名相同的文章**，然后在 Notion 的别名（Slug）属性中填入该文章现有的固定链接别名。

下次同步时，Foldship 会直接更新原文章——原链接和评论完整保留，旧正文会自动存为一条 WordPress 修订版本。由于文章状态同样以 Notion 为准，建议等页面确认可公开后再填写别名。接管机制仅适用于文章类型一致、启用了修订版本且尚未绑定其他 Notion 页面的文章。

从 WP Sync for Notion 迁移过来？请看[迁移指南](MIGRATING_FROM_WP_SYNC-zh_CN.md)，里面写了如何接管它创建的文章，包括没有别名属性的独立页面。

### 与 NotionNext 共用数据库

同一个数据库可以同时供 NotionNext 站点和 WordPress 使用。`Type` 为 `Post` 的行发布为文章，`Page` 发布为页面。`Menu`、`SubMenu`、`Notice` 和 `Config` 用来设置 NotionNext 站点本身，不会同步到 WordPress；如果你的 WordPress 里正好有同名的文章类型，则按该类型发布。

`Status` 只有 `Published` 会公开发布。`Invisible` 在 WordPress 中保存为草稿，因为 WordPress 没有“能访问但不列出”这种状态。

## 同步方式与 Webhook

| 方式 | 适用场景 |
| --- | --- |
| **立即同步** | 日常手动触发，只处理新增与改动的页面。 |
| **预览** | 演练模式：列出**立即同步**即将新增、更新和检查的页面清单，不改动任何数据。 |
| **完全同步** | 全量重新拉取并覆盖所有页面。更换主题、新增过滤器或恢复备份后可使用。 |
| **单篇更新** | 在文章列表点击**从 Notion 更新**（支持批量操作），或在浏览前台文章时通过顶部工具栏一键更新。 |
| **定时同步** | 默认每 10 分钟运行一次，可在每小时至每月之间调节，或改为仅手动。 |
| **Webhook** | Notion 页面一有改动几乎实时同步，无需等待定时任务。 |

全站同一时间只会运行一个同步任务。同步按短步骤推进并实时存档，遇到超时或进程中断会自动续跑；触发限流或临时故障会自动退避重试，单篇失败不会拖垮整批任务。

如果连续 24 小时无法读取 Notion（例如令牌过期），Foldship 会向站点管理员发送一封提醒邮件说明原因。不需要时可在「**同步 → 同步中断时发邮件**」中关闭。

### 在飞书、企业微信、钉钉、Slack 等群里接收通知

在飞书、企业微信、钉钉、Slack 或 Discord 群里创建自定义 Webhook 机器人，把 Webhook 地址填到「**同步 → 消息通知**」，点击**发送测试消息**即可验证连通。Telegram 请填写 `https://api.telegram.org/bot<token>/sendMessage?chat_id=<chat>`（`token` 来自 `@BotFather`，`chat` 为机器人已加入的会话或频道 ID，如 `@mychannel`）。配置后会自动推送两类通知：

- **新文章上线**：每次同步汇总为一条消息，附标题和文章链接；定时文章到点发布时也会通知。更新已发布的文章不会重复刷屏。
- **同步异常**：定时同步出现失败条目时发送一次告警，直到后续某次定时同步恢复正常前不再重复发送。

飞书和钉钉机器人需配置安全策略：请选择「自定义关键词」并填写 `Foldship`（每条消息均包含该词，暂不支持加签校验）。填写其他 `https://` 地址时，会以 JSON 推送 `event`、`site`、`text` 以及 `posts` 或 `errors` 字段。

### 解决定时同步不准时的问题

WordPress 自带的 `WP-Cron` 依赖访客访问触发。如果你的站点访问量较低，或者配置了 `DISABLE_WP_CRON`，建议在服务器上加一条系统定时任务，每 5 分钟请求一次 `wp-cron.php`：

```cron
*/5 * * * * curl -s https://你的域名/wp-cron.php >/dev/null
```

如果虚拟主机不支持配置系统 Cron，可以免费部署 [foldship-edge](https://github.com/Frank-Loong/foldship-edge) 到 Cloudflare Worker，由它每 5 分钟自动触发 `wp-cron.php`。

### 配置 Notion Webhook

要求站点可从公网通过 HTTPS 访问。

1. 在**同步**中打开**接收 Notion 的变更通知**（开关即时生效，无需点保存）。
2. 复制生成的 Webhook 地址，打开 Notion 中该连接的 **Webhooks** 标签页创建订阅，粘贴该地址，并勾选页面、数据库和数据源相关事件。
3. Notion 会立即发送验证令牌，Foldship 捕获后会自动显示在设置页中；复制该令牌并粘贴回 Notion 完成验证即可。

<img src="../images/demo-webhook-zh_CN.webp" alt="演示：自动接收并回填 Notion Webhook 验证令牌" width="720">

令牌下方会实时反馈最近一次通知到达时间，以及请求被拒的具体原因。回调地址包含高熵密钥，请勿对外公开。如果以后在 Notion 中新建了订阅，请先点击**重新接收**再重发验证令牌。

如果多个 WordPress 站点共用同一个 Notion 连接，可以通过 [foldship-edge](https://github.com/Frank-Loong/foldship-edge) 统一接收 Webhook 并分发到全部站点（还可开启编辑防抖，把连续多次保存合并成一次同步）。

### 通过 Notion 按钮或自动化一键发布

除了连接自带的 Webhook，也可以在 Notion 的按钮或数据库自动化中添加“发送 Webhook（Send webhook）”动作（Notion 付费方案提供），并填入同一个 Foldship Webhook 地址。点一下按钮就会立刻更新对应页面。由于这类请求不带签名，Foldship 只读取其中的页面 ID，正文依然使用你的 API 令牌向 Notion 接口重新拉取。

> [!NOTE]
> 即使启用了 Webhook，也建议保留定时同步作为兜底，防止偶发的通知延迟或丢包。

## 字段映射

在**字段**页面可以查看每个 WordPress 字段对应着哪个 Notion 属性。要改用其他属性，直接填写名称即可；支持用英文逗号填写多个备选名，按顺序命中第一个存在的属性。将某项留空表示不由 Notion 接管，改由 WordPress 自行管理。

| WordPress 字段 | 默认属性名 | Notion 属性类型 | 说明 |
| --- | --- | --- | --- |
| 标题 | `Title`、`标题` | 标题 | 找不到时自动回退到数据库的标题列 |
| 状态 | `Status`、`状态` | 状态、选择、复选框 | 详见下方状态对照表 |
| 文章类型 | `Type`、`类型` | 选择 | `Post`、`Page`、`文章`、`页面` 或自定义文章类型名称；未填写时沿用数据源默认类型，无法识别的词会被忽略。`Menu`、`SubMenu`、`Notice`、`Config` 是 NotionNext 的站点配置，这些行[不会同步](#与-notionnext-共用数据库)。后续修改会迁移文章类型 |
| 发布日期 | `Date`、`日期` | 日期 | 仅含日期无时间时按站点时区零点处理；未来日期会自动设为定时发布 |
| 网址别名（Slug） | `Slug`、`别名` | 文本 | 文章固定链接的最后一段；留空时由 WordPress 按标题生成 |
| 作者 | `Author`、`作者` | 人员、文本、选择 | 依次按邮箱、用户名、唯一显示名匹配 WordPress 用户；未匹配时保留原作者 |
| 摘要 | `Summary`、`摘要`、`Excerpt` | 文本 | |
| 特色图片 | `Featured Image`、`特色图片` | 文件、URL | 为空时自动使用页面封面（不会覆盖你在 WordPress 中手动选好的特色图）；清空字段名则两者均不使用 |
| 分类 | `Categories`、`分类`、`Category` | 多选、选择 | 不存在时自动创建。支持用 `食谱 > 蛋糕`（`>` 两侧留空格）表达多级分类 |
| 标签 | `Tags`、`标签`、`Tag` | 多选、选择 | 不存在时自动创建 |
| 访问密码 | `Password`、`密码` | 文本 | 非空时发布为密码保护文章 |
| 在博客首页置顶 | `Sticky`、`置顶`、`Pinned` | 复选框 | 仅对文章（Post）生效 |
| 允许评论 | `Comments`、`评论` | 复选框 | 无此属性时沿用 WordPress 默认设置；同名的文本属性会被忽略 |
| 语言、译文 | `Language`、`语言`；`Translations`、`译文` | 选择或文本；关联 | 配合 Polylang 或 WPML 使用，见[多语言站点](#多语言站点) |
| SEO 标题、描述、关键词 | `SEO Title`、`SEO Description`、`Focus Keyword` 及对应中文名 | 文本 | 自动写入当前启用的 SEO 插件（Yoast SEO、All in One SEO、Rank Math、SEOPress、The SEO Framework） |

| Notion 状态值 | WordPress 状态 |
| --- | --- |
| `Published`、`Publish`、`Public`、`Live`、`已发布`、`公开`、`上线`，或已勾选的复选框 | 已发布 |
| `Pending`、`Pending Review`、`待审`、`待审核` | 待审（等待编辑在 WordPress 批准） |
| `Private`、`私密` | 私密 |
| 其他值 | 草稿 |
| 数据库无状态属性 | 沿用数据源的默认状态（默认为草稿） |

在「**字段 → 状态的含义**」中可以自定义状态关键词（比如添加 `已完成`），界面会直接标注哪些词存在于你的数据库中。把**其他页面**设为**不导入**，未写完的草稿就会完全留在 Notion 里，不消耗 API 请求也不保存图片；如果某篇已发布文章状态改回了草稿，对应文章会自动转成草稿。

<img src="../images/settings-fields-zh_CN.png" alt="字段设置界面：自定义发布状态值" width="720">

**发生冲突时以哪边为准？** Notion 是唯一内容源。正文及数据库中已映射的属性始终与 Notion 保持一致，在 Notion 清空某字段也会同步清空 WordPress 中的对应值；未映射字段、评论及其他插件的数据则原样保留。唯一例外是清空别名（Slug）时不会改动已有链接，避免站外引用的旧链接失效。

**文章或父页面改了链接怎么办？** WordPress 原生只为文章维护旧别名重定向；Foldship 将同样的 301 重定向能力扩展到了同步出来的层级页面以及跟随移动的所有子页面，保证旧链接永不 404。

### 自定义字段与自定义分类法

在「**字段 → 自定义字段**」中，可以把任意 Notion 属性写入 WordPress 自定义字段，供主题或其他插件调用（例如把数字类型的“阅读时间”存入 `reading_time`）。

- **Advanced Custom Fields（ACF）**：直接填 ACF 字段名即可，插件会自动按日期选择器、多选复选框等 ACF 类型做格式转换。
- **Meta Box、Pods 与 JetEngine**：填写字段 ID（Meta Box）或字段名（Pods、JetEngine），日期、文件与多选字段均按各插件原格式写入。文章/用户关联字段、Meta Box 分类法字段和 JetEngine 重复器字段暂不写入；写入分类项请改选**分类法**类型。
- **图片或文件**：把属性里的第一个文件存入媒体库，并在字段中写入对应的附件 ID。
- **分类法**：填写目标分类法名称（如 `product_cat`），插件会自动关联并创建缺失的分类项。

### WooCommerce 商品

文章类型为 `product` 或 `商品` 的页面会自动同步为 WooCommerce 商品（可将数据源默认类型设为**商品**，或在数据库里添加 `Type` / `类型` 属性）。页面正文对应商品详情，摘要对应简短描述，特色图片对应商品主图，分类与标签自动写入 WooCommerce 商品分类法；其余商品属性默认映射如下：

| 字段 | 默认属性名 | Notion 属性类型 |
| --- | --- | --- |
| 价格 | `Price`、`价格` | 数字 |
| 促销价 | `Sale Price`、`促销价` | 数字（清空即结束促销） |
| 货号 | `SKU`、`货号` | 文本或唯一 ID |
| 库存 | `Stock`、`库存` | 数字，或代表“有货”的复选框 |
| 商品图集 | `Gallery`、`图集` | 文件和媒体 |

- 数据库里未配置的商品字段，继续在 WooCommerce 后台照常管理。
- 订单成交会自动扣减线上库存。只有当你在 Notion 里主动修改了库存数字，Foldship 才会重新写入库存，因此日常同步绝不会覆盖真实销量（当前线上库存不会写回 Notion）。
- Foldship 默认创建简单商品；如果在 WooCommerce 里改成了可变商品，规格与规格价继续留在 WooCommerce 管理，图文描述仍随 Notion 更新。
- 若货号已被其他商品占用，同步摘要会提示冲突，商品的其余信息照常保存。

### 把文章网址写回 Notion

如果想在 Notion 表格里直接看到每篇页面的线上链接，只需在数据库里加一个 **URL** 或**文本**类型的属性，再填进「**字段 → 把网址写回 Notion**」。每次同步结束后，新增和更新的已发布文章会自动把固定链接回写到该列。这是插件唯一会写入 Notion 的操作，默认关闭，开启前需要在 Notion 连接的「**配置**」中勾选**更新内容**权限。

## 让 AI 助手帮你发布

在 WordPress 6.9 及以上版本中，Claude 等支持 MCP（Model Context Protocol）的 AI 助手可以直接调用 Foldship。发一句“帮我发布这个页面”，它就会自动同步并返回线上链接。

1. 安装 [MCP Adapter](https://wordpress.org/plugins/mcp-adapter/) 插件。
2. 在「**用户 → 个人资料 → 应用程序密码**」中，为管理员创建一个应用程序密码。
3. 将站点加入 AI 助手的 MCP 配置（本地需安装 Node.js）：

```json
{
  "mcpServers": {
    "my-site": {
      "command": "npx",
      "args": ["-y", "@automattic/mcp-wordpress-remote@latest"],
      "env": {
        "WP_API_URL": "https://example.com/wp-json/mcp/mcp-adapter-default-server",
        "WP_API_USERNAME": "admin",
        "WP_API_PASSWORD": "xxxx xxxx xxxx xxxx xxxx xxxx"
      }
    }
  }
}
```

| 能力 | 作用 |
| --- | --- |
| `foldship/get-status` | 查看当前连接、数据源配置与上次同步结果 |
| `foldship/preview-sync` | 预览下一次同步将新建或更新哪些页面 |
| `foldship/sync` | 立即同步所有有变动的页面 |
| `foldship/publish-page` | 按 Notion 链接导入单篇页面，返回文章网址、状态及异常信息 |
| `foldship/check-page` | 以访客视角加载已发布文章，巡检缺失正文、失效文件/链接、未渲染区块及残留的 Notion 原链 |

上述能力仅限管理员调用。AI 助手无法通过 Foldship 读取你的 Notion API 令牌或修改插件配置，文章是否公开仍完全以 Notion 中的状态为准。应用程序密码拥有该管理员账号的完整权限，不再使用时请及时撤销。

## 多语言站点

当站点启用了 [Polylang](https://wordpress.org/plugins/polylang/) 或 [WPML](https://wpml.org/) 时，可以直接在 Notion 里管理多语言文章：

1. 在数据库中添加名为 `语言`（或 `Language`）的属性，填写站点已配置的语言名称或代码（如 `中文`、`zh`、`English`、`en`）。
2. 添加一个指向同一数据库的关联属性 `译文`（或 `Translations`），将不同语言版本的同一篇内容互相串联（只需在其中一篇里关联即可）。

同步后各语言页面会生成各自的文章，并自动挂接到站点的语言切换器中。使用 Polylang 时，分类和标签也会按对应语言创建；子页面自动继承父页面的语言。

> [!NOTE]
> 插件后台界面的显示语言与文章多语言无关，可在「**高级 → 插件语言**」单独切换。

## 内容渲染与知识库

各 Notion 区块的完整转换规则请参考[支持的内容](CONTENT_COMPATIBILITY-zh_CN.md)。

- **公式与图表**：KaTeX、`mhchem` 和 Mermaid 均内置随插件分发，仅在包含公式或图表的页面按需加载；体积较大的 Mermaid 通过 `IntersectionObserver` 在图表接近视口时才延迟加载。你也可以在**内容**中改为通过 CDN 加载。
- **代码高亮**：内置约 50 种语言的 Prism 语法高亮与一键复制按钮，未收录的语言干净展示为纯文本。
- **内嵌数据库**：忠实还原 Notion 第一个视图的布局、筛选、排序、分组和可见列。表格支持点击表头排序；10 行以上的数据库自带搜索框；长列表首屏展示 50 行，其余点击**显示更多**展开。在**内容**中开启**显示全部视图**可展示多视图切换标签（最多 20 个），也可以为单个数据库指定特定视图链接或布局。
- **在任意页面嵌入数据库（`[foldship_database]`）**：想在非 Notion 同步的普通页面里放一份价目表、路线图或团队名录，只需在「**内容 → 放进自己页面的数据库**」中粘贴数据库或视图链接并保存，再插入对应短代码即可：
  ```text
  [foldship_database link="https://www.notion.so/…?v=…"]
  ```
  仅白名单内的数据库可被渲染，能访问该页面的访客均会看到该视图里的全部行。定时同步会自动刷新数据（手动同步则在后台排队刷新）；Notion 暂时不可达时保留上一次快照。
- **地图**：按需懒加载 OpenStreetMap 瓦片，附带编号图钉与地点清单。
- **子页面与知识库目录树（`[foldship_nav]`）**：子页面自动发布为独立 WordPress 页面，保持完整的上下级层级、公开状态与访问密码。若要在侧边栏、主题模板或页面正文中展示可折叠的知识库目录树，只需插入短代码：
  ```text
  [foldship_nav]
  ```
  短代码会自动识别当前页面所属知识库的根节点，自动展开当前页所在的父级分支并高亮当前页，全程零 JavaScript。支持以下可选参数：
  - `root`：指定根节点的 WordPress 文章 ID 或 Notion 页面 ID/链接（适合放在非同步页面中展示目录）
  - `depth`：限制最多展示的嵌套层级（默认 `0` 表示不限制）
  - `show_root`：设为 `no` 可隐藏顶部的根节点标题栏，仅展示下级页面列表
- **站内链接与区块锚点**：指向已同步页面的链接自动重写为本站固定链接；指向单个区块的锚点链接会直接滚动到目标区块，并自动展开沿途包裹它的折叠块或标签页。未同步的页面仍链接回 Notion。
- **媒体与附件**：上传到 Notion 的文件在签名链接过期前会自动去重存入媒体库（单文件上限 50 MB）。SVG 会先清洗脚本与外链；嵌入的 HTML 文件运行在沙箱隔离的 `iframe` 中，不写入媒体库。
- **外链图片**：默认直接引用原地址（带 `loading="lazy"` 与 `referrerpolicy="no-referrer"`）；如需一并本地化，可在**内容**中开启**把外链图片也存到媒体库**。特色图片始终保存在本地，以确保 WordPress 缩略图功能正常。
- **图片压缩与转 WebP**：在**内容**中开启**压缩新图片**后，新上传的 JPEG 和 PNG 会自动转为 WebP 且最大宽度限制在 1920 像素。由于不保留原图，该项默认关闭；媒体库中已有图片保持不变，压缩后体积反增的文件也会保留原样。需服务器 PHP GD 或 Imagick 支持 WebP。
- **自动生成封面图**：在**内容**中开启**为没有图片的文章生成封面**后，会自动用文章标题、主分类、站点名与区块主题主色绘制一张 1200×630 的特色图片（配合 SEO 插件即可作为社交分享卡片封面）。Notion 里的封面/图片以及你在 WordPress 手动选定的特色图片始终优先；标题改动后自动重绘，页面与 WooCommerce 商品不生成。封面由服务器本地绘制，需 PHP GD 启用 FreeType；开启时会从 Google Fonts 下载一次 Noto Sans 字体缓存到本地（遇到其他语种标题时按需补下对应字体，暂不支持印地语、孟加拉语等印度系文字）。

  <img src="../images/covers.webp" width="800" alt="英文、中文、日文和阿拉伯文标题的四张自动生成封面">

- **Cloudflare R2 图床托管**：配合 [foldship-edge](https://github.com/Frank-Loong/foldship-edge) 可将新同步的图片和附件直存你自己的 Cloudflare R2 存储桶，不占源站 `wp-content/uploads` 空间。在「**内容 → 新文件存到 Cloudflare R2**」填入 Worker 的 `/files` 地址即可。文件依然会显示在 WordPress 媒体库中，在媒体库删图也会同步清理 R2；由于 WordPress 不会为外置图片生成多规格缩略图，建议同时开启**压缩新图片**。R2 不可达时自动回退本地存储。如需对接 S3、OSS 等其他对象存储，见[开发者指南](DEVELOPER_GUIDE-zh_CN.md#钩子hooks)中的 `foldship_store_file` 过滤器。
- **网页嵌入**：WordPress 原生支持的 oEmbed 站点（如 X、Spotify、YouTube 等）以及自定义白名单内的网站直接内嵌展示，其他网站渲染为带标题和封面的书签卡片。
- **保存格式**：可在**内容**中切换 **HTML** 或 **区块（Gutenberg）**。两者前台观感完全一致，区块格式便于在区块编辑器里逐块查看或微调。
- **页面缓存**：同步后会主动清理变更文章在 WP Rocket、LiteSpeed Cache、W3 Total Cache、WP Super Cache、WP Fastest Cache、FlyingPress、SiteGround Speed Optimizer 和 Cache Enabler 中的缓存。Cloudflare 官方插件、Nginx Helper 与 Breeze 在其自身开启自动清理时会自动响应文章更新。
- **修改时间**：文章的最后修改时间保留 Notion 中的真实编辑时间，而非同步执行的时刻。

## 删除与恢复

- 只有 Notion 明确返回页面已在回收站时，对应文章才会移入 WordPress 回收站（或按「**同步 → 处理方式**」转为草稿）。
- 网络超时、接口限流、取消授权或更换令牌绝不会导致文章被误删。
- 在 Notion 回收站恢复页面后，WordPress 中的对应文章也会自动恢复，原链接与评论保持不变。
- 在 WordPress 后台手动删入回收站的文章会保持删除状态，直到对应 Notion 页面再次被编辑。
- 如需永久保护某篇文章不被同步删除，可在该文章编辑页侧边栏的 **Notion** 面板中勾选**在 Notion 中删除后仍保留**。

## 问题排查

先查看**概览**里列出的失败页面及原因，再查看**高级**里的运行日志；「**工具 → 站点健康**」也会诊断连接和定时任务异常。若需详细调试信息，可临时将**记录内容**切到**全部（排查问题）**，复现后记得改回常规级别。

| 现象 | 排查建议 |
| --- | --- |
| 令牌无效 | 令牌可能已过期或被重置。到 Notion 该连接的「**配置**」里重新完整复制 API 令牌，并确认连接未被删除。 |
| 服务器连不上 Notion | 可在另一台网络通畅的机器（或 GitHub Actions）上运行 [foldship-engine](https://github.com/Frank-Loong/foldship-engine/blob/main/README-zh_CN.md#wordpress)，由它拉取并渲染后推送到你的 WordPress 站点。 |
| 找不到数据库或页面 | 在 Notion 中该连接的「**内容访问权限**」里勾选目标数据库或页面；刚授权时等几秒再点**重新查找**。 |
| 同步数据库后只出现了一篇页面 | 你粘贴的是包含该内嵌数据库的父页面链接，而不是数据库本身。请将数据库全屏打开后复制其链接。 |
| 页面成了草稿，或没有同步出来 | 检查**字段**中状态属性的名称以及允许发布的状态值。 |
| 子页面更新较慢 | Notion 不会随数据库查询返回子页面变更，定时同步每次最多轮询 100 个子页面；开启 Webhook 即可即时更新。 |
| 上传到 Notion 的图片未显示 | 查看**高级 → 日志**：可能是下载超时、文件类型不在 WordPress 允许列表内或超过 50 MB。失败文件会在下次同步自动重试。 |
| 外链图片无法加载 | 原图所在站点可能开启了防盗链。在**内容**中打开**把外链图片也存到媒体库**即可解决。 |
| 公式或图表只显示源代码 | 先排查 LaTeX / Mermaid 语法错误；若语法正常，检查浏览器控制台并确认主题调用了 `wp_footer()`。 |
| 提示“定时任务没有按时运行” | 配置服务器系统 Cron 定时访问 `wp-cron.php`（见[解决定时同步不准时的问题](#解决定时同步不准时的问题)），或直接免费部署 [foldship-edge](https://github.com/Frank-Loong/foldship-edge)。 |
| Notion 无法验证 Webhook | 站点必须公网可达且启用 HTTPS。开启开关时插件会自动自检并提示是否被安全插件、防火墙或 CDN 拦截了 `/wp-json/`。 |
| 完全收不到 Webhook 通知 | 核对 Notion 订阅里填写的 URL 与**同步**页面显示的地址是否逐字一致。 |
| Webhook 通知被拒绝 | 查看验证令牌下方的拒绝原因；在 Notion 重建订阅后，请先点击**重新接收**再重新验证。 |
| 前台内容未即时刷新 | 主流缓存插件会自动清理；如果站点前方挂了自定义反向代理或整页 CDN 缓存，请清理代理缓存（或挂载 `foldship_sync_finished` 钩子）。 |
| 检查更新时提示 GitHub 没有响应 | 服务器连不上 GitHub（括号内会附具体原因）。直接从 [Releases](https://github.com/Frank-Loong/Foldship/releases) 下载最新 ZIP，在「**插件 → 安装插件**」覆盖上传即可，原有设置不会丢失。 |

可在服务器终端用下面这条命令测试能否连通 Notion API：

```bash
curl -sS -o /dev/null -w '%{http_code}\n' https://api.notion.com/v1/users/me
```

返回 `401` 即代表网络连通正常（因为测试请求未附带令牌）。

## 高级选项

- **同时进行的请求**：默认 `5`，触发 Notion 限流时会自动降速，绝大多数站点无需调整。
- **数据库索引**：当站点文章数达到数万篇时，可在**高级**中一键创建可选的 `postmeta` 索引，显著加快按 Notion ID 查找文章的速度。
- **WP-CLI 命令**：

  | 命令 | 作用 |
  | --- | --- |
  | `wp notion sync` | 增量同步新增和改动的页面；加 `--full` 执行全量同步 |
  | `wp notion sync --dry-run` | 预览同步计划，不修改任何文章 |
  | `wp notion update 42 43` | 强制从 Notion 重新拉取指定的文章 ID |
  | `wp notion check 42 43` | 以访客视角打开已发布文章，排查渲染与媒体问题 |
  | `wp notion status` | 检查各数据源连通状态，并显示上次/下次同步时间 |

- **配套生态工具**：如需多站 Webhook 分发、编辑防抖、免主机 Cron 或 Cloudflare R2 图床，可搭配 [foldship-edge](https://github.com/Frank-Loong/foldship-edge)；如需同步到 Hugo / Astro / VitePress / Ghost，或让远程机器代拉 Notion 推送到本站，可使用独立 Go 程序 [foldship-engine](https://github.com/Frank-Loong/foldship-engine)。
- **插件更新**：新版本会直接出现在「**仪表盘 → 更新**」中（仅当站点已安装测试版时才会收到测试版推送）。WordPress 每天向 GitHub 查询两次且不携带你的站点域名，也可在「**帮助 → 检查更新**」手动检测。
- **开发者钩子**：所有过滤器与动作见[开发者指南](DEVELOPER_GUIDE-zh_CN.md#钩子hooks)。
- **运行日志**：保存在 `wp-content/uploads/foldship-logs/`，采用不可预测的随机文件名并自动按天轮转（默认保留 30 天），绝不记录 API 密钥。
- **卸载清理**：卸载插件默认清除设置与日志，并保留所有已同步的文章和媒体，重装后可以直接接上。如需一并彻底删除内容，请在卸载前先打开「**高级 → 删除插件时，同时删除全部内容**」。

## 获取帮助

如遇问题，请前往 [GitHub Issues](https://github.com/Frank-Loong/Foldship/issues) 提交反馈，并附上 WordPress、PHP 和 Foldship 版本号、复现步骤以及相关日志片段（提交前请注意删除不想公开的页面标题或链接）。
