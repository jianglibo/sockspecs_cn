# Domestic WordPress 7.1.5 security update

On 2026-12-04 the operator authorized upgrading the domestic site. Updated only claw-host:/srv/sockspecs-cn/public from 7.1.4 to 7.1.5 through the official WP-CLI core updater (en_US distribution, zh_CN site locale preserved). No custom-code deployment, international changes, or shared service restart.

Private on-server recovery directory: /var/backups/sockspecs-cn/wp-7.1.5-20261204T075657Z. Contains single-transaction database.sql.gz, public-tree site.tar.gz (symlinks preserved), SHA256SUMS, settings snapshot and current release path. Both archives passed gzip integrity checks before upgrade. This is not an off-server backup; do not restore the database over newer orders without reconciliation.

Official 7.1.5 checksums passed. Database already at version 61833. Maintenance mode inactive. Locale, currency, store visibility, active plugin list and theme matched the pre-update snapshot. Alipay and WeChat gateways load and remain enabled.

Public HTTP checks passed for home, SS-S0001 product, password login, cart, cal and md2wx. Empty-cart checkout correctly redirects to cart. Store API cart returns valid items/totals data. Alipay callback GET rejects with expected 405. No fatal-error page observed. No live login, SMS, order creation or payment was performed; these checks establish availability, not end-to-end transaction completion.
