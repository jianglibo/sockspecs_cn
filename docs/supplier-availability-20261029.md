# Supplier availability — 2026-10-29

Domestic only. Supplier workbench now has 商品供货 and 缺货列表. Search by
product title or original supplier model, pause one exact variation or pause a
whole product (explicit confirmation); restore separately. Order details also
expose each current owned item's availability action. GET is read-only; mutation
uses authenticated POST, nonce, current supplier ownership and revision checks.
Supplier reassignment or staff unlinking immediately removes mutation rights.

Availability is a supplier-bound parent metadata overlay, not a second stock
quantity. `_sscn_supplier_availability` contains revision and explicit paused IDs;
`_sscn_supplier_shortage` indexes the owning supplier; append-only
`_sscn_supplier_availability_event` stores actor/time/target/action. Ten most recent
current-supplier events display in the workbench. Restoring a parent does not
clear separately paused variations; restoring a child cannot override its parent.
No recorded stock quantity, price, publication status or existing order changes.
Missing/discontinued supplier links do not transfer old pauses to a new supplier.

Woo stock/purchasability/variation-active filters enforce the overlay, including
SelectionCart quotes and saved drafts. Add-to-cart and classic/Store API checkout
checks reject paused lines already in a cart. No automatic refund or cancellation,
and no SMS/WeChat is sent by availability changes. This is not upstream stock
synchronization: suppliers must report and restore availability themselves.

Validation: local Woo fixtures in tests/supplier-availability.php cover variations,
parent/child precedence, stale revisions, ownership/reassignment/revocation,
existing cart/Store API validation, immutable counted stock, search, audit and
full portal rendering. Supplier finance and portal regressions and composer check
pass. Browser locally exercised pause → shortage list → resume with disposable
fixtures; no production product was paused as a test. Actual WeChat device UI
remains for operator testing.
