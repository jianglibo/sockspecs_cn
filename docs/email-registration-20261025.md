# Domestic email registration — 2026-10-25

New WooCommerce email registrations require the native emailed password-setting link before account login. Existing users and independently created WeChat identities are unchanged. Registration and resend screens explicitly remind customers to check Spam/Junk. Links use WordPress's native one-time reset keys (current expiry: 24 hours); resend invalidates the preceding key.

Implementation: `sscn-commerce/includes/registration.php` and HTML/plain new-account mail templates. Pending status stores a hash of the registration email. Native successful password reset verifies the email and WooCommerce signs in the completed account. Pending users cannot authenticate, use supplier permissions, or claim supplier invitations. No public supplier invitation authorizes an unverified account.

Checkout-created accounts remain pending while the order uses WooCommerce's existing guest checkout payment/receipt rules. A private order metadata association records the pending account; after verification only explicitly associated guest orders with a matching billing email are assigned to it. This does not search for or claim unrelated orders sharing an email. Native guest order keys and email checks are preserved. No password, payment gateway, shipping setting, stock or product price is changed.

Resend requires a nonce and returns a generic response regardless of whether the account exists. Atomic hashed quotas: one request/email/minute, five/email/hour, twenty/IP/hour. Existing-account password recovery remains available. Mail retains the domestic account sender configured by the transactional mail integration.

Validation:
- `composer check`: passed (PHP syntax, configured coding standards, project and domestic/provider/JS tests).
- `tests/registration.php`: 25 checks passed against the local WordPress/WooCommerce database, including activation, expiry, replay, throttling, pending login/cookie restrictions, classic and Store API order save behavior, verified order association and supplier access. All fixture mail intercepted; fixtures deleted.
- Local HTTP form submissions: registration redirect, no authentication cookie, spam reminder, resend confirmation and invalid nonce HTTP 403 passed; fixture user deleted.
- `tests/supplier-portal.php`: 30 checks passed, fixtures removed, no SMS sent.
- Browser preview checked the check-email notice and resend form.

Deployment uses `tools/deploy/sync-code.py --apply` and preserves current domestic visibility and payment/WeChat gates. Backup: `/var/backups/sockspecs-cn/registration-20261025/database.sql.gz`. No real registration email or payment was submitted during verification. Automated tests exercise checkout order save hooks, not an end-to-end payment transaction.

Deployed release: `/srv/sockspecs-cn/releases/20261025T101727374309Z`; previous rollback release: `/srv/sockspecs-cn/releases/20261025T080440186003Z`. Live anonymous HTTP checks passed for the pending-registration notice, home page and supplier login. Authenticated browser account access remained normal. Live account and checkout registration remain enabled; password generation is enabled and expiry is 86400 seconds. Existing accounts were not marked pending.
