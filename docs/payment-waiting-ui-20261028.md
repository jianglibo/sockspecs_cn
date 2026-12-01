# Payment handoff screen — 2026-10-28

Domestic-only UI repair, authorized by the operator. A validated `order-pay` receipt now uses a focused card showing order number, pair count, amount and payment method. Site navigation, account/cart links, generic checkout title, login promotion and returns promotion are omitted on this receipt only; order/payment selection and ordinary checkout retain their existing UI. An explicit “稍后付款，返回我的订单” exit and customer support remain available.

Alipay SDK signed fields and form action are unchanged. A guarded adapter replaces the SDK's immediate inline submission and hidden button with a visible manual submit. The handoff script waits 150ms for painting, submits once, suppresses repeated submissions while waiting, and restores a retry after ten seconds or a client-side launch error. The retry reuses the signed request/order. Returning from the browser back-forward cache does not automatically relaunch. No client-side event marks an order paid; existing verified server reconciliation remains authoritative.

WeChat Native retains a visible QR code and waiting-for-payment message. H5 receives the handoff/manual-link behavior; JSAPI retains its interactive button. Existing provider permissions stay unchanged; no mobile modes were enabled as part of this UI work.

## Validation

- Offline SDK-generated form test: signed hidden fields byte-identical, manual button present, immediate script removed, unexpected SDK markup rejected.
- JavaScript tests: automatic submit only once, duplicate prevention, slow response/manual retry, client-side failure, bfcache return, H5 link and QR exclusion.
- Local WooCommerce receipt browser tests using two temporary pending orders and a LOCAL-only mock gateway action (no external requests): 390px screen has no horizontal overflow; expected card and spinner; ten-second fallback and same-form retry; QR remains visible; invalid key shows no card/form and retains ordinary navigation.
- Local fixture orders and mock hook removed after tests. No live customer/order/payment mutation and no real charge performed.
- Composer checks run before deployment; release result recorded below.

## Deployment

- Published release `20261028T084416003578Z`, rollback `20261028T081543065195Z`.
- Full deployment Composer checks passed, including both new payment UI tests.
- Seven changed payment/template/style files match local SHA-256 hashes on claw-host. Assets, account and checkout return HTTP 200.
- Live browser smoke: ordinary account navigation unaffected; invalid order/key yields no cashier form or payment card; no page JS errors.
- Coming-soon remains `no`; existing Alipay/WeChat gateway enabled settings remain `yes`. No provider mode/credential settings changed. Real provider handoff/payment was not performed in production; browser behavior was verified with local mock requests and signed-form adapter tests.
