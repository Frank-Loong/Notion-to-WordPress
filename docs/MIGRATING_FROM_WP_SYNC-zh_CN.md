[Foldship](../README-zh_CN.md) · [使用指南](Wiki.zh_CN.md) · [支持的内容](CONTENT_COMPATIBILITY-zh_CN.md) · [架构概览](PROJECT_OVERVIEW-zh_CN.md) · [开发者指南](DEVELOPER_GUIDE-zh_CN.md) · [English](MIGRATING_FROM_WP_SYNC.md)

# 从 WP Sync for Notion 迁移到 Foldship

本指南介绍如何把站点从 WP Sync for Notion 平滑迁移到 Foldship，且不产生重复文章。Foldship 会原地接管旧插件创建的文章，保留原有的文章 ID、网址、评论和修订历史。

- [你需要迁移吗？](#你需要迁移吗)
- [迁移前准备](#迁移前准备)
- [1. 停用 WP Sync for Notion](#1-停用-wp-sync-for-notion)
- [2. 导出已同步文章清单](#2-导出已同步文章清单)
- [3. 新建 Notion 开发者连接](#3-新建-notion-开发者连接)
- [4. 先配好 Foldship，暂不触发同步](#4-先配好-foldship暂不触发同步)
- [5. 将 Notion 页面与旧文章建立对应关系](#5-将-notion-页面与旧文章建立对应关系)
- [6. 先预览，再正式同步](#6-先预览再正式同步)
- [7. 核对结果并切到线上](#7-核对结果并切到线上)
- [8. 收尾清理](#8-收尾清理)
- [常见问题排查](#常见问题排查)

## 你需要迁移吗？

*状态核实于 2027 年 1 月 2 日。*

2026 年 11 月 22 日，WP connect 旗下六款插件被提交了植入后门的版本，其中包括 WP Sync for Notion 1.7.4（[CVE-2026-135202](https://www.cve.org/CVERecord?id=CVE-2026-135202)，CVSS 9.8）。WordPress.org 的发布拦截机制在上线前拦下了这些版本，没有分发给任何站点。目前六款插件中已有三款恢复上架，WP Sync for Notion 仍处于[临时关闭状态](https://wordpress.org/plugins/wp-sync-for-notion/)（2026 年 12 月 21 日起等待完整审核），开发者已提交干净的 1.7.5 版本并在[安全事件说明页](https://wpconnect.co/security-incident-november-2026/)持续更新进展。

**如果你是从 WordPress.org 安装的，你的站点并未收到带后门的版本。** 无需做入侵清理，继续等待 1.7.5 过审也是合理选择。但在审核完成前，免费版无法在 WordPress.org 安装或更新；如果你本来也想换用支持全部 10 种数据库视图、且无付费墙的开源方案，可以按本文步骤迁移到 Foldship。

<details>
<summary><strong>仅当你从其他渠道安装过 1.7.4 时需要检查</strong>（例如 GitHub ZIP 或预览包）</summary>

在完成排查前，请先按已遭入侵对待：

1. 检查是否存在 `wp-content/plugins/wp-sync-for-notion/includes/airwp-online.php`。干净版本没有这个文件。
2. 检查以 `airwp_` 开头的配置项、异常定时任务，以及 `wp-content/uploads` 中的 PHP 文件：

   ```bash
   wp option list --search='airwp_*' --fields=option_name
   wp cron event list
   find wp-content/uploads -name '*.php'
   ```

   少数正常插件会在 `uploads` 里放空的 `index.php`，除此以外的 PHP 文件都应重点排查。
3. 如果主机商保留出站请求日志，检索是否出现 `tascredit-pay.com`。
4. 立即删除受影响插件并做全站恶意代码扫描；一旦发现异常痕迹，请恢复安装该版本之前的干净备份。
5. 轮换 WordPress 管理员密码、数据库密码与主机密码，更换 `wp-config.php` 中的盐值（salts），并吊销旧插件使用的 Notion 令牌。

请先完成上述清理再迁移。单纯更换插件不能清除已植入的后门。

</details>

## 迁移前准备

- **环境要求**：WordPress 6.0+、PHP 8.0+。
- **先在测试站点（staging）完整跑一遍**，确认无误后再对线上站点执行。
- **备份数据库与 `wp-content/uploads`**。WordPress 修订版本会保留旧正文，但不会保存旧的状态、分类或标签。
- **保持修订版本开启**。只有在 WordPress 允许把旧正文存为一条修订版本时，Foldship 才会接管文章。

被接管文章的字段变化如下：

| 字段 | 迁移后的行为 |
| --- | --- |
| 文章 ID、评论、原有修订版本 | 完整保留 |
| 固定链接（URL） | 只要别名（slug）和父页面不变就保持一致；若固定链接结构包含日期或分类，Notion 中对应属性也需一致 |
| 标题与正文 | 更新为 Notion 当前内容，旧正文自动保存为一条 WordPress 修订版本 |
| 状态、日期、摘要、分类、标签 | 若数据库存在对应属性则以 Notion 为准，否则保留原值 |
| 特色图片 | 保留原值，除非数据库存在 `Featured Image` / `特色图片` 属性且包含文件 |
| 其他自定义字段与插件数据 | 完整保留，除非你在 Foldship 里主动映射了该字段 |

> [!IMPORTANT]
> 只要数据库里有匹配的列名，**留空也会被当作空值写入**。例如库里有 `Tags` 列但某一行没填，同步后该文章的标签会被清空。Foldship 默认识别的属性名见[字段映射](Wiki.zh_CN.md#字段映射)；如果某个字段希望继续由 WordPress 管理，可在「**字段**」设置中把对应列名留空。

## 1. 停用 WP Sync for Notion

在 WordPress 后台「**插件**」中先**停用** WP Sync for Notion，暂时不要删除。停用会停止它的定时同步，且不会删除已同步的文章。

请务必在**整理或移动 Notion 页面之前**停用旧插件。若旧插件配置了 **Add, Update & Delete** 同步策略，页面一旦离开连接范围，它会直接永久删除对应文章而不进回收站。

## 2. 导出已同步文章清单

WP Sync for Notion 会把每篇文章对应的 Notion 页面 ID 写入 `_notion_wp_sync_record_id` 元数据。使用 [WP-CLI](https://wp-cli.org/) 导出清单：

```bash
wp post list --post_type=post,page --meta_key=_notion_wp_sync_record_id \
  --fields=ID,post_type,post_parent,post_name,post_title,post_status
```

如果使用了自定义文章类型，一并加到 `--post_type` 中。`post_name` 就是别名（slug）。保存这份清单用于迁移后核对。没有 WP-CLI 时，也可以在文章列表的「快速编辑」里查看每篇的别名。

如果你在正文里使用过 `[notion_wp_sync_content]` 短代码，顺手找出包含它的文章（停用旧插件后该短代码会失效）：

```bash
wp post list --post_type=any --s='[notion_wp_sync_content' --fields=ID,post_title
```

## 3. 新建 Notion 开发者连接

Notion 里的数据库和页面保持原样即可，Foldship 只需要只读权限。

1. 打开 Notion [**开发者连接**](https://app.notion.com/developers/connections)，新建连接，认证方式选 **API 令牌**，权限只勾选**读取内容**。
2. 在「**内容访问权限**」里勾选旧插件原本同步的数据库或页面。
3. 在「**配置**」里复制 **API 令牌**。

建议新建连接而不是复用旧令牌，这样迁移完成后可以放心吊销旧连接。详细截图见[使用指南](Wiki.zh_CN.md#2-在-notion-中新建连接)。

## 4. 先配好 Foldship，暂不触发同步

[下载 Foldship](https://github.com/Frank-Loong/Foldship/releases/latest)，在「**插件 → 安装插件 → 上传插件**」上传并启用。

> [!WARNING]
> **先不要点首屏的「连接并开始同步」**。它会立刻开始导入，而“接管同名文章”**默认是关闭的**，直接点会生成一批重复文章。

打开 **Foldship**，按以下顺序改完后统一点击底部的**保存**：

1. **字段 → 已有文章**：开启**接管同别名文章**（Take over posts with the same slug）。
2. **同步 → 同步频率**：先选**仅手动**（Manual only），避免配置完之前定时任务抢跑。
3. **连接**：粘贴 API 令牌，点击**添加数据库或页面**，把旧插件同步的来源逐个加进来；数据库来源需将默认文章类型设为原文章对应的类型。
4. 点击**保存**。

接着检查「**字段 → 状态含义**」。如果数据库里有 `Status` / `状态` 属性，默认只有 `Published`、`Publish`、`Public`、`Live`、`已发布`、`公开`、`上线` 会发布为公开状态，其余值都会存为草稿。**如果 Notion 里用的是 `Done` 等自定义状态词，请先添加到公开状态列表中**，否则线上文章会被改成草稿。没有状态属性时，被接管的文章会保持原有状态。

## 5. 将 Notion 页面与旧文章建立对应关系

当别名、文章类型与父级页面完全一致，且目标文章尚未绑定 Foldship 时，Foldship 会直接接管该文章。按原同步方式二选一：

### 方案 A：在 Notion 数据库填写 `Slug` / `别名` 属性

适合数据库文章，也适合接管原本直接在 WordPress 里写的文章。

1. 在数据库新增一个名为 `Slug` 或 `别名` 的文本属性（若已有其他列名，在 Foldship「**字段**」里填对应列名）。
2. 把第 2 步清单中的 `post_name` 填进对应行。

挂在父页面下的子页面无法仅靠属性匹配，请改用方案 B。

### 方案 B：复用旧插件已写入的 Notion 页面 ID

如果你同步的是独立 Notion 页面（旧插件免费版的常见用法，独立页面没有数据库属性），或者数据库文章很多不想手动补别名，推荐用方案 B。

新建临时 mu-plugin 文件 `wp-content/mu-plugins/foldship-migration.php`（如果 `mu-plugins` 目录不存在则先创建）：

```php
<?php
/**
 * Plugin Name: Foldship migration helper
 * Description: Matches Notion pages to the posts WP Sync for Notion made from them. Delete it after the migration.
 */
add_filter( 'foldship_metadata', function ( $metadata, $page ) {
	if ( ! empty( $metadata['slug'] ) ) {
		return $metadata; // A slug entered in Notion wins.
	}
	$posts = get_posts( array(
		'post_type'   => 'any',
		'post_status' => array( 'publish', 'future', 'draft', 'pending', 'private' ),
		'meta_key'    => '_notion_wp_sync_record_id',
		'meta_value'  => $page['id'],
		'numberposts' => 1,
	) );
	if ( $posts && '' !== $posts[0]->post_name ) {
		$metadata['slug']        = $posts[0]->post_name;
		$metadata['post_type']   = $posts[0]->post_type;
		$metadata['post_parent'] = $posts[0]->post_parent;
	}
	return $metadata;
}, 10, 2 );
```

对于每一个没有在 Notion 里手填别名的页面，这段过滤器会通过旧插件存下的 `_notion_wp_sync_record_id` 找到原文章，把它的别名、文章类型和父级 ID 交给 Foldship 完成接管。前提是该文章出现在第 2 步的清单里；从未生成过别名的草稿不会被匹配。

## 6. 先预览，再正式同步

在「**概览**」页点击**预览**，或运行：

```bash
wp notion sync --dry-run
```

预览是纯只读操作，不会改动数据库。重点核对每篇页面的动作：

- **更新（Update）**：Foldship 已匹配到现有文章，将原地接管。
- **新建（New / create）**：未匹配到旧文章，将会新建一篇。如果这篇文章原本就存在，请回到第 5 步检查别名、文章类型与父级页面。

看预览结果时留意两点：

- 预览里的状态按 Notion 属性显示；若数据库没有状态属性，虽然预览会显示来源默认状态，但真正接管时仍会保留原文章自己的状态。
- 独立页面的子页面是在正式同步时递归发现的，因此预览只列出顶层页面，子页面请在测试站点同步后核对。

确认无误后，点击**立即同步**。

## 7. 核对结果并切到线上

1. 再次运行第 2 步的命令对比清单：文章 ID、别名和状态应当完全一致，且没有新冒出以 `-2` 结尾的重复别名。
2. 抽查几篇带评论和带图片的文章。也可以运行 `wp notion check 42 43`，以访客视角自动巡检正文缺失、图片断链和残留 Notion 链接。
3. 如果使用了方案 B 的临时脚本，**删除 `wp-content/mu-plugins/foldship-migration.php`**。文章已经与 Foldship 绑定，后续同步不再需要它。
4. 在线上站点重复第 1 至第 7 步。
5. 把「**同步 → 同步频率**」改回**每 10 分钟**，或参考[配置 Notion Webhook](Wiki.zh_CN.md#配置-notion-webhook) 实现秒级同步。

迁移完成后，以后再在 Notion 里改别名或移动页面层级，访问旧地址会自动 301 跳转到新地址。迁移完成前请先不要改名，因为接管阶段依赖原别名建立匹配。

如果单篇文章需要回退正文，可以在 WordPress 修订历史里找回旧版本（下次 Notion 更新后会再次覆盖）；如需整站回滚，直接恢复迁移前备份即可。

## 8. 收尾清理

线上稳定运行几天后：

1. 在「**插件**」中删除 WP Sync for Notion。旧插件 1.7.2 没有卸载清理逻辑，你的文章不受影响，但它的配置和旧令牌仍留在数据库里。
2. 前往 Notion [**开发者连接**](https://app.notion.com/developers/connections)删除旧连接，让数据库里残留的旧令牌彻底失效。
3. 删除旧日志目录 `wp-content/uploads/notionwpsync-logs`。
4. 可选：清理媒体库中不再使用的旧图片。Foldship 会保存自己的一份去重附件，删除旧图前请先确认没有文章仍把它设为特色图片。

**不要**删除 `actionscheduler_` 开头的数据表，WooCommerce 和其他插件会共用它们。

## 常见问题排查

| 现象 | 处理办法 |
| --- | --- |
| 出现两篇同标题文章，其中一篇别名以 `-2` 结尾 | 说明在匹配建立前就触发了同步。把 **Foldship 新建的那一篇**移入回收站并**永久删除**，修正第 5 步的匹配后再同步。只放进回收站不够，因为 Foldship 会记住回收站里的文章。 |
| 预览对已有文章显示**新建** | 核对别名、文章类型与父级页面是否完全一致，并确认「**接管同别名文章**」已开启并保存。 |
| 日志提示 `Not taken over, because no revision would keep its text` | 当前文章类型未启用修订版本。检查 `wp-config.php` 中的 `WP_POST_REVISIONS`，迁移期间请先开启。 |
| 已发布文章变成草稿 | Notion 里的状态值不在公开状态列表中。在「**字段 → 状态含义**」补上对应状态词后重新同步。 |
| 标签、分类或摘要被清空 | Notion 中存在对应列名但该行留空。补齐内容，或在「**字段**」中清空对应列名后再于 WordPress 恢复。 |
| 某个区块样式和以前不同 | 详见[支持的内容](CONTENT_COMPATIBILITY-zh_CN.md)了解各区块的渲染方式。 |

遇到其他情况欢迎[提交 Issue](https://github.com/Frank-Loong/Foldship/issues)，粘贴日志前请先删去私密标题与网址。

---

<sub>Foldship 为独立开源项目，与 WP connect、Notion Labs, Inc. 及 WordPress 基金会没有任何关联或背书关系。</sub>
