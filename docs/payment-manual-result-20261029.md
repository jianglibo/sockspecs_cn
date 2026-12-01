# Manual payment result query — 2026-10-29

Added a centered result panel to the validated domestic order receipt, with a visible JavaScript-enabled 查询支付结果 button, accessible progress/result text, and a no-script refresh link. Return-to-orders wording no longer assumes the customer has not paid.

The button calls the existing authenticated/order-key-checked server status endpoint; the endpoint reconciles with the payment provider. It does not submit a payment form or create a new attempt/order. Automatic visibility/focus/pageshow/online checks and bounded periodic polling remain. Manual query cancels pending automatic cashier handoff, including a handoff waiting on an in-flight check. Explicit continue-payment still performs the existing server preflight.

Button disables during a query; concurrent requests share one promise. Pending/failed queries never claim failure of payment or trigger payment again. Confirmed paid state redirects to the server-provided same-origin order URL. Asset versions bumped.

Validation: payment status JavaScript tests cover manual click, concurrent requests, pending/unknown recovery, retry, success and redirect; handoff tests cover cancellation before and during automatic handoff and explicit later continue. Existing deployment checks run before sync. Real device payment remains for the operator to test across browsers.

Deployed release `/srv/sockspecs-cn/releases/20261029T003838855691Z`. Full deployment checks passed. Public HTTP confirmed updated status.js, payment-ui.js and payment-ui.css (200 with expected panel/query code), and homepage 200. No real payment executed. Existing open payment pages need one refresh to load the newly versioned scripts.
