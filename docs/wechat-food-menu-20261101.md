# Food calculator in the official-account menu

Approved on 2026-11-01. Top-level entries: 选购袜子 / 食物计算 / 我的服务. 我的服务 contains 我的订单 and 供货工作台, retaining their existing destination URLs.

食物计算 opens `/?sscn_menu=food`, resolving to `/cal`. An anonymous WeChat browser uses the existing official-account OAuth flow with state, browser binding and identity resolution, then returns to the calculator. Existing logged-in users go straight to `/cal`. A normal browser goes to the public calculator without forced authentication. Direct `/cal` remains public; private plans and weight logs still require the current account. No change to scopes, credentials, UnionID mapping or notifications. First-time authorization can require a WeChat confirmation.

The OAuth destination allowlist now accepts the exact canonical calculator URL. Binding/reauthentication remains directed to the binding editor. Nested menu comparison handles provider-added empty children and key order, and preserves meaningful differences; the admin preview supports nested items.

Validation: local official-account mock integration (menu backup/idempotency/nested preview and destinations), food tool private-data tests, and commerce-login regression passed. Deployment uses the usual sync script (including composer check). `tools/deploy/publish-food-menu.php` only accepts the previously reviewed live menu or the exact desired result, backs up the former in `sscn_official_menu_before_food_20261101`, and reads the published menu back. It sends no follower messages.

A real phone must finish WeChat authorization; server probes only verify the redirect chain up to the provider. WeChat clients may cache the preceding menu.

## Live result

Deployed `/srv/sockspecs-cn/releases/20261101T113219602401Z` (previous release `20261101T112152328985Z`). Full deployment checks passed. Public HTTP probes confirmed ordinary browsers reach `/cal` with the weight form and private/no-store headers; anonymous MicroMessenger requests reach the official OAuth authorization endpoint with `/cal` as the preserved return. Published the menu and read it back successfully from WeChat. No real OAuth authorization was completed during verification and no notification messages were sent.
