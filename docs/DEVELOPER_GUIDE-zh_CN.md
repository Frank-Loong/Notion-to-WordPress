[Foldship](../README-zh_CN.md) · [使用指南](Wiki.zh_CN.md) · [支持的内容](CONTENT_COMPATIBILITY.md) · [工作原理](PROJECT_OVERVIEW-zh_CN.md) · **开发者指南** · [English](DEVELOPER_GUIDE.md)

# 开发者指南

代码结构见[工作原理](PROJECT_OVERVIEW-zh_CN.md#结构)。请在 `develop` 分支上开发；`main` 只包含已发布的内容。

## 环境要求

- PHP 8.0 或更高版本，以及 Composer
- Node.js 22.15 或更高版本
- 在 WordPress 中运行测试：MySQL 或 MariaDB，以及 PHP 的 `curl`、`gd`、`mysqli` 扩展
- 修改界面文字：GNU gettext

## 初始化

```bash
npm ci
composer install
```

## 检查

```bash
npm run check
```

```bash
composer test && composer cs-check && composer analyze
```

`npm run check` 运行 Prettier、ESLint、TypeScript 和 Vitest。Composer 脚本分别运行 PHPUnit、PHPCS（WordPress-Extra
编码规范）和 PHPStan（级别 8，使用 WordPress 的类型定义）。CI 会运行全部检查，不允许有任何问题。

## 在 WordPress 中测试

`tests/e2e/run.sh` 会下载 WordPress，创建 `foldship_e2e_1` 到 `foldship_e2e_8` 数据库，启动模拟的 Notion API，并行运行所有场景，
用时不到一分钟。**每次运行都会删除并重建这些数据库**；数据库用户需要有创建数据库的权限。

```bash
FOLDSHIP_DB_USER=root FOLDSHIP_DB_PASSWORD=secret composer test:e2e
```

| 命令 | 用途 |
| --- | --- |
| `tests/e2e/run.sh "links between"` | 只运行名称包含该文字的场景 |
| `tests/e2e/run.sh --browser screenshots` | 浏览器检查（需要 Playwright），截图保存到这个已有的目录 |
| `tests/e2e/run.sh --acf` | 用 WordPress.org 上真实的 Advanced Custom Fields 测试字段 |
| `tests/e2e/run.sh --packages` | 构建出的安装包：从 2.1 更新、两个版本互相切换，以及官方的 Plugin Check。先运行 `npm run build`；需要 WP-CLI |
| `tests/e2e/run.sh --live` | 同步真实 Notion 中的一个数据库，见下文 |
| `tests/e2e/run.sh --demo images` | 重新生成文档中的中英文图片（需要 ffmpeg） |
| `FOLDSHIP_WP_VERSION=6.0 tests/e2e/run.sh` | 使用其他版本的 WordPress，默认为最新版本 |
| `UPDATE_SNAPSHOTS=1 composer test` | 接受转换结果的变化并更新 `tests/snapshots`，请检查差异 |

只有安装了 WP-CLI（命令为 `wp`，或用 `FOLDSHIP_WP_CLI` 指定）时才会测试命令。

`tests/e2e/mock-notion.js` 是模拟的 API，还可以让请求变慢、被限流或失败，故障恢复的场景就依赖这些功能。

### 每周用真实的 Notion 检查

每周一，`.github/workflows/weekly.yml` 会用最新的 WordPress 重新运行全部检查，并把真实 Notion 中的一个数据库同步两次。
这样即使代码没有变化，也能及时发现 Notion 或 WordPress 的改动造成的问题；失败时 GitHub 会发送邮件。
需要准备一个包含几篇页面的数据库，检查期间不要编辑它：

1. 在 Notion 中创建只有**读取内容**权限的内部集成，并把数据库连接到该集成。
2. 在 GitHub 仓库中打开 **Settings > Secrets and variables > Actions**，添加两个密钥：
   `NOTION_TEST_TOKEN`（集成密钥）和 `NOTION_TEST_DATABASE`（数据库链接）。
3. 手动运行一次 **Actions > Weekly check > Run workflow**，确认可用。

GitHub 上的输出是公开的，因此只包含数量和内容块类型，不包含标题和正文。需要详细信息时，在自己的电脑上运行同样的检查：

```bash
NOTION_TEST_TOKEN=密钥 NOTION_TEST_DATABASE=链接 FOLDSHIP_DB_USER=root FOLDSHIP_DB_PASSWORD=密码 tests/e2e/run.sh --live
```

## 钩子

| 过滤器 | 作用 |
| --- | --- |
| `foldship_content` `( $content, $page, $blocks )` | 在保存之前修改页面的 HTML 或区块 |
| `foldship_metadata` `( $metadata, $page, $database_id )` | 修改标题、状态、字段等。状态、摘要、密码、特色图片、分类和标签只有列在 `$metadata['managed']` 中才会写入 |
| `foldship_load_math_assets` `( true )` | 返回 `false` 时不加载 KaTeX 和 Mermaid，例如主题已经提供 |
| `foldship_highlight_code` `( true )` | 返回 `false` 时代码保持为普通文本，例如由其他插件着色 |
| `foldship_map_tiles` `( $address )` | 更换地图图片的来源，地址中包含 `{z}`、`{x}` 和 `{y}` |
| `foldship_use_external_featured_image` `( false )` | 返回 `true` 时，外部网站的特色图片只保存地址（自定义字段 `_notion_featured_image_url`） |

| 动作 | 时机 |
| --- | --- |
| `foldship_page_imported` `( $post_id, $page, $metadata, $is_new )` | 页面已完整导入，包括字段和图片 |
| `foldship_page_removed` `( $post_id, $page_id )` | 因为页面被删除，文章已移除 |
| `foldship_sync_finished` `( $stats, $status, $trigger )` | 同步结束，例如可以用来清除缓存 |

`$page` 是 Notion API 返回的内容。添加过滤器后，没有变化的页面不会自动重新导入，请运行一次 `wp notion sync --full`。

## 前端

源代码在 `src`，编译结果在 `assets/dist`。编译结果也会提交到仓库，所以修改 `src` 后，请先运行 `npm run build` 再提交。`npm run dev` 会在每次修改后自动编译。

`assets/vendor` 中的 KaTeX 和 Mermaid 由同一条命令从 npm 复制，`npm audit` 会报告其中已知的问题。更新时安装确切的版本，
并在 `includes/framework/Frontend.php` 中填写同样的版本号，供使用 CDN 的网站加载：

```bash
npm install --save-dev --save-exact katex@<version>
```

`src/frontend/components/languages.ts` 列出了 Prism 会着色的语言。

## 翻译

代码中的文字是英文。修改后运行下面的脚本，翻译 `languages/foldship-zh_CN.po` 中新增的条目，然后再运行一次：

```bash
bash scripts/i18n.sh
```

## 构建 ZIP

```bash
npm run build && npm run build:verify
```

| `build` 中的文件 | 用途 |
| --- | --- |
| `foldship-<version>.zip` | GitHub 上的发布版本 |
| `notion-to-wordpress-<version>.zip` | 内容相同，供 2.1 及更早版本的网站更新，见下文 |
| `wordpress-org/foldship.zip` | WordPress.org 插件目录 |

校验会检查所有版本号和归档内容，并确认相同的文件每次都得到相同的归档。

### WordPress.org 版

`scripts/build.js` 用同一份文件生成这个版本，去掉插件目录不接受的内容：`Updater.php` 和 `Update URI` 头部（更新由
WordPress.org 提供）、来自 CDN 的脚本，以及 cURL 函数。这些代码写在 `// github:start` 和 `// github:end` 之间。

两个版本使用相同的设置和文章。如果它们装在不同的文件夹中，启用其中一个会停用另一个，删除其中一个会保留数据。

### 原来的名字

插件在 2.0 及之前名为 Notion-to-WordPress，文件则到 2.1 为止沿用这个名字。`includes/framework/Former_Name.php` 会把这些网站保存的数据改名一次，
并让原来的 Webhook 地址和钩子名称继续有效。

主文件消失时，WordPress 会停用插件。所以 `notion-to-wordpress-<version>.zip` 保留原来的文件夹，并带有一个把 WordPress
指向 `foldship.php` 的文件。2.1 及更早版本只接受来自仓库原地址的下载，用户需要手动上传一次这个安装包；之后网站会按这个
文件名自动找到更新，所以每次发布都需要它。

## 发布

1. 更新 `foldship.php`（插件头部和常量）、`package.json`、`package-lock.json` 和 `readme.txt` 中的版本号，并在
   `readme.txt` 中说明变更。
2. 运行 `bash scripts/i18n.sh` 和 `npm run build`，提交结果。
3. 推送标签 `v<version>`。发布工作流会重新运行检查并创建 GitHub Release；任何检查失败都会阻止发布。

### 发布到 WordPress.org

第一次发布时，用 `readme.txt` 中 `Contributors` 所写的账号，在 https://wordpress.org/plugins/developers/add/ 上传
`build/wordpress-org/foldship.zip`。审核由人工进行，可能需要几周。通过后，WordPress.org 会提供一个 Subversion 仓库。
以后每个版本，在与本仓库同级的文件夹中运行：

```bash
svn checkout https://plugins.svn.wordpress.org/foldship foldship-svn
```

```bash
unzip -o Foldship/build/wordpress-org/foldship.zip -d <version> && rsync -a --delete <version>/foldship/ foldship-svn/trunk/ && rsync -a Foldship/.wordpress-org/ foldship-svn/assets/
```

```bash
cd foldship-svn && svn add --force trunk assets && svn status | sed -n 's/^! *//p' | xargs -r svn delete && svn copy trunk tags/<version> && svn commit -m "<version>"
```

目录页面的图片在 `.wordpress-org` 中，用 `tests/e2e/run.sh --demo images` 重新生成。
