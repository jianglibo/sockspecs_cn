# Fixed supplier workspace URL — 2026-10-28

Operator approved `https://sockspecs.cn/supplier` as the fixed, parameter-free SMS
entry. The URL selects a page only: supplier IDs and order ownership continue to
be authorized against the authenticated user's enabled supplier bindings.

- All generated links/forms/invitations now use `/supplier`.
- Unauthenticated visits redirect to the ordinary account page (SMS, WeChat, email).
  A browser-bound server-side return destination expires after 30 minutes and
  survives OTP UI state resets. Successful login returns to the original workspace
  destination, preserving valid invitation and order selectors.
- Legacy `?sscn_supplier=1` GET links redirect to the new entry. Only known numeric
  navigation selectors and a valid-format invitation token are preserved. Other
  query fields cannot supply a return destination or grant access.
- Unbound users see the existing no-supplier message. Suppliers still cannot read
  or update another supplier's parcels. Explicit invitation acceptance remains
  separately protected by its single-use token and form nonce.
- Account and workspace responses are private/no-store; portal remains noindex.
- No WordPress permalink settings, nginx, payment, SMS credentials or supplier
  memberships changed. The existing nginx fallback already routes the new path.

Validation: supplier-portal and account-auth local integration suites; additional
`tests/supplier-route-http.py` uses disposable local users and a real HTTP login
against localhost to verify guest redirect, native login return, legacy redirect,
and rejection of an unbound user even with a supplier query selector. Fixtures
are deleted afterward. No real SMS or email sent. Existing deployment script runs
Composer checks before syncing domestic custom code.

Suggested fixed-content SMS (signature automatically supplied by provider):

您有新的供货订单，请登录索克派供货工作台查看并处理：https://sockspecs.cn/supplier

After template approval, set the supplier_sms template ID and `template_params: []`
for a no-variable template. Do not reuse the login_sms OTP template or send pending
notifications merely to verify this route change.

Deployed release: `20261028T040729987165Z`; rollback:
`20261028T033840425457Z`. Public HTTP checks confirmed `/supplier` sends guests to
account login, preserving the return hint and SMS/WeChat options; the old query
entry redirects to `/supplier`. Both redirects send private/no-store headers.
Production supplier SMS remains unconfigured; login OTP remains enabled.
