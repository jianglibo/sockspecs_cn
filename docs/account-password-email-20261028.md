# Unified customer password entry — 2026-10-28

Domestic customer and supplier accounts manage password setup/reset from
“登录与绑定 → 登录密码 → 发送密码设置邮件”. Passwords remain optional for
WeChat/SMS users. Accounts without email are directed to the existing verified
email-binding flow. Adding an email does not automatically set a password.

The account-details template retains profile fields, nonce and WooCommerce hooks,
but removes all password inputs and renders email readonly on the server. The
existing server-side email-binding protection remains; forged profile password
changes are also rejected. Staff accounts retain the native profile template.

The new action requires the signed-in customer and existing auth CSRF check,
selects only that user's bound email, and uses the shared atomic send quotas.
Requesting mail does not require an existing password or change the password.
WooCommerce's native customer-reset email carries WordPress's expiring, single-use
key. The login-page forgotten-password entry is unchanged. Delivery failure is
reported explicitly, and success reminds users to check Spam/Junk. No separate
reset-token system or password-status flag was added.

Validation:
- Local account-password-reset.php: native email content and recipient, no-email
  guard, tampered target ignored, unchanged password on request, valid reset key,
  repeat-request throttling, reset/key consumption, failed-delivery reporting,
  readonly profile and rejected direct password changes. Transport mocked; no mail.
- account-auth.php: existing identity and binding regression passed.
- account-landing-http.py: profile saves without email/password fields, login
  routing, binding modal, failed/successful reauthentication and cancellation.
- Deployment uses tools/deploy/sync-code.py --apply with composer check. No live
  customer password changes or test emails are part of deployment verification.

Release: `20261028T054304537195Z`; rollback: `20261028T052642847237Z`.
Composer check passed. Live code/template hashes match local files; public
account page returns HTTP 200 with native and phone login controls.
