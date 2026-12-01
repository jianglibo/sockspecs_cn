# Supplier current account — 2026-10-30 (China time)

Domestic only. Replaces per-parcel “mark the entire difference settled” with a
supplier-wide append-only CNY ledger. Admin: WooCommerce → 供应商往来账;
supplier editor links directly there. Supplier workbench: 供货对账 (old
`view=settlements` URL retained). No payment API is called.

## Entries and balances

- Supplier confirms shipment; administrator completes agreed unit prices/freight,
  reviews actual fulfillment and confirms the cost. Only then is a charge posted.
- Subsequent per-order corrections require reconfirmation and post only the delta
  from all previously booked charges for that order/supplier. Unconfirmed edits
  do not silently rewrite past balances. Parent order changes flag review.
- Admin payments/prepayments and returned funds have amount, actual date, channel,
  optional transaction reference, receipt and note. Standalone signed expense
  adjustments require a reason. Return processing itself remains separate.
- Positive journal balance = payable; negative = prepaid credit. Nothing is allocated
  artificially to individual orders. The old per-order settlement action rejects
  submissions, including forms left open before upgrade.
- Dates filter accounting dates (charge confirmation date / actual cash date),
  inclusive of both boundaries. Opening balance carries earlier entries. Current
  balance is separately labeled. Pending supply costs are shown separately and
  are not assumed to be zero.
- Manual entries are corrected by a dated reversal plus a new entry; originals
  remain. Each entry retains actor and creation timestamp. Confirmed supply charge
  snapshots include items, quantities, prices, freight and adjustments.

## Storage and protection

New `{$wpdb->prefix}sscn_supplier_ledger` InnoDB table; amounts integer fen.
Unique submission source keys and unique reversal references prevent duplicate
posting. Supplier finance confirmations hold the order lock and transactionally
save journal and Woo metadata; ledger mutations serialize under a ledger lock.
Duplicate active transaction references (same channel) or identical receipts
are rejected across suppliers; reversed records allow corrected re-entry.
Statement aggregates and row IDs share a snapshot boundary; CSV export holds the
ledger lock for a consistent export and escapes spreadsheet formula prefixes.

Receipts: JPEG/PNG/WebP/PDF, <=3 MiB, validated MIME/image headers. Encoded receipt
bytes are stored privately in the ledger table (included in database backups),
not WordPress media/URLs or public filesystem. Ordinary ledger queries do not
select receipt data. Downloads require current account→supplier permission and
nonce, return attachment/no-store/nosniff/sandbox headers. Revocation is checked
on every request. No public REST/CPT endpoint exposes ledger records.

## Upgrade and rollback

Predeployment read-only audit found no legacy confirmed or paid financial records
on production. No real opening balance, payment, supplier cost or shipment is
invented. Existing unconfirmed parcels remain available for manual completion.
If legacy payment data is restored later, the UI flags it as incomplete pending
explicit reconciliation; it is not silently treated as migrated money.
Code rollback does not remove the new table; do not revert to old per-order
settlement workflows after registering real ledger entries without reconciliation.

## Validation

- tests/supplier-ledger.php: prepay 1000 → cost300 → credit700 → cost900 → payable200;
  dates/opening balance; duplicate receipts/references/submissions; reversals;
  returned funds; transaction rollback; supplier/admin isolation and revocation.
- tests/supplier-ledger-http.py: real multipart upload and download through local
  HTTP endpoints; nonce/role checks; repeat submit; anonymous/other supplier denial.
- tests/supplier-finance.php updated to test shipment-first posting and delta
  reconfirmation; original snapshot/fulfillment tests retained.
- supplier-portal.php, supplier-availability.php and composer check run before sync.
- Browser inspected local admin entry form and supplier account with disposable
  demonstration records. No real money transferred, no SMS sent; real WeChat
  browser ergonomics remain for the operator to try.

## Deployment

Deployed domestic custom-code release `20261029T234200030877Z` using the existing
sync-code script. Rollback code release: `20261029T131928977431Z`.
Post-deployment read-only checks passed: schema version 1, InnoDB table, zero
financial entries, admin account page and supplier statement render, private
receipt handler loaded. Public homepage HTTP 200; anonymous supplier access
redirects (302). No real payments, opening balance or supply costs were entered.
