# Account dropdown and unpaid-order reminders — 2026-10-28

Domestic-only change approved by the operator. Header account/sign-in state/logout
is replaced by a click/tap native details dropdown; cart remains independent.
Signed-out visitors keep 登录 / 注册. Menu includes orders, pending count/link,
identity bindings, addresses, account details, logout, and supplier workspace for
accounts authorized for suppliers. Outside click/Escape close the dropdown;
Escape returns focus to its summary. No JavaScript is needed to open the menu.

Order discovery uses WooCommerce order objects for the current numeric customer
ID only, pending/failed statuses plus needs_payment(). Cancelled, paid, zero-total,
checkout drafts and other customers' orders are excluded. Account dashboard and
classic/Blocks carts show the most recent payable order with total, Continue
payment and View order. Multiple orders link to a filtered native orders table;
filter preserves pagination and has an explicit All orders link. No order data
is stored in shared transients or cart-fragment caches.

Native payment returns show an unpaid card for pending orders, instead of generic
received-order copy; failed orders retain native retry actions with clear unpaid
copy. Guest cards require a matching native order key and guest order; registered
orders require the matching signed-in customer. Existing native return/pay-page
access checks remain. Returning through browser back/forward cache reloads status.
No payment status, gateway transaction creation/retry rules or stock changes.

Validation:
- tests/pending-orders.php: own pending/failed orders, other user isolation,
  cancelled/completed/zero/draft exclusions, guest order key checks, native return
  rendering, filtered orders/empty list, and removal after cancellation. Fixtures
  removed; no provider calls or real mail/SMS.
- Actual local browser, 390x844 and 1280x900: dropdown fits, opens on click, Escape
  returns focus, outside click closes; account dashboard, filtered native orders,
  empty Blocks cart (exactly one reminder), unpaid return page and native pay links.
- Existing deployment script runs composer check before synchronizing custom code.

Released `20261028T074935490512Z`, rollback `20261028T054304537195Z`.
Composer check passed. Remote files match tested local hashes. Public account
and cart return 200 with current assets and no guest order information; live mode
preserved. Browser fixture orders/customer removed; cancelled-state browser
reload confirmed both badge and reminder disappear.
