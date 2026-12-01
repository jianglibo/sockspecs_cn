# Domestic supplier fulfillment — 2026-10-25

Domestic only. One supplier per product, one parcel per supplier per paid order.
International commerce, prices, minimum pairs, payments, stock, DNS and existing
visibility are unchanged. Ordinary WP/WooCommerce customer accounts are linked to
private supplier records; no staff capability or admin access is granted.

## Operator workflow

- WooCommerce → 供应商（私有） → edit existing supplier → 供货工作台.
- Enable access, set notification phone, and associate existing user IDs or generate
  a 48-hour, single-use invitation. Send the invitation to the supplier yourself.
- The invited person signs in, then explicitly confirms the binding. One supplier
  can have several accounts. Removing an ID or disabling access revokes access.
- Workbench: `https://sockspecs.cn/?sscn_supplier=1`; account dashboard also links
  it for authorized people. It is private, no-cache, noindex and not in public nav.
- WooCommerce → 供应商供货单 is the staff index. Order editor links to the same
  workbench, and the existing order print view includes parcel summaries.
- Supplier sees only assigned goods, original models, specifications, quantities,
  thumbnail, delivery address/phone and customer note; no retail totals, unrelated
  goods, customer email, payment details or other supplier identity.
- Accept → ship all listed items with carrier/tracking, or report shortage. No
  supplier substitutions, refunds, inventory changes or partial shipments.
- A shipment adds a native customer order note/email and updates order detail.
  It does not mark the whole order completed or unlock completion-based rewards.

## Orders and safety

`enable-supplier-portal.php` records an idempotent activation timestamp. Only
orders created after that timestamp and paid in CNY are automatically allocated.
Existing orders are not backfilled. Line-level supplier/original model snapshots
are taken on checkout/new line creation; later product edits do not reassign them.
One order metadata document stores parcels and audit events, with a separate
supplier index queried through WC order APIs (HPOS supported). Advisory locks,
per-parcel revisions and idempotent creation prevent duplicate allocation and
stale/concurrent supplier updates. Order core tables are never written directly.

Missing supplier mappings suspend all fulfillment for that order. Address,
quantity, SKU attributes or refunded quantity changes also suspend further supplier
actions. Staff can rebuild only while all supplier parcels are still pending;
the previous document is archived privately. Already accepted/shipped exceptions
need coordination; this version intentionally does not silently regenerate them.
Cancellation/refund stops access to delivery details and blocks shipping actions.
Known limitation: carrier/tracking corrections after dispatch require staff support;
there is no automated tracking API or supplier settlement/accounting in this version.

Multi-supplier checkout shows the planned parcel count; single-supplier checkout
has no split notice. Paid order details and email show each parcel's goods and
progress. The package count is not a new shipping charge.

## WeChat

Uses the existing same-site OAuth login URL and callback, preserving the website
QR and official-account flows, their independent identities and activation gates.
It does not turn on WeChat before domain/provider authorization. Until ready,
ordinary linked-account login works. Login alone never grants supplier access.

## SMS configuration

At the operator’s explicit instruction, Aliyun access credentials and the signature
were copied read-only from bb deployment configuration to domestic private
configuration. The source project was not modified. No existing bb template was
reused; the new supply-notification template is pending and SMS remains disabled.
A mode-0600 local staging file is ignored under `.local/private/`.
The adapter supports Aliyun SendSms. Private file already used by the commerce
plugin: `/etc/sockspecs-cn/commerce/config.json`, optional `supplier_sms` section:

```json
{
  "supplier_sms": {
    "enabled": false,
    "provider": "aliyun",
    "access_key_id": "SET_PRIVATELY",
    "access_key_secret": "SET_PRIVATELY",
    "sign_name": "APPROVED_SIGNATURE",
    "template_code": "APPROVED_NEW_SUPPLY_ORDER_TEMPLATE",
    "template_params": {"order": "{order}"}
  }
}
```

Use a provider-approved notification template, not a login verification-code
message. Variables must match the approved template; `{order}` expands to the
supply reference. No customer names/addresses are sent. Fixed workbench URL can
be included in the approved template. Provider acceptance is labeled 平台已接受,
not delivered. Worker runs asynchronously with WP cron. Missing settings/phone or
disabled supplier yields 待配置. Explicit failures can be retried by staff (max 3,
60-second minimum interval); timeouts/crashes with an ambiguous outcome are not
automatically retried. Consult provider records before further action. Local
runtime never sends SMS. No live SMS/provider delivery test was performed.

References: [SendSms official API](https://api.aliyun.com/document/Dysmsapi/2017-05-25/SendSms),
[RPC signature method](https://www.alibabacloud.com/help/en/sms/signature-method).

## Validation and rollout

- `composer check` (PHP syntax, standards, isolated bootstrap/provider/JS checks).
- `bash tools/wp.sh --user=sockspecs_cn eval-file tests/supplier-portal.php`:
  local real-WC fixtures for unpaid/paid/old orders, idempotence, supplier snapshot,
  access isolation, scoped HPOS query, stale writes, partial/all shipment, shortages,
  changed address/cancelled orders, staff rebuild, one/multiple parcel output,
  disabled/expired/replayed invitations, no configured SMS and unchanged totals.
- Browser local ordinary supplier login, assigned-order display, accept and ship;
  fictional fixtures only, local email blocked. Delete fixtures after checks.
- Existing deployment: `python3 tools/deploy/sync-code.py --apply`.
- Then staff CLI `eval-file tools/deploy/enable-supplier-portal.php`, and read-only
  `verify-supplier-portal.php`. Take a database backup before activation.
- Rollback code to previous release; remove `sscn_supply_since` to stop generation.
  Preserve existing supply metadata/audit records; do not delete live orders.

### Deployment outcome

- Final code release: `/srv/sockspecs-cn/releases/20261025T080440186003Z`.
- Pre-feature rollback release: `/srv/sockspecs-cn/releases/20261024T235939352724Z`.
- Pre-activation DB backup: `/var/backups/sockspecs-cn/supplier-portal-20261025T080508Z/database.sql.gz`.
- Activation timestamp: `1792915510` (2026-10-25 UTC).
- Live workbench renders the login page; WeChat remains disabled under the existing
  platform authorization gate. No live supplier accounts were granted access.
- Thirty local integration checks passed; browser sign-in, acceptance and shipment
  succeeded. The temporary customer, supplier, product and order were deleted.
- Live catalog/settings checksum matched before/after code deployment (prices,
  stock, visibility and domestic payment options preserved).
- Audit found existing missing supplier links for 364 and X109. The guarded local
  source `tools/deploy/repair-supplier-links-20261025.php` was tested locally then
  applied through native product metadata on the server; IDs 55/26 now point to
  the established Mingjun supplier 89 (code 001). Old metadata values are recorded
  in `sscn_supplier_link_repair_20261025`, and DB backup precedes the repair.
- SMS credentials/signature are staged privately and installed independently;
  template code is blank and sending disabled. No SMS or live order was sent.
