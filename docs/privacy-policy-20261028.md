# Domestic privacy policy — 2026-10-28

The existing WordPress privacy page (ID 3) was an unpublished default draft. Publish the reviewed Chinese source in `tools/deploy/content/privacy-policy.html` using `tools/deploy/publish-privacy-policy.php apply`. The helper updates that same page, backs up its previous content and settings once in `sscn_privacy_before_20261028`, and supports read-only `verify`.

The policy describes actual account/binding, order/payment, supplier fulfillment, SMS, Cloudflare SMTP, feedback/rewards, retention criteria and manual privacy requests to hello@sockspecs.cn. The current mail service is retained by operator direction. No blanket assertion of legal certification or exclusively mainland processing is made. Legal source links are included in the page.

## Changes

- Footer policy link; notice before all account login/registration methods; native WooCommerce registration/checkout policy text and published URL.
- Self-hosted Matomo requires explicit tracking consent before any collection. The early head guard runs before Matomo, even if the optional-control script cannot load. Controls on the policy page store a versioned browser-only choice for 180 days. Invalid, expired, future-dated or inaccessible storage fails closed; withdrawal propagates across tabs. No analytics consent cookies or account ID.
- Disable Matomo noscript and feed tracking, retain cookieless/no-user-ID/no-ecommerce/no-search/admin-excluded configuration. WordPress external avatars disabled.
- Responsive policy tables; email/payment settings, site visibility, products and orders unchanged. International site untouched.

## Validation

- `node tests/privacy-js.js`: opt-in, withdrawal, expiry, invalid data, storage failure, cross-tab removal passed.
- `composer check`: passed.
- Local publisher apply and verify; browser at 1280x900: default off 0 collection requests, enable 1, disable and reload 0; Matomo reports consent required and not given. No Gravatar images or page overflow.
- Deployment and live checks are recorded below after execution.

## Operational responsibilities

This page cannot itself complete all legal or operational requirements. Retention reviews and authenticated requests (including custom account, supplier, feedback and reward records) require staff handling; no universal automatic deletion/export feature was added. The published 15-working-day commitment is to respond. Verify contracts and disclosure of actual suppliers/carriers, Cloudflare processing locations, applicable transfer exemptions and any required assessment/separate consent before treating compliance as complete. Do not misrepresent an unknown service arrangement as a proven violation or as verified compliant. No real mail/SMS/payment was sent during this work.

## Published result

- Domestic code release `20261028T081543065195Z`; previous release `20261028T074935490512Z` retained for rollback. Publisher applied successfully; site visibility remains `no` for coming-soon.
- Public policy: https://sockspecs.cn/?page_id=3 . Live mobile browser: policy content and footer/login links present, no unresolved source placeholders, no viewport overflow, Matomo consent required/not granted; zero analytics collector or Gravatar requests across policy reload and login navigation.
- Local and live native checkout privacy renderer points to the published policy. Live Matomo IP mask remains 2 bytes and cookieless mode is enabled; avatars option is off.
- Local consent choices tested by actual browser requests (off → on → off). Real payment, email and SMS were not invoked.
