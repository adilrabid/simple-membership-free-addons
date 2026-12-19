# Notes for code agents

## Translations

Do not use `SwpmUtils::_()` or `SwpmUtils::e()` in new or changed code. Translation tools cannot extract strings from them. Use the standard WordPress functions (`__()`, `esc_html__()`, `esc_html_e()`, `esc_attr_e()`, `_n()`, or `printf()` with a `/* translators: */` comment) with a literal text domain. Choose the escaping function that fits where the text is output. When you edit a line that still uses the old functions, convert it.

Use the text domain from the add-on's `Text Domain:` header. If the header has none, use `'simple-membership'`, the main plugin's domain. For example, `02.API-related-grp/swpm-rest-api` uses its own `'swpm-rest-api'` domain because it may be published on WordPress.org.
