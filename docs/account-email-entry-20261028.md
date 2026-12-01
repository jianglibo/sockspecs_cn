# Customer email entry — 2026-10-28

The account-details email input was intentionally read-only, with only a generic
link to the separate identity-management page. Phone/WeChat customers therefore
perceived email addition/replacement as unavailable. Verified binding itself was
already supported and remains the only self-service way to change account email.

Changes:
- Explicit 添加邮箱 / 更换邮箱 button below the account email input, linking to
  the email area of 登录与绑定. Empty field says 尚未添加邮箱.
- Email binding form is expanded after recent identity verification; customers do
  not need to discover another collapsed section. The description explains the
  email code and junk folder. Existing ten-minute recent-auth boundary remains.
- Read-only input, server-side bypass prevention, address uniqueness, and
  unverified-address rejection remain unchanged. Script version bumped to 1.0.1.

Validation: local account-auth integration suite passed with mocked delivery,
including phone-only email addition and replacement, keeping the old email until
verification, rejecting addresses owned by another user, and WeChat-only email
addition preserving the original WeChat identity. Local HTTP account flow passed:
email-free customer -> account details -> 添加邮箱 -> verification page. No real
customer identities were edited and no real verification messages were sent.

Deployed via existing script after composer check passed:
`20261028T050322937958Z`, rollback `20261028T044347039013Z`.
Remote hashes match the tested local UI/script. Public account page returns 200
and references account-auth.js version 1.0.1. International store untouched.
