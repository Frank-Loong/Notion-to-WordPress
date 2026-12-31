#!/usr/bin/env bash
# Collect the texts of the plugin and compile the translations. Needs GNU gettext.
# The source texts are Chinese. Translate the empty entries of the .po files, then run this again.
set -euo pipefail
cd "$(dirname "$0")/.."
name=languages/notion-to-wordpress
version=$(sed -n "s/^ \* Version: *//p" notion-to-wordpress.php)

{ echo notion-to-wordpress.php; echo uninstall.php; find admin includes -name '*.php'; } | LC_ALL=C sort |
  xgettext --files-from=- --language=PHP --from-code=UTF-8 --add-location=file --sort-by-file \
    --add-comments=translators --package-name='Notion to WordPress' --package-version="$version" \
    --msgid-bugs-address='https://github.com/Frank-Loong/Notion-to-WordPress/issues' \
    --keyword=__:1 --keyword=_e:1 --keyword=_x:1,2c --keyword=_n:1,2 \
    --keyword=esc_html__:1 --keyword=esc_html_e:1 --keyword=esc_attr__:1 --keyword=esc_attr_e:1 \
    --output="$name.pot"
# WordPress translates the description in the header of the plugin as well.
printf '\n#: notion-to-wordpress.php\nmsgid "%s"\nmsgstr ""\n' "$(sed -n 's/^ \* Description: *//p' notion-to-wordpress.php)" >> "$name.pot"
sed -i -e 's/charset=CHARSET/charset=UTF-8/' -e '/^"POT-Creation-Date/d' "$name.pot"

for locale in en_US zh_CN; do
  msgmerge --quiet --update --backup=none --no-fuzzy-matching --sort-by-file "$name-$locale.po" "$name.pot"
  msgattrib --no-obsolete --sort-by-file -o "$name-$locale.po" "$name-$locale.po"
  if [ "$locale" = zh_CN ]; then # Same as the source.
    msgen --sort-by-file -o "$name-$locale.po" "$name-$locale.po"
  fi
  sed -i "s/^\(\"Project-Id-Version: Notion to WordPress \)[^\\\\]*/\1$version/" "$name-$locale.po"
  msgfmt --check --statistics -o "$name-$locale.mo" "$name-$locale.po"
done
