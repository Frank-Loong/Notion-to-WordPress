# Contributing

The [developer guide](docs/DEVELOPER_GUIDE.md) explains the setup, the checks and the tests in a real WordPress. The
[overview](docs/PROJECT_OVERVIEW.md) explains how the code is organized, and what the plugin does not want to be:
Notion stays the only source, and a page that cannot be read is never treated as deleted.

- Send pull requests to the branch `develop`. `main` only has what is published.
- Open an issue before a larger change, so that nobody works in vain.
- Add a scenario to `tests/e2e/scenarios` for every change of the sync or of the generated content.
- Texts in the code are English. After changing them, run `bash scripts/i18n.sh`, add the Chinese translation, and run
  it again.

请参阅[开发者指南](docs/DEVELOPER_GUIDE-zh_CN.md)和[工作原理](docs/PROJECT_OVERVIEW-zh_CN.md)。
