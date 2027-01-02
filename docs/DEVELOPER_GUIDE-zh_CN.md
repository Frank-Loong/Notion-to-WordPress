[Foldship](../README-zh_CN.md) · [使用指南](Wiki.zh_CN.md) · [支持的内容](CONTENT_COMPATIBILITY-zh_CN.md) · [架构与原理](PROJECT_OVERVIEW-zh_CN.md) · **开发者指南** · [English](DEVELOPER_GUIDE.md)

# 开发者指南

代码结构与模块职责见[架构与原理](PROJECT_OVERVIEW-zh_CN.md#代码结构)。日常开发请统一基于 `develop` 分支（`main` 分支仅跟踪已发布的正式版本）。

## 环境要求

- PHP 8.0+ 与 Composer
- Node.js 22.15+
- 运行 WordPress 端到端测试：MySQL 或 MariaDB，以及 PHP `curl`、`gd`、`mysqli` 扩展
- 更新多语言文案：GNU gettext

## 初始化环境

```bash
npm ci
composer install
```

## 静态检查与单元测试

```bash
npm run check
composer test && composer cs-check && composer analyze
```

`npm run check` 会依次执行 Prettier、ESLint、TypeScript 类型检查与 Vitest；Composer 脚本则依次运行 PHPUnit、PHPCS（`WordPress-Extra` 规范）和 PHPStan（Level 8 + WordPress Stubs）。CI 对所有检查均要求零警告、零报错。

## WordPress 端到端测试

`tests/e2e/run.sh` 会自动下载 WordPress、创建 `foldship_e2e_1` 至 `foldship_e2e_8` 测试库、启动本地 Mock Notion 服务并并行跑完所有场景，全程不到一分钟。**每次运行都会清空并重建上述数据库**，请确保使用的 MySQL 账号拥有建库/删库权限。

```bash
FOLDSHIP_DB_USER=root FOLDSHIP_DB_PASSWORD=secret composer test:e2e
```

| 命令 | 用途 |
| --- | --- |
| `tests/e2e/run.sh "links between"` | 仅运行名称包含指定关键词的场景 |
| `tests/e2e/run.sh --browser screenshots` | Playwright 浏览器与无障碍测试，截图保存至指定的已有目录 |
| `tests/e2e/run.sh --plugins` | 安装 WordPress.org 真实的 ACF、Meta Box、Pods、All in One SEO、Polylang、WooCommerce 与 MCP Adapter 跑集成测试 |
| `tests/e2e/run.sh --packages` | 验证构建出的压缩包：旧版升级、GitHub 版与 WordPress.org 版互切及官方 Plugin Check（需先执行 `npm run build` 并安装 WP-CLI） |
| `tests/e2e/run.sh --live` | 对接真实 Notion 数据库同步实测（见下文） |
| `tests/e2e/run.sh --demo images` | 重新录制并生成中英文文档截图与演示动图（需安装带 SVT-AV1 的 `ffmpeg` 并能访问外网，因为动图里是真实的 Notion 页面） |
| `tests/e2e/run.sh --demo images <文件夹>` | 同时把 28 秒宣传片（16:9 和 9:16，中英文）以 MP4 存到该文件夹 |
| `FOLDSHIP_WP_VERSION=6.0 tests/e2e/run.sh` | 指定 WordPress 版本运行测试（默认为 `latest`） |
| `UPDATE_SNAPSHOTS=1 composer test` | 更新 `tests/snapshots` 下的转换输出快照（提交前务必仔细核对 diff） |

当 `wp` 位于 `PATH` 或通过 `FOLDSHIP_WP_CLI` 指定时，测试会自动覆盖 WP-CLI 相关用例。

`tests/e2e/mock-notion.js` 实现了可编程的 Mock Notion API，支持注入延迟、限流（`429`）和服务端故障，用来验证各类异常恢复路径。

### 每周实测真实 Notion

`.github/workflows/weekly.yml` 会在每周一基于最新版 WordPress 重跑全套测试，及时发现 WordPress 上游变更引起的兼容性问题。配置以下两个仓库 Secrets 后，工作流还会同步一个真实的 Notion 数据库：

1. 在 Notion 中创建一个仅有**读取内容**权限的连接，并授权它访问一个包含若干测试页面的数据库。
2. 在 GitHub 仓库的 **Settings → Secrets and variables → Actions** 中添加 `NOTION_TEST_TOKEN`（API 令牌）与 `NOTION_TEST_DATABASE`（数据库链接）。

考虑到公开仓库日志可见性，CI 输出仅打印数量与区块类型。如需在本地查看完整详情：

```bash
NOTION_TEST_TOKEN=密钥 NOTION_TEST_DATABASE=链接 FOLDSHIP_DB_USER=root FOLDSHIP_DB_PASSWORD=密码 tests/e2e/run.sh --live
```

## 钩子（Hooks）

| 过滤器（Filter） | 签名与用途 |
| --- | --- |
| `foldship_content` | `( $content, $page, $blocks )` — 在保存文章前修改转换后的 HTML 或区块内容 |
| `foldship_metadata` | `( $metadata, $page, $database_id )` — 修改解析出的标题、状态、字段等元数据；状态、摘要、密码、特色图片、分类和标签仅在列于 `$metadata['managed']` 时写入 |
| `foldship_load_math_assets` | `( true )` — 返回 `false` 可跳过加载 KaTeX 与 Mermaid（例如主题已自行内置） |
| `foldship_highlight_code` | `( true )` — 返回 `false` 可禁用内置 Prism 语法高亮（例如改用其他高亮插件） |
| `foldship_map_tiles` | `( $url )` — 自定义地图瓦片地址模板（须包含 `{z}`、`{x}`、`{y}`）；返回空字符串可隐藏地图只保留地点列表 |
| `foldship_use_external_featured_image` | `( false )` — 返回 `true` 时，外部网站的特色图片仅保存链接到 `_notion_featured_image_url`，不下载至媒体库 |
| `foldship_image_width` | `( 1920, $attachment_id )` — 开启**压缩新图片**时的最大允许宽度（像素）；返回 `0` 表示不限宽 |
| `foldship_cover_image` | `( $make, $post_id )` — 控制无图文章是否自动生成带标题封面 |
| `foldship_cover_color` | `( $color, $post_id )` — 自动生成封面的背景色（如 `#3651d4`）；默认取区块主题主色 |
| `foldship_store_file` | `( '', $path, $attachment_id )` — 将新文件上传到外部对象存储（如 S3 / OSS）并返回公开的 `https://` 地址；本地副本随后删除，附件删除时会触发 `foldship_file_removed` |
| `foldship_purge_cache` | `( true, $post_ids, $stats, $status, $trigger )` — 返回 `false` 可关闭同步后的自动页面缓存清理，改由自定义逻辑接管 |
| `foldship_nav_html` | `( $html, $root_id, $current_id, $atts )` — 自定义 `[foldship_nav]` 知识库目录树短代码的输出 HTML |
| `foldship_notification` | `( $message )` — 在发送群聊通知前修改消息内容（含 `event`、`site`、`text` 以及 `posts` 或 `errors`）；返回空数组则取消发送 |

| 动作（Action） | 签名与触发时机 |
| --- | --- |
| `foldship_page_imported` | `( $post_id, $page, $metadata, $is_new )` — 单篇 Notion 页面（含字段与媒体）完成入库后触发 |
| `foldship_page_removed` | `( $post_id, $page_id )` — 因 Notion 页面被删除而将文章移入回收站或转草稿后触发 |
| `foldship_file_removed` | `( $url, $attachment_id )` — 存储在外部的附件从 WordPress 媒体库删除时触发 |
| `foldship_sync_finished` | `( $stats, $status, $trigger )` — 整个同步任务结束时触发 |
| `foldship_cache_purged` | `( $post_ids, $urls )` — 自动清理变更文章的页面缓存后触发 |

其中 `$page` 为 Notion API 返回的原始页面对象。大数据库增量同步时默认只拉取设置中用到的属性；一旦挂载了 `foldship_metadata` 过滤器，插件会自动改为拉取全部属性。新增内容或元数据过滤器后，未发生编辑的页面不会被增量同步重复处理，运行一次 `wp notion sync --full` 即可全量刷新。

## Abilities API

`includes/framework/Abilities.php` 通过 WordPress 6.9 的 Abilities API 注册了 `foldship/get-status`、`foldship/preview-sync`、`foldship/sync`、`foldship/publish-page` 和 `foldship/check-page`。管理员可使用应用程序密码通过 REST 调用：

```bash
curl -u "admin:应用程序密码" -H 'Content-Type: application/json' \
  -d '{"input":{"page":"https://www.notion.so/…"}}' \
  https://example.com/wp-json/wp-abilities/v1/abilities/foldship/publish-page/run
```

只读能力（`get-status`、`preview-sync`、`check-page`）使用 `GET` 请求；安装 MCP Adapter 后，这五项能力会自动暴露给 AI 助手。

## 远程推送接口（Ingest API）

如果 WordPress 服务器无法直连 Notion，可以让外部机器拉取并渲染页面后，通过管理员应用程序密码推送到本站。[foldship-engine](https://github.com/Frank-Loong/foldship-engine/blob/main/README-zh_CN.md#wordpress) 即基于这套接口实现，也欢迎接入自定义工具：

| 请求 | 用途 |
| --- | --- |
| `GET /wp-json/foldship/v1/ingest` | 检测连通性并返回当前插件版本 |
| `POST /wp-json/foldship/v1/ingest` | 导入或更新页面：`{ "page": {…}, "html": "…", "parent": "…" }` |
| `DELETE /wp-json/foldship/v1/ingest/{id}` | 按插件删除策略处理已删除的 Notion 页面（`id` 为 32 位十六进制页面 ID） |

`page` 为 Notion API 返回的原始页面对象，标题、状态、字段与分类法均按插件设置自动解析；`html` 为渲染后的正文，会经过与本地同步一致的安全过滤、媒体入库与站内链重写；有父页面时通过 `parent` 传入其 Notion ID。

响应返回 `id`、`url`（文章公开前为空）和 `result`（`imported`、`updated`、`skipped` 或 `deleted`）。返回 `409` 表示该页面已由插件自身直接同步；返回 `502` 表示媒体复制失败，调用方应重试推送。

## 前端资源

TypeScript 和 SCSS 源码位于 `src/`，构建产物输出至 `assets/dist/` 并随仓库提交。修改 `src/` 后请运行 `npm run build` 再提交；日常开发可使用 `npm run dev` 开启监听编译。

`npm run build` 同时会从 `node_modules` 同步 KaTeX 与 Mermaid 到 `assets/vendor/`，便于通过 `npm audit` 跟踪上游安全通告。升级这两个库时请锁定精确版本，并同步更新 `includes/framework/Frontend.php` 中的版本号常量（供 CDN 选项拼接地址）：

```bash
npm install --save-dev --save-exact katex@<version>
```

Prism 支持的高亮语言列表维护在 `src/frontend/components/languages.ts`。

## 翻译

代码内的源文案统一使用英文。新增或修改文案后运行 `bash scripts/i18n.sh`，在 `languages/*.po` 中补全译文，再运行一次脚本编译 `.mo`。更多说明与新增语言步骤见 [languages/README.md](../languages/README.md)。

## 构建发布包

```bash
npm run build && npm run build:verify
```

| `build/` 输出文件 | 用途 |
| --- | --- |
| `foldship-<version>.zip` | GitHub Release 完整版（含 GitHub 自动更新、CDN 开关与 cURL 连接复用） |
| `wordpress-org/foldship.zip` | WordPress.org 官方插件目录版 |

`npm run build:verify` 会核对全部文件的版本号一致性、校验压缩包内文件清单与 WordPress.org 裁剪规则，并验证重复打包的字节级确定性。

### WordPress.org 版裁剪机制

`scripts/build.js` 基于同一套源码生成 WordPress.org 版本，自动移除插件目录审核不允许的内容：`Updater.php`、`Update URI` 头部、第三方 CDN 加载逻辑以及直接 `curl_*` 调用。这些仅限 GitHub 版的片段由 `// github:start` 与 `// github:end` 包裹。

两个版本共用同一套配置和文章元数据。即便同时装在不同的目录中，启用其一会自动停用另一个，卸载也不会丢失数据。

## 发布新版本

1. 同步更新 `foldship.php`（插件头与 `FOLDSHIP_VERSION`）、`package.json`、`package-lock.json` 和 `readme.txt` 中的版本号，并在 `CHANGELOG.md` 和 `readme.txt` 中补充变更说明。`readme.txt` 只保留最近两三个次版本：WordPress.org 可能截断超过 10 KB 的内容，`npm run build:verify` 也会拒绝超过 10,000 字节的文件。
2. 运行 `bash scripts/i18n.sh` 与 `npm run build`，确认全部检查通过后提交。
3. 推送标签 `v<version>`。`.github/workflows/release.yml` 会重新跑完检查并自动创建带校验和的 GitHub Release。

### 同步上架 WordPress.org

首次提交需使用 `readme.txt` 中 `Contributors` 对应的账号，前往 https://wordpress.org/plugins/developers/add/ 上传 `build/wordpress-org/foldship.zip` 等待人工审核。审核通过后会获得官方 SVN 仓库，后续发版在本仓库的父目录执行：

```bash
svn checkout https://plugins.svn.wordpress.org/foldship foldship-svn
unzip -o Foldship/build/wordpress-org/foldship.zip -d <version> \
  && rsync -a --delete <version>/foldship/ foldship-svn/trunk/ \
  && rsync -a Foldship/.wordpress-org/ foldship-svn/assets/
cd foldship-svn \
  && svn add --force trunk assets \
  && svn status | sed -n 's/^! *//p' | xargs -r svn delete \
  && svn copy trunk tags/<version> \
  && svn commit -m "<version>"
```

插件目录页的 Banner、图标与截图保存在 `.wordpress-org/`，可通过 `tests/e2e/run.sh --demo images` 重新生成。这条命令也会更新 `demo/content` 里的示例文章，在线演示和目录页的 **Live Preview** 都通过 WordPress Playground 的 Blueprint 读取它们（`demo/blueprint.json`、`demo/blueprint-zh_CN.json` 和 `.wordpress-org/blueprints/blueprint.json`）。要让所有人看到预览按钮，需在插件页的 **Advanced** 中把预览设为公开。
