# Translations

The settings come in 24 languages. Most have not been checked by a native speaker yet, so
corrections are very welcome. 中文说明见下文。

| File | Content |
| --- | --- |
| `foldship.pot` | All texts of the plugin, in English |
| `foldship-<locale>.po` | The translation, for people |
| `foldship-<locale>.mo` | The same, for WordPress |

## Improve a translation

Open the `.po` file with [Poedit](https://poedit.net/), change what sounds wrong, and save; Poedit writes the `.mo` file
as well. Then open a pull request for the branch `develop` with both files. You can also just describe the mistake in an
[issue](https://github.com/Frank-Loong/Foldship/issues).

Keep placeholders such as `%1$s`, and the names of products. Names of Notion's own buttons should be those that Notion
shows in your language.

## Add a language

1. Copy `foldship.pot` to `foldship-<locale>.po`, for example `foldship-sv_SE.po`. WordPress lists the
   [locales](https://make.wordpress.org/polyglots/teams/).
2. Translate it. The texts `F Y` and `M Y` are [date formats](https://wordpress.org/documentation/article/customize-date-and-time-format/).
3. Add a line with the name of the language to `LANGUAGES` in `includes/framework/I18n.php`.

`vendor/bin/phpunit` checks that no text and no placeholder is missing.

## After changing texts in the code

This collects the texts, updates all `.po` files and compiles them. It needs GNU gettext. Translate the new entries
and run it again:

```bash
bash scripts/i18n.sh
```

## 中文说明

改进译文：用 [Poedit](https://poedit.net/) 打开对应的 `.po` 文件，修改后保存，Poedit 会同时生成 `.mo`。把这两个文件提交到
`develop` 分支即可，也可以只在 [issue](https://github.com/Frank-Loong/Foldship/issues) 里说明哪里不对。

新增语言：把 `foldship.pot` 复制为 `foldship-<locale>.po` 并翻译，然后在 `includes/framework/I18n.php` 的 `LANGUAGES`
中加一行。请保留 `%1$s` 这样的占位符和产品名称。
