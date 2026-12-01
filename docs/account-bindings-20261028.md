# Domestic phone login and account bindings — 2026-10-28

Operator approved mainland SMS login and linking phone/email/WeChat to the same
WordPress account, retaining mobile WeChat QR login. Only sockspecs.cn is changed.

## Behaviour

- My Account presents phone login first, WeChat QR, and an expandable email/password
  registration section. Email OTP is also available for existing accounts.
- A verified unregistered phone does not immediately create a duplicate account:
  choose Create Account, or verify the existing account's email/WeChat to link it.
- Account dashboard → 登录与绑定 shows masked identities, adding/replacing verified
  phone/email, binding/unbinding WeChat. Native email edits direct customers here.
- Linking preserves user ID, orders, referral balances and supplier membership.
  Existing accounts are never automatically merged. A phone already bound to an
  existing account cannot be silently replaced during the guest linking flow.
- A phone-only customer has no synthetic email. Checkout still uses the existing
  receipt/contact fields; these do not establish login identity. Email registration
  pending state is completed only by verified email OTP or native password setup.
- Changes require authentication within ten minutes via an existing phone, email,
  WeChat identity or password; new identities require their own verification.
  At least one currently usable login remains. Staff roles cannot use this flow.
- WeChat exact app/OpenID legacy bindings migrate lazily, with no cross-app guesses.
  Website QR remains available on mobile; disabled official-account OAuth falls
  back to website QR.

## Storage and safeguards

`wp_sscn_auth_identities` has unique provider/subject and user/provider indexes.
A database advisory lock serializes identity changes and quota/OTP consumption.
Six-digit random codes expire in five minutes, are HMAC hashed, browser/session/
identity-version bound, allow at most five guesses and cannot be replayed.
Unknown-phone proof lasts ten minutes. Resending replaces the active UI challenge.
Send limits: 60-second cooldown, target 5/hour and 10/day, IP 20/hour, site 200/day.
Password reauthentication is limited to ten attempts per IP/user per ten minutes.
Rate counters, OTPs and UI state expire. No OTP or recipient is logged. Provider
failure logs contain only a status code; uncertain deliveries are not auto-retried.
Account and OAuth routes set no-cache headers; POSTs require browser-bound CSRF.

## Private configuration

`/etc/sockspecs-cn/commerce/config.json` → `login_sms` (not supplier_sms):
`enabled`, `provider: aliyun`, `access_key_id`, `access_key_secret`, `sign_name`,
`template_code`. Credential material was copied read-only from the authorized
bb runtime `/d/apps/bbserver/app.env`; neither bb nor supplier notifications changed.
Existing sign and OTP template were checked through read-only Aliyun queries:
both approved; template accepts `${code}` and is not tied to another site's name.
Secrets remain outside Git and the web root, file root:sockspecs-cn 0640.

## Validation

- `tests/account-auth.php`: local WP integration tests with mocked delivery only:
  phone normalization, throttling, OTP expiry/attempts/replay/browser binding,
  explicit signup, pending email verification, identity collisions, no silent
  phone replacement, last-method protection, recent authentication, legacy WeChat,
  staff exclusion, WooCommerce/native-profile/REST email guards, rendered controls, unchanged order owner
  and supplier membership.
- Existing commerce-login, registration, selection, domestic-referrals (71 lifecycle
  and concurrency assertions), supplier-portal regression tests passed locally.
  The referral fixture now creates its own product instead of depending on a
  deleted legacy SKU; it exercises the current selection/cart path.
- Composer check includes PHP syntax, coding standards and source/JS regression.
- Browser local invalid-phone submit rejected before delivery.
- No real SMS was sent. Operator explicitly elected to test delivery after launch.
  Real SMS receipt and interactive WeChat linking remain operator acceptance checks.

Rollback: disable login_sms.enabled to remove SMS entry; retain identity data.
Restore the prior release/config backup if necessary, without deleting bindings.

## Deployment result

Domestic release `20261028T033840425457Z` deployed through the existing sync script;
previous release `20261028T030153211993Z` retained. login_sms.enabled activated
only after successful code deployment. Public My Account was checked in browser
and via desktop, mobile Safari and WeChat user agents: HTTP 200, phone form and
WeChat QR retained, email section present, account responses not cacheable.
