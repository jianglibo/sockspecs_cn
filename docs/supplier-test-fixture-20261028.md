# Disposable supplier workflow fixture — 2026-10-28

The operator requested one simulated supplier and product to test the domestic
order-to-supplier flow without a separate testing subsystem. The recipient was
provided in chat; it is supplied at runtime, not stored in this document/script.

`tools/deploy/create-supplier-test.php` creates/reuses the option
`sscn_supplier_test_20261028`. It creates a private enabled `pc_supplier` and a
published, catalog-hidden, password-protected simple physical WooCommerce product
priced at CNY 0.01. Both are plainly labeled as simulation. Product stock starts
at 20 once, with no backorders and one per order. Rerunning never resets stock or
supplier membership. It neither creates orders nor sends messages.

This tests normal checkout/payment and supplier allocation/notification, not the
four-pair mixed-variation selector. It deliberately uses the existing simple
product form to avoid changing production selection rules. It ships no goods.
Real payment remains real, including its order/payment history. Keep other goods
and coupons out of the test cart when testing payment of CNY 0.01.

The administrator generates a native 48-hour single-use invitation for a normal
customer account. The invitation must be claimed before testing the supplier
workspace. After the operator pays, the existing paid-order hooks create the
supplier parcel and queue the existing SMS template. No SMS is sent just by
creating the records or invitation. Local execution blocks all mail/network.

Validation: local HTTP password unlock, native add-to-cart, catalog exclusion;
local paid-order simulation creates the expected single supplier parcel, normal
supplier account can accept and ship but cannot access supplier 89, and shipping
does not complete the customer order automatically. No live payment or SMS was
performed by the agent.

Cleanup: set the test product to draft and disable the simulated supplier in its
existing edit screen, then revoke its account membership and invitation. Preserve
any actual paid/refunded orders as financial records. Neither real supplier 89 nor
international store records are changed.

Deployment completed with composer check passing:
`20261028T044347039013Z` (previous `20261028T042643758919Z`).
Production supplier ID 222, product ID 223 (`/?product=supplier-flow-test`).
Verified native password form and unlock/purchase form over public HTTPS, and
absence from homepage, catalog and product search. Supplier enabled, authorized
recipient and approved SMS configuration verified. Original supplier 89 remains
disabled. Coming-soon setting remains `no`. Generated the existing 48-hour
single-use invitation and supplied it to the operator; no account was bound.
Product password and invitation token are not kept in this document.
