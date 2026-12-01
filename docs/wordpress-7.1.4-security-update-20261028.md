# Domestic WordPress 7.1.4 security update

Operator authorized the domestic update on 2026-10-28. Upgraded only claw-host:/srv/sockspecs-cn/public from 7.1.3 to 7.1.4 using WP-CLI's official core updater. No custom-code release or international change was needed.

## Recovery copy

Private server directory: /var/backups/sockspecs-cn/wp-7.1.4-20261028T224248Z

- database.sql.gz: single-transaction database export.
- site.tar.gz: public tree, including wp-config.php; custom-code symlinks remain symlinks pointing at unchanged releases.
- SHA256SUMS: archive hashes. Both gzip integrity checks passed before updating.
- This is an on-server backup, not an off-server disaster-recovery copy. Do not restore the database over newer orders without reconciliation.

## Installation

The localized zh_CN 7.1.4 full package returned HTTP 404. Used the official en_US core distribution; the site locale remains zh_CN and existing Chinese translations remain installed. Created the dedicated user's private WP-CLI cache directory. Core update completed; the database already matched db version 61833. Official core checksums passed. No pending core updates remain; maintenance mode is inactive.

Updated new-install defaults in .env.example, tools/setup-local.sh and tools/deploy/remote-site.py to 7.1.4; shell/Python syntax validation passed. These defaults do not reinitialize or redeploy the running store. Existing local development runtime was not upgraded in this operation.

## Checks

- Locale zh_CN, currency CNY, live visibility preserved.
- Active plugin versions unchanged: WooCommerce 11.2.1, Matomo 5.13.1, WP Mail SMTP 4.10.2, parameter-commerce 0.1.0, sscn-commerce 1.0.0.
- Alipay and WeChat gateway classes load and remain enabled.
- Public homepage, product SS-S0001, catalog, cart, account and wp-login pages return HTTP 200 with no fatal error page.
- Empty-cart checkout redirects to the cart as expected; Store API cart endpoint returns valid items/totals JSON.
- Both Alipay notification routes reject GET with expected HTTP 405; no payment was initiated and no signed notification was fabricated.
- md2wx and WeChat verification file return HTTP 200; verification file bytes unchanged.
- No real login, purchase, SMS delivery or payment completion was performed. These checks verify availability and initialization, not a fresh end-to-end transaction.
