# WeChat in-app payment enabled — 2026-10-29

The operator reported no payment methods while checking out in WeChat. Live diagnosis showed JSAPI remained disabled from initial launch, while Alipay is deliberately unavailable in MicroMessenger. UnionID changes did not change payment flags.

Read-only gateway matrix confirmed desktop Alipay + Native, ordinary mobile Alipay WAP, and no WeChat-browser gateway before this change. Official login is enabled and its AppID matches the merchant payment AppID.

A live one-fen JSAPI prepayment probe with user #3's verified official OpenID returned a prepay ID. No payment authorization, charge or WooCommerce order was created. Immediate close returned HTTP 400 PARAM_ERROR; probe expires after ten minutes and its payment credentials were not exposed to a browser.

Applied the guarded local operation `tools/operations/enable-wechat-jsapi.py` to production private configuration. Only `wechat.modes.jsapi` changed to true. Private backup: `/etc/sockspecs-cn/commerce/config.before-jsapi-20261029T002353Z.json`. No code release/restart required, configuration is read per request.

After activation the live gateway matrix reports WeChat payment available in MicroMessenger; existing desktop and ordinary mobile availability unchanged. Real in-app payment UI, merchant authorized payment directory and completed payment notification still require the operator's device test. Do not claim an end-to-end real payment from the server probe alone.
