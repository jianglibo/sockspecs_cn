# Payment notification investigation — 2026-10-28

Domestic store only. Read-only live audit identified desktop order 224 (page) and mobile order 226 (wap). Both are now processing/paid. Their recorded payment confirmation times match last provider-query times: 15:56:04 and 20:15:02 Asia/Shanghai. These are store confirmation times, not necessarily the original payment times.

Root POST HTTP 400 entries coincide to the second with notification-rejected application entries, including 15:55:51 and 20:07:48. Prior logs omitted gateway, order and exception reason, so the historical records cannot conclusively be assigned to a particular signed notification or explain rejection.

Added fixed diagnostic reason codes, gateway, processing stage, exception class and code basename/line. No request payload, signature, payer identity, credentials, raw exception message or trace is logged. Successful notifications also receive an accepted event. Split application mismatch, missing signature fields and invalid signature into separate errors; all validation remains mandatory.

Validation: existing provider signature/tampering/amount tests and new diagnostic redaction test. Deployment script runs full composer check before sync. This diagnostic deployment does not fix the unknown notification cause or browser refresh behavior. Real callback observation remains required; use existing provider retries where possible. Do not ask the customer to repay an already-paid order.

## Live test order 227 and browser recovery

The operator paid order 227. Notification at 12:59:24 UTC reached verification and failed signature verification. A signed provider query independently confirmed the expected trade and amount; scheduled reconciliation subsequently marked it paid at 13:05:02 UTC. No manual paid status was written.

Retry at 13:02:49 UTC established that URL-decoded raw POST fields exactly match wp_unslash($_POST); raw verification also fails. Retry at 13:13:41 UTC showed valid base64, a 256-byte signature, no empty fields, and failure with both SDK and independent sorted-field verification (including diagnostic alternatives). Thus WordPress escaping and an empty-field discrepancy do not explain this event. Further diagnostics retain booleans/field names only, never field values, signatures or payloads, and never grant payment acceptance.

Separately fixed receipt-page status recovery: visibility/pageshow/focus/online trigger a single in-flight server query, hidden pages pause timers, stalled requests abort, and payment is checked before submitting the same signed payment form again. Failed/throttled server queries are treated as unknown, not unpaid. Query debounce is 5 seconds; foreground timer 8 seconds. Existing merchant trade numbers remain unchanged. Both scripts have cache-busting versions.

Validation: full composer check during deployment; Node tests for page recovery, unknown status and pre-submit gate; isolated mobile-viewport browser fixture verified focus-to-paid navigation and no form submission when status query fails. These are simulated browser/provider tests, not a claim of a real Android Alipay retest. Notification root cause remains open until a real signature is successfully verified.

## Root cause confirmed and fixed

The 13:24:08 UTC retry proved the configured RSA key can decode the signature's SHA-256 DigestInfo. Independent verification succeeds when and only when the extra `wc-api` field is omitted. The raw POST carries this merchant-routing parameter even though it is not part of Alipay's signed business notification. The earlier diagnostic field-name allowlist excluded its hyphen, but the omission test explicitly identified it.

The verifier now removes only `wc-api=sscn_alipay`; any different routing value is rejected. All other fields remain covered by signature verification and existing app/order/amount checks. New requests use `https://sockspecs.cn/wc-api/sscn_alipay/`; the exact nginx route is deployed with configuration validation and rollback, preserving other routes. Historical query-string callbacks remain supported. Exploratory signature diagnostics were removed; fixed safe reason codes and accepted-order IDs remain.

Regression tests cover legacy unsigned routing, unexpected unsigned fields, changed route values and amount tampering. Full composer checks passed. Local WooCommerce integration confirmed payment completion and stock reduction happen once under repeated confirmations; conflicting transactions are rejected and fixtures removed. Live order 227 status AJAX returns HTTP 200 / success / paid. New and legacy callback routes correctly reject GET with 405; homepage returns 200.

Release: 20261028T132721536471Z. Browser resume/query improvements were deployed earlier in this investigation and are included in this release. Awaiting a genuine post-fix provider retry to confirm live acknowledgement.

Live verification completed: at 13:33:42 UTC, Alipay's genuine retry for order 226 passed signature and order checks. Application log: Payment notification accepted, method sscn_alipay, outcome paid, order_id 226. Existing paid order was handled idempotently. This validates the historical callback fix on real provider traffic; the new path is routed and covered by signed-fixture tests. A new physical-phone payment after the browser changes has not been performed by the agent.
