# Domestic supplier procurement and reconciliation — 2026-10-29

## Operator workflow

- Product edit → **约定采购价（仅后台）**: CNY per pair default and optional variation overrides. Blank variant inherits default; all blank means unknown. Prices are bound to the selected private supplier ID. Change supplier, save/reload, then enter the new agreement. Existing 1688 reference prices are not imported as agreed prices.
- Private supplier edit → **供货运费约定**: free-freight threshold, below-threshold flat fee, excluded provinces requiring manual quotation, and agreement note. Both monetary fields blank means unknown; a zero threshold means free shipping. Calculation uses this supplier's procurement subtotal, not customer retail totals. Unsupported/missing destination and excluded province freight remain unknown.
- WooCommerce → **供应商供货单** → **核对结算／导出明细** opens scoped supplier/date reconciliation. Order detail **管理员核对与结算** allows explicit missing-price completion, append-only adjustments, confirmation and manual settlement entry (actual date + reference/note). No transfers occur. No agreement or historical financial data was seeded on production.

## Records and boundaries

New paid-order allocations snapshot per-line unit costs and freight agreement under the existing private order supplier metadata. Integer fen arithmetic; zero and unknown distinct. Prices/terms changed later do not update existing allocations. Historical parcels without financial snapshots display pending and require explicit entry with provenance; current prices are never silently backfilled. Audited financial records/replacements block allocation rebuild that would discard them (existing rebuild also refuses accepted parcels).

Original known prices and freight are immutable in the UI. Differences use signed adjustment entries with actor, timestamp and reason. Confirmation records a fingerprint of order contents/address/refunds/status and parcel fulfillment/replacements. Subsequent changes require review again. Settlement records contain signed difference, actual date and reference; already-settled entries remain when corrections reopen review. Supplier users cannot alter financial values, confirm or settle; admin requires manage_woocommerce + order edit permission. Shared per-order lock, revision check and CSRF nonce protect writes. No change to retail price, payment, inventory or customer refund execution.

Shipment remains the existing full-parcel workflow; shortages are reported, not silently substituted or partially dispatched. Changed/refunded orders still pause fulfillment for operator reconciliation. This version does not introduce automatic partial-cancellation reallocation or automatic supplier payouts. A financial confirmation is independent from permission to resume fulfillment.

## Workbench

Responsive line cards show original supplier model, specifications, quantity, purchase unit price and subtotal. Lists show count, payable summary and colour authorization. Detail has consent notice, expandable actual replacement form, address copy with long-press fallback, freight/settlement summary and return button. Supplier sees only its assigned parcels. Settings remain separate. Settlement list supports supplier and order-date range; admin CSV export capped at 2000 orders with formula escaping, BOM and distinct line/summary/adjustment/payment rows.

Replacement records are item-scoped, quantity-bounded, customer-consent checked and revisioned. Only colours may change; model/size/cuff/quantity are not editable. Actual shipped records feed the existing once-per-order ¥2 compensation summary/admin form. Draft replacement entries are not represented as shipped. Compensation never automatically deducts supplier balance or sends money. Existing customer consent and manual refund linking are retained.

Browser testing found an existing admin-only fatal in the official-account notification status callback (missing accepted_args=2). Fixed and added full administrator document/footer coverage.

## Validation

`tests/supplier-finance.php` runs on local domestic WooCommerce fixtures with external HTTP/email blocked and cleanup. Covers per-variant default/override, unknown prices, supplier binding, exact arithmetic, freight scope/exceptions, immutable historical snapshot, permissions, stale/duplicate settlement, post-settlement credit, fingerprint change, consent/quantity limits, shipped replacement compensation, legacy explicit completion, rebuild guard, scoped/date queries and complete supplier/admin document rendering. Existing supplier-portal, colour-substitution and official-account integration suites passed. Actual local browser saved a simulated replacement and verified monetary/administration controls and footer; no real supplier notification or payment was sent. Mobile-friendly layout is implemented; real WeChat device testing remains with the operator.

Deployment: release `20261029T120808931019Z`, rollback `20261029T112746120833Z`. Full sync checks passed. Browser fixture cleanup completed (raw stored title checked; display title includes WordPress's private prefix). Production read-only verification checks purchase/freight forms, full administrator order detail including footer, unchanged existing parcel state and settlement/export entry.
