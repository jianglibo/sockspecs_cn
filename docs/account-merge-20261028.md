# Domestic login landing and staff account merge — 2026-10-28

Authorized: normal customers start shopping immediately after login. Binding is
optional account maintenance; staff can handle verified duplicate accounts.

## Customer flow

- Password, SMS/email OTP, new phone accounts and guest WeChat logins default to
  the published `catalog` page (native shop fallback). Explicit checkout logins
  keep checkout; a browser-bound `/supplier` return takes precedence.
- Completed email registration/password setup follows the same destination when
  it signs the user in. Ordinary account visits remain available.
- `我的账户 → 登录与绑定` is a separate private WooCommerce endpoint. No binding
  panel on the dashboard. The optional existing-account link on new-phone signup
  is collapsed. Binding changes still require verified identity/recent proof.

## Staff merge

`用户 → 合并账户`, or the action next to an eligible user. Administrator capability
`manage_options` AND `edit_users` is required. Enter source (retired) and target
(retained) IDs, preview, verify both accounts belong to the same person and that
person authorized the merge, then confirm with nonce and unchanged preview digest.
There is no automatic merge by matching email, phone, name, or WeChat profile.

- Moves orders with WooCommerce CRUD, reviews, phone/WeChat identities, compatible
  supplier memberships and a single nonconflicting selection draft.
- Retains target password/email/profile; fills missing delivery fields. Transfers
  source email only if target has none. Other source email/password cease to log
  in. Login identities are not silently overwritten.
- Moves referral ledger ownership (not amounts), referral order ownership and
  first-order claim protection. Old signed referral links resolve to the retained
  account. Refund/reward reversals continue against the combined balance. Coupon
  user-ID usage counts transfer; historical billing emails and email-restricted
  feedback coupons keep their original restrictions.
- Source stays as a disabled account with timestamp, administrator, order IDs,
  pre-merge balance and preview fingerprint. Audit is visible on its user profile.
  Both accounts' sessions are revoked, with empty Woo sessions discarded.
- Authenticated customer requests serialize per user with merges. Identity,
  selection and referral locks protect writes. One InnoDB transaction covers the
  merge; rollback invalidates touched WP/Woo caches. No merge email/SMS is sent.

Blocked pending manual resolution: privileged/unverified/retired accounts,
unfinished orders, reserved referral balances, cross-referrals between the two
accounts, two distinct first-order reward claims, conflicting phone/WeChat,
different supplier sets, nonempty carts or two nonempty drafts, saved payment
authorizations, digital-download entitlements, nontransactional tables. This is a
staff repair tool for rare cases, not a bulk customer import/consolidation tool.

## Validation

Local fixtures only (emails and network intercepted):
- `tests/account-merge.php`: permissions, conflict/active-order/cart/stale-preview
  rejection, rollback including order/credit/identity/review/supplier ownership,
  session invalidation, repeated-call rejection, email transfer, referral codes,
  first-order eligibility, coupon usage, and post-merge refund reversals.
- `tests/account-landing-http.py`: actual password login to catalog, dashboard
  without binding form, separate binding endpoint, ordinary-user admin denial.
- `tests/supplier-route-http.py`: actual supplier password login return, legacy
  redirect, private caching, unbound supplier-ID spoof denial.
- Existing account-auth, registration, 71 referral lifecycle/concurrency and
  selection integration checks passed. `composer check` is run by deployment.

No real account merged; no live SMS/email/OAuth exchange or live checkout performed.
SMS delivery remains the operator's elected manual test. International site untouched.

Deployed release `20261028T042643758919Z` with the existing sync script; previous
release `20261028T040729987165Z` remains available for rollback. Production confirms
catalog `/?page_id=12`, binding endpoint `/?page_id=8&sscn-bindings=1`, no dashboard
binding hook, merge module loaded, live visibility unchanged. Home, account,
catalog and cookie-preserving supplier guest entry returned HTTP 200 normally.
