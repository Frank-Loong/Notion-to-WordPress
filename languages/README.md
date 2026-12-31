# Translations

The source texts are Chinese, the English translation is complete. Sites in any other language get
the English one until a translation exists. The language can also be chosen in the settings
(**Advanced & logs → Plugin language**).

| File | Content |
| --- | --- |
| `notion-to-wordpress.pot` | All texts, collected from the code |
| `notion-to-wordpress-<locale>.po` | Translation to edit |
| `notion-to-wordpress-<locale>.mo` | Compiled file that WordPress loads |

## After changing texts in the code

`scripts/i18n.sh` collects the texts, updates the `.po` files and compiles them (needs GNU gettext).
Fill in the entries it reports as untranslated in `notion-to-wordpress-en_US.po`, for example with
[Poedit](https://poedit.net/), and run it again:

```bash
bash scripts/i18n.sh
```

## Adding a language

1. Copy `notion-to-wordpress.pot` to `notion-to-wordpress-<locale>.po`, for example `-fr_FR.po`.
2. Translate it and compile it to `.mo`. Poedit does this when you save.
3. Add the locale to the loop in `scripts/i18n.sh`.
