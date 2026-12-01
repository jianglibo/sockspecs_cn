# Recent payment cross-page synchronization — 2026-10-29

Problem confirmed from operator screenshot and request logs: WAP order #232 receipt loaded, ordinary empty checkout was then requested and redirected to cart. The payment callback succeeded, but the already-rendered cart reminder retained its previous unpaid state. Historical unpaid orders are normal and must not trigger global scanning.

## Implementation

Only successful initiation via domestic Gateway::process_payment creates a random temporary marker. A private transient associates that marker with the exact order, user and hashed WP login session (or guest WooCommerce session), for 15 minutes. A readable secure same-site cookie signals that synchronization is needed; it contains no order key and alone cannot authorize access. New attempts supersede this browser's previous marker. No customer/order meta is scanned.

A shared frontend module loads on storefront pages and makes no request without the marker. It checks on page opening/resume and every 8 seconds while visible, sharing one in-flight request. Each request has a 12-second timeout. The existing server reconciliation lock and 5-second provider-query throttle apply. Paid database state returns immediately without contacting the provider. Closed/expired/inaccessible attempts stop; logout/session switch cannot expose another customer's order. Nonces and POST-only requests protect the endpoint. HTTP 403 stops the stale page without deleting another session's cookie.

The existing receipt owns its normal polling/navigation. Its success path opportunistically acknowledges the marker, without waiting or delaying successful navigation. On an already-paid order detail/result page the global module consumes the marker without refreshing again. On a stale page, confirmation + acknowledgement clear the marker and reload that same page once. This deliberately uses the existing server-rendered order/header/cart UI rather than separately rewriting counts. A short session-scoped notice displays the confirmed order number after refresh. A cross-tab completion signal refreshes other observed stale tabs without making payment requests. All text uses textContent. Marker acknowledgement cannot change payment state.

Unknown/pending results never claim payment failure or invoke payment again. A small status panel supplies a manual query fallback; it only exists during a recent attempt. Provider notification alone does not delete the marker: the browser must first learn the result. Cookies expire naturally at 15 minutes and expired markers cannot query. No payment settings, prices, stock, routes or international code changed.

## Validation

Local integration `tests/payment-sync.php`: no marker for ordinary pending orders; same-browser retrieval; pending acknowledgement rejected; different customer and same-customer different-session rejection; delayed paid-state confirmation retained until acknowledgement; expiry; new attempt supersession; cancellation; isolated guest sessions. Fixtures removed; no actual payment/mail/SMS.

Offline JavaScript `tests/payment-sync-js.js`: no flag/no polling; receipt flow not duplicated; callback after cart render → acknowledgement → one reload; hidden pause/resume; unknown retry; expired/closed stop; 403 session isolation; new attempt not cleared by stale response; paid result and receipt acknowledgment. Included in composer tests. Existing receipt status tests retained.

Real mobile app launch and live payment remain operator-tested. Compensation applies to newly initiated payments after deployment; existing old orders are not retroactively marked.

## Deployment transport

Full `sync-code.py --apply` checks passed twice, but both whole-archive SFTP and bounded SCP stalled on the link before activation. The current release remained unchanged. To avoid retransmitting 20 MB of unchanged assets, read its file hashes, built a 62,878-byte delta from the exact tested archive `sockspecs-cn-20261029T015225642243Z.tar.gz`, and reconstructed a temporary full release on the server. Every file is verified against the tested archive's SHA-256 manifest before the unchanged `remote-site.py sync` performs the normal atomic activation/rollback. No active files are overwritten in place. Only six runtime files differ.

Activated `/srv/sockspecs-cn/releases/20261029T015820730355Z`; rollback release retained at `/srv/sockspecs-cn/releases/20261029T003838855691Z`. Public home and cart HTTP 200 with the global module present; new sync/status assets HTTP 200 and expected content; invalid AJAX authorization returns 403. Existing site mode preserved. Real mobile payment not performed by the agent.
