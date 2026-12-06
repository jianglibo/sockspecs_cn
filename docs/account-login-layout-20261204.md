# Domestic login layout — 2026-12-04

Guest My Account uses a single login card with parallel phone, WeChat and email methods. Email offers OTP first and password as a secondary switch. Registration is a separate view. Registration-email resend appears only in the pending-registration flow. Existing phone-to-account resolution, provider links, identity checks, binding, nonce and CSRF checks are preserved.

Server-rendered auth_view links work without JavaScript. Progressive switching changes visible panels, selected method and heading; failed password/registration submissions preserve their view. Custom OTP requests preserve their selected view after redirect. Registration honours WooCommerce enable/generate settings. No authentication data or site settings are changed in production.

Validation: composer check; local account-auth.php, registration.php and account-login-ui.php integration tests; browser navigation through phone, email, password, registration and WeChat views. Test mail/SMS are intercepted; no real messages sent. Native mobile WeChat login remains for device verification. Deployment payload was compared by SHA-256 with domestic current release: only six login UI files differ. International site untouched.

Deployed release: 20261204T025141935519Z. Final deployed payload hashes match the post-build local payload (Composer regenerates vendor/composer/installed.php during its required install). Public page verified: parallel methods, enabled WeChat entry, standalone registration and return to login. No live authentication submitted. Screenshot: /home/jianglibo/Documents/Codex/login-layout-20261204.png.

## Four parallel methods

Follow-up: phone OTP, email OTP, WeChat and username/password are equal top-level choices. Removed email/password secondary switch links. Desktop uses four columns; <=600px uses a two-by-two grid. Server and JS selected-state handling now map password directly. Assets version 1.3.0. Local render regression passed for all views and failed submissions; browser verified switching email/password. Authentication handlers unchanged.

Deployed follow-up release: 20261204T072115178920Z. Required deployment checks passed; full post-build local/remote payload hashes match. Live browser verified four parallel links and direct password-panel switching. Local 390px iframe viewport confirmed the two-by-two layout (not a real-device authentication test). Screenshot: /home/jianglibo/Documents/Codex/login-four-methods-20261204.png. No live login or message submission performed.
