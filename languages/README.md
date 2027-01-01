# Translations

Foldship's admin interface ships in 24 languages. Most translations haven't been proofread by native speakers yet, so fixes and improvements are always welcome. （中文说明见下方）

| File | Purpose |
| --- | --- |
| `foldship.pot` | Source English strings extracted from the plugin |
| `foldship-<locale>.po` | Human-editable translation catalog |
| `foldship-<locale>.mo` | Compiled binary catalog loaded by WordPress |

## Improving an existing translation

Open the `.po` file in [Poedit](https://poedit.net/), edit anything that sounds unnatural, and save—Poedit updates the matching `.mo` file automatically. Open a pull request against `develop` with both files, or simply point out what needs fixing in an [issue](https://github.com/Frank-Loong/Foldship/issues).

Keep format placeholders like `%1$s` and product names (Notion, WordPress, Foldship) intact. For Notion's own UI labels (such as "Connections"), use the exact wording Notion displays in your language.

## Adding a new language

1. Copy `foldship.pot` to `foldship-<locale>.po` (for example `foldship-sv_SE.po`). See the official [WordPress locale list](https://make.wordpress.org/polyglots/teams/).
2. Translate the strings. Note that `F Y` and `M Y` are [PHP/WordPress date formats](https://wordpress.org/documentation/article/customize-date-and-time-format/).
3. Register the locale and its native display name in `LANGUAGES` inside `includes/framework/I18n.php`.

Running `vendor/bin/phpunit` verifies that every string is translated and no placeholder is dropped or altered.

## Updating strings after code changes

Run the script below (requires GNU gettext) to re-extract strings, merge updates into every `.po` file, and recompile the `.mo` files. Fill in any new translations, then run it once more:

```bash
bash scripts/i18n.sh
```

---

## 中文说明

- **改进现有译文**：用 [Poedit](https://poedit.net/) 打开对应的 `.po` 文件修改并保存（Poedit 会自动重新生成 `.mo`），将两个文件一起提交 PR 到 `develop` 分支即可；也可以直接在 [Issue](https://github.com/Frank-Loong/Foldship/issues) 里留言指出哪里读着别扭。
- **新增语言**：将 `foldship.pot` 复制为 `foldship-<locale>.po` 并完成翻译，再在 `includes/framework/I18n.php` 的 `LANGUAGES` 常量中登记该语言。请保留 `%1$s` 等占位符与产品名称。
