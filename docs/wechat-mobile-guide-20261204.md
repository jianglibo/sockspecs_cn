# Mobile WeChat login guidance — 2026-12-04

Only ordinary mobile browsers receive the service-account guide when official-account login is available. Name comes from Official\account_name() (live value verified: 源界星图科技); public handle uses sscn_official_account_handle with coderealm-atlas default. Both fields are read-only and have copy buttons. Failed clipboard access selects the text and explains manual copying. The guide offers phone login and keeps website QR in a collapsed other-device section. WeChat web authorization and desktop QR flows are unchanged; no identity or OAuth writes were added.

Validation: tests/wechat-mobile-guide.php covers desktop, mobile, WeChat (mobile/desktop UA), signed-in state and fallback controls. Browser checked at 390px content width, including successful copy feedback. No actual provider login/SMS/email was performed. Deployment diff against domestic live payload: only login.php and the two new guide assets. International untouched.

Published 20261204T035928396053Z after composer check passed. Live HTML requests with desktop, Android browser and WeChat UA passed; mobile CSS/JS tags present. Post-build local payload hashes match deployed release.
