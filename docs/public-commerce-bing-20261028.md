# Domestic public launch / Bing — 2026-10-28

Operator authorized public indexing and purchase/payment activation after ICP approval. Domestic store only. No bb or international service edits, no stock/price changes.

## Changes
- Alipay SDK and callback signature type corrected from `SCNA2` to official `RSA2`; regression tests cover the cashier form and rejection of unknown signature algorithms.
- WeChat notify URL now `https://sockspecs.cn/wc-api/sscn_wechat/`. The provider rejects query strings in notify URLs. Exact nginx route internally dispatches the existing signed WooCommerce callback handler; historical query callback remains available.
- Separate Alipay page/wap permission flags, fail closed. WeChat-browser Alipay is hidden. Existing WeChat native/h5/jsapi flags retained.
- Removed nginx's blanket noindex response header. Explicit robots.txt and wp-sitemap.xml routing works with plain permalinks. WordPress blog_public=1, coming_soon=no, environment=production.
- Production private config enables desktop Alipay Page and WeChat Native only. Gateway settings enabled. WAP/H5/JSAPI and OAuth remain disabled.
- Mobile checkout explains that desktop checkout is currently required, rather than offering gateways whose provider permissions are missing.
- Bing verification meta tag added to the local theme and deployed.

## Evidence
- Existing bb-derived payment credentials were already present outside web root. No secrets printed or committed.
- Alipay signed query: 40004 / ACQ.TRADE_NOT_EXIST (expected for a unique nonexistent test order).
- Alipay Page: HTTP 302 to unitradeprod.alipay.com cashier. Unpaid test transaction close requested successfully.
- WeChat Native: production API issued a QR payment URL for a one-fen unpaid probe. No payer authorization or charge. Closing an unscanned Native QR returned PARAM_ERROR / merchant order number error; these probes expire after ten minutes.
- Alipay WAP: insufficient-isv-permissions / ISV权限不足. Needs merchant/app mobile-website payment permission.
- WeChat H5: NO_AUTH / 商户号该产品权限未开通. Needs merchant-platform H5 product activation and domain configuration.
- Full existing lint/standards/test suite plus signature and provider-mode regressions passed in each release.
- Isolated guest HTTP + Store API: four-pair selection persists; items_count=4, both desktop gateways offered, no cart errors. Initial raw HTML contains the Blocks empty-cart fallback until JS loads; this is not a lost cart.
- Browser: four pairs at ¥14.90 = ¥59.60, free shipping, both Alipay and WeChat displayed in checkout. No Place Order action, payment, or transaction email. Test browser cart item removed afterward.
- Homepage, robots.txt, sitemap index/product sitemap return 200; no blanket noindex. WeChat callback GET returns 405 as expected.

## Operational changes / rollback
- Code deployed with tools/deploy/sync-code.py --apply. Release: /srv/sockspecs-cn/releases/20261028T000502235087Z.
- Nginx backup: /srv/sockspecs-cn/nginx-before-launch-*.conf. Only domestic site config changed; nginx config test passed before reload.
- Private config backup: /etc/sockspecs-cn/commerce/config.before-launch-*.json. Contains credentials: never expose or commit.
- WP options initial snapshot: sscn_public_commerce_before_20261027. Guarded option updater tools/deploy/enable-public-commerce.php.
- WP_ENVIRONMENT_TYPE changed from staging to production with WP-CLI. Fresh bootstrap intentionally remains staging.

## Remaining validation / setup
- Real payer transaction, callback delivery, order paid status, stock decrement and refund roundtrip have NOT been exercised against a live payer. Offline crypto/order checks do not replace that acceptance test.
- Mobile provider permissions and WeChat login/domain approval remain pending; do not enable by guessing.
- Existing domestic privacy page ID 3 is still an unpublished default draft; checkout policy links need a separately reviewed domestic privacy/terms publication.
- Bing verification and sitemap submission result recorded below after UI confirmation.

## Bing result
- Existing Microsoft sign-in completed; sockspecs.cn added and verified through the homepage meta tag.
- Submitted https://sockspecs.cn/wp-sitemap.xml on 2026-10-28. Bing shows one known sitemap, status Processing, zero errors/warnings; no claim of completed indexing.
- Proof: /home/jianglibo/Documents/Codex/bing-sockspecs-submitted-20261028.png.
- Browser test cart removed and administrator selection draft restored to empty. Only a checkout draft may remain from WooCommerce Blocks' automatic draft lifecycle; no Place Order click or payment.

## Follow-up: Alipay mobile and customer header
- Operator confirmed Alipay approval. A signed unpaid WAP probe now redirects to mclient.alipay.com (HTTP 302); closing the unpaid probe succeeded. Enabled only alipay.modes.wap in private configuration, with a private rollback backup. WeChat H5/JSAPI and OAuth remain disabled.
- Header now exposes login/register for guests, account/logged-in/logout for authenticated users, and cart with pair count. Classic cart fragments and the Blocks cart store refresh the badge. Duplicate static account/cart menu entries are suppressed at render time.
- Removed the obsolete homepage preview/payment-unavailable paragraph with an exact-match content update and backup; other homepage content is preserved.
- No actual payment or refund performed.
- Final follow-up release: /srv/sockspecs-cn/releases/20261028T011116398945Z; full checks pass. Guest HTTP confirms login/register, cart badge and absence of stale preview notice. Logged-in browser confirms account/status/logout and four-pair cart.
- Blocks exposes camelCase itemsCount; the header uses this field and explicitly depends on the Blocks data store on cart/checkout pages.
