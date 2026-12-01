# Domestic WeChat official account — 2026-10-29

Domestic store only. The existing verified service account is reused, with credentials outside Git/webroot in `/etc/sockspecs-cn/commerce/config.json`. Its AppID/secret come from `login.official`; `official_account` contains enabled, original_id, token, encoding_aes_key. The local private config has the same callback fields; local provider requests are blocked except explicit fixture responses.

## Menu and login

WooCommerce → 微信服务号 previews/publishes three view buttons: 选购袜子, 我的订单, 供货工作台. They target `/?sscn_menu=shop|orders|supplier`. Order/workbench links initiate the existing official-account OAuth inside WeChat when signed out and preserve their exact destination. Shopping stays public. Outside WeChat the ordinary website login remains available. Menus do not grant supplier access: existing user-to-supplier membership controls all data.

Publishing backs up the old remote menu in the non-autoloaded `sscn_official_menu_backup` option. Re-publishing identical buttons does not overwrite the backup. The new callback is `https://sockspecs.cn/wc-api/sscn_official/`. WeChat platform settings must switch the existing server URL to this address, keeping the same Token/EncodingAESKey, safe mode, XML. Do not stop bb or unrelated cjj365.cc services. The previous callback remains running until the owner changes platform settings. Obsolete price-alert/certificate menu actions are not implemented in this store.

Safe-mode POST verifies the message signature, decrypts AES-256-CBC with WeChat padding, checks AppID and original receiver ID, rejects malformed/oversized/entity-bearing XML, and deduplicates authenticated events. GET URL verification supports official-account plain signed echo and encrypted echo. Transient internal errors return 503 for retry. Follow events invalidate the subscription cache; actual subscription is queried before notification. Template receipts are matched to message ID and expected recipient, including receipts that arrive before the send response. Ordinary inbound messages/obsolete events are acknowledged; this implementation does not provide a chat inbox or automatic customer-service replies.

## Supply notifications

The workbench lets an explicitly linked supplier user opt in/out of WeChat reminders. Enabling requires their service-account OpenID and a confirmed follow. Website QR login alone does not imply following the service account.

An approved order/supply template and exact field mapping must be configured before activation. Existing subscription/device-alert templates are not repurposed. Mapping sources: order = internal supply reference, time = payment time, summary = 新供货订单，请查看并处理. No customer names, phone numbers, addresses or prices are included. Notification links open the supplier menu entry. Recipient membership, supplier enable state, follow status, payment and parcel state are checked at sending time.

Only orders paid after enabling qualify; existing orders are never bulk-notified. Durable per-order/supplier/user ledger prevents duplicates across jobs, repeated payment events and parcel rebuilds. Status distinguishes API accepted, delivered, delivery failed, rejected, unknown, not following. A timeout/crash is not automatically resent. SMS stays independent and remains enabled as the current notification channel; enabling WeChat currently adds it alongside SMS. There is no automatic replay of historic failed messages.

The provider supports no automatic platform URL change via the menu API. Callback setup and appropriate template approval remain platform-side steps. Do not claim live WeChat delivery until a real supplier opts in and an appropriate template is configured and tested.

## Validation

- `composer check`: PHP lint, existing checks, safe-mode cryptographic/XML verification tests.
- `tools/wp.sh eval-file tests/official-account.php`: local actual WooCommerce orders + mocked WeChat. Covers menu backup, OAuth return, binding safety, recipient consent/authorization, no customer data in message, deduplication, receipt race and recipient match, ambiguous timeout, cancellation, revocation, historic orders and unfollowing. Temporary config and fixtures restored.
- `tools/wp.sh eval-file tests/supplier-portal.php --user=sockspecs_cn`: existing supplier workflow.
- `tools/wp.sh eval-file tests/commerce-login.php`: existing UnionID/login/binding regression.
- Deployment uses the existing domestic sync script; visibility/payment settings and catalog data are preserved.

## Rollback

Restore previous release using the existing atomic deployment procedure. If callback was switched, set platform URL back to `https://cjj365.cc/weixin` with its original security settings. Restore the backed-up menu's `menu.button` through `menu/create` (account administrator action). Disable notification settings to stop new jobs; workers also check enabled state before sending. Preserve ledger/history. No database schema migration is introduced.

## Deployment result

Deployed domestic release `/srv/sockspecs-cn/releases/20261029T045456431155Z` using the existing sync script. Last pre-task release is `/srv/sockspecs-cn/releases/20261029T015820730355Z`. Public probes passed signed echo verification, encrypted event acceptance/replay acknowledgement, forged signature rejection, unsigned POST rejection, all three menu redirects, official OAuth start for protected destinations, and homepage availability. These probes use a fictional unbound sender and do not establish actual WeChat delivery.

Published menu successfully and read it back from WeChat: 选购袜子 / 我的订单 / 供货工作台. The original menu is backed up in WordPress. During verification, WeChat returned code 40033 for JSON Unicode escapes; requests now send literal UTF-8 (`JSON_UNESCAPED_UNICODE`) and this is covered by a regression test. Callback routing explicitly handles the exact URL under plain permalinks without changing NGINX configuration.

The server callback URL has NOT been changed in the WeChat platform; the owner must replace the old URL with the new one, retaining safe/XML mode and existing token/key. Supplier template notification remains disabled pending an appropriate approved template and supplier opt-in. No real supplier notification was sent in this implementation task. The existing SMS channel and bb application remain unchanged.
