# TempMailCheck for WordPress

Source of the [TempMailCheck](https://tempmailcheck.com) WordPress plugin: blocks disposable, temporary and
undeliverable email addresses on WordPress registration, WooCommerce (classic checkout and the Checkout block),
comments, Contact Form 7 and WPForms, using the TempMailCheck API. It fails open: if the API is slow or your
quota is used up, signups go through.

- Plugin code: [`tempmailcheck/`](tempmailcheck/) (what ships to WordPress.org; see its `readme.txt`)
- WordPress.org page assets (icon, banners, screenshots): [`assets/`](assets/)
- Build the zip: `sh bin/build-zip.sh` (writes `dist/tempmailcheck-<version>.zip`)
- Tests: `phpunit -c phpunit.xml.dist` (unit, with WordPress stubs); `tests/e2e/run.sh <empty folder>` (real WordPress + WooCommerce, CF7, WPForms)
- Coding standards: `phpcs --standard=phpcs.xml.dist tempmailcheck`

Docs and a free API key: https://tempmailcheck.com/docs. License: GPLv2 or later.
