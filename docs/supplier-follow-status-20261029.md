# Supplier official-account follow status — 2026-10-29

Domestic supplier workbench now displays the logged-in member's official-account follow state separately from notification consent. Supplier edit screens show the same information for saved associated members and their read-only reminder preference. Adding a member in the picker requires saving before that member's status appears.

States distinguish following, not following, missing official-account identity, unconfigured API, unknown/expired cache and query failure. Cached query timestamps are displayed in the WordPress site timezone. Page rendering makes no external calls. The refresh button performs authenticated server-side WeChat user/info lookup; results use the existing five-minute cache, with a ten-second reuse window for repeated refresh clicks. Existing subscribe/unsubscribe events invalidate this cache. Failed queries invalidate stale results and never claim the user is not following.

Refresh requires a supplier-scoped member relationship and per-user/per-supplier nonce. A supplier can inspect only their own status and only while authorized for the supplier. Staff need manage_woocommerce and supplier edit permission; the target must still be linked to that supplier. No public query endpoint, raw WeChat identifiers, notification sends or opt-in changes are introduced. Original opt-in verification and fresh pre-send validation remain intact.

Validation: local mocked WeChat integration passed follow/unfollow/error/cache states, missing identity, member/staff scope restrictions, render checks and unchanged reminder preference. Existing notification integration checks also passed. No real messages sent. JavaScript syntax checked. Deployment uses the existing domestic sync script and full composer checks.

Deployment completed: `/srv/sockspecs-cn/releases/20261029T084230113137Z`; previous release `20261029T082642178886Z`. Full deployment checks passed.

## Admin rendering correction

A live supplier edit request failed because the `sscn_supplier_admin_follow_status` action registered a two-argument callback with WordPress's default one accepted argument. Fixed registration to explicitly accept two arguments. Expanded the real-WordPress supplier-picker regression test to render the entire supplier meta box via its nested action, for both linked and empty membership. Both pass; previous focused status-function tests did not cover this hook dispatch. No data migration or change to memberships is involved.

Fix release: `/srv/sockspecs-cn/releases/20261029T104515871376Z`. Full checks passed. Read-only production WP rendering verified both saved supplier forms reach their final controls without fatal errors.

## Standalone workbench assets correction

The standalone supplier document bypassed wp_head/wp_footer, so the queued follow-status JavaScript was never output. The page's generic button CSS could still make its hidden button visible, but it had no click handler. Enabling reminders separately performed a server query, explaining the apparent dependency.

Extracted portal_document() for full-document testing. It now prints only the dedicated QR stylesheet in the head and queued status script after the controls; it does not load unrelated storefront scripts. Mocked integration checks assert asset presence/order. Actual local browser click changed unknown to following while reminder consent stayed off. Temporary fake WeChat config, local-only mock and fixture relation were removed/restored. Full sync checks passed. Release 20261029T110854154000Z. Live read-only document rendering also verifies assets and control. No real notifications sent.

## Compact workbench layout

Moved the follow QR, status refresh and reminder preferences to the dedicated top-navigation “微信通知设置” view. Daily order lists/details show only a compact setup link when reminder consent is off or the cached state explicitly says unlinked/not following. Cache expiry alone does not bring the setup panel back. No provider calls are made by ordinary page rendering. Preference POST returns to settings; login routing preserves the settings destination.

Order details now end with a prominent “返回供货单列表” link, preserving supplier and list page. Order links and action forms retain that page context. Access checks remain unchanged.

Validation: mocked WordPress integration covers configured/unconfigured daily views, complete settings document assets and order-detail return context. Existing deployment checks passed. Read-only production rendering verifies the compact daily view, settings controls/script and supplier/page-preserving return URL. An initial verification assertion used the wrong asset filename; corrected to official-follow-status.js and passed. No real notification was sent or consent changed. Release: 20261029T111458984604Z; rollback: 20261029T110854154000Z.
