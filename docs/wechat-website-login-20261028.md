# Website WeChat login — 2026-10-28

The operator supplied the new SockSpecs website application credentials in the ignored local .local/commerce/config.json. Only login.website was copied to /etc/sockspecs-cn/commerce/config.json on claw-host, preserving ownership/mode and all other fields. A root-only config.before-website-login-* backup was created. No credential values are recorded here.

Enabled login.website.enabled and WordPress sscn_wechat_login_enabled=yes. Official-account login and payment mode flags were not modified. Normal code sync excludes these private settings; no application-code change was needed.

Validation:
- Existing local commerce-login integration checks pass (identity reuse, privilege and binding protection, application isolation, browser-bound state, replay/expiry protection, redirects and mocked OAuth exchange).
- Anonymous account page renders an active WeChat login link.
- Start returns 302 to open.weixin.qq.com/connect/qrconnect with snsapi_login, the correct domestic callback and a browser-bound state cookie.
- WeChat returns HTTP 200, the application name 索克派 and a QR image. This confirms the authorization page, not a completed user login or successful secret/code exchange.
- Actual scan/consent and callback login await the operator. Use an unauthenticated customer session, not a WordPress administrator account (privileged account linking is intentionally rejected).

Rollback: disable the website enabled flag or restore only the website branch from the private backup; do not roll back unrelated payment settings.

## Recognizable login button
- Reused the unmodified white WeChat mark from the official weixin.qq.com homepage stylesheet; provenance is stored beside the SVG. Locally served asset avoids a new third-party runtime request.
- Customer and supplier login links share the green icon button. External-browser wording is 微信扫码登录; in-WeChat OAuth wording remains 微信登录. Mobile external browsers get a concise scan/email hint.
- No OAuth protocol, state binding, app mapping, payment flags or credentials changed.
- Official website-app guide describes qrconnect/snsapi_login and desktop fast login (Windows/Mac); it does not define a general external-mobile-browser app wake-up flow: https://developers.weixin.qq.com/doc/oplatform/Website_App/WeChat_Login/Wechat_Login.html
- In-WeChat webpage OAuth is a separate official-account capability, still disabled here: https://docs.cloudbase.net/integration/wechat-official-oauth
- Existing local login integration tests and deployment checks passed.
- Deployed release /srv/sockspecs-cn/releases/20261028T030153211993Z. Browser screenshot confirms official logo and green button; HTTP checks confirm desktop/mobile labels, mobile scan hint, official-account disabled gate and locally served SVG.

## Official-account web authorization enabled — 2026-10-28 23:06 UTC

Operator confirmed sockspecs.cn was configured as the official account webpage authorization domain. Verified the configured official account AppID matches the operator-supplied wx16f1c1725bb2183b, then enabled only login.official.enabled in the domestic server private configuration. A root-only config.before-official-login-20261028T230621Z.json backup exists beside that configuration. No secrets were printed, no source code deployment was needed, and payment flags were preserved.

Public HTTP checks with independent cookie jars:
- MicroMessenger mobile user agent: account-page login starts HTTP 302 to /connect/oauth2/authorize with snsapi_base and the expected official AppID.
- External mobile Chrome user agent: still HTTP 302 to /connect/qrconnect with snsapi_login.
- Both preserve the domestic callback and issue a browser-bound state cookie.

These checks verify routing, not a real WeChat authorization/code exchange. AppSecret validity and WeChat platform domain acceptance still require a real in-WeChat login. Existing application-scoped identities and explicit account binding rules are unchanged.
