# Binding actions and reauthentication dialog — 2026-10-28

The account-details email input stays read-only, with only 管理邮箱 linking to the
separate 登录与绑定 page. Phone, email and WeChat status rows always remain visible.
Available add/change/unlink buttons start one explicit operation; viewing the page
alone does not ask for identity verification or display editing forms.

Operation intent is held in the existing browser state, bound to user/session and
identity version and expiring after 30 minutes. CSRF-protected begin/cancel POSTs
manage it. The existing ten-minute recent-proof check gates the next step. Stale
proof displays a native dialog naming the requested operation, with available
bound phone/email/WeChat and password verification. No field is changed by this
step. Successful proof resumes the chosen editor automatically. Recently verified
users go straight to that editor. New email/phone proof and explicit unlink
confirmation still use the original backend validators. Successful changes clear
the operation. WeChat callbacks preserve reauth intent, clear completed binding
intent and return failures to the binding page.

The native dialog provides focus containment and a dimmed background. Cancel and
Escape clear the server workflow. Without dialog support/JavaScript its open
markup provides an inline fallback. Mobile layout and scroll limits are local CSS;
script/style assets are versioned 1.1.0. Only selected editor fields are shown.

Validation:
- Local identity suite: phone/email/WeChat ownership and verification, identity
  collisions, old-email retention until verified replacement, recent-auth gates,
  OTP-in-dialog and resumption, expired operations and invalid actions.
- HTTP account flow: status-only initial page; manage-email link; stale proof opens
  dialog; wrong password stays there; valid password resumes email; recent proof
  skips dialog; cancel returns to statuses; ordinary customer cannot access merge.
- Real Playwright browser: dialog in top layer and focus inside; 390x844 mobile and
  1280x900 desktop fit; no mobile horizontal overflow; password verification closes
  dialog and focuses email editor; Escape returns to status page.
- Local delivery mocked. No live customer changes, verification emails or SMS.

Released after composer check passed: `20261028T051748726866Z`, previous release
`20261028T050322937958Z`. Remote hashes match tested workflow, OAuth callback,
script and CSS. Public account route returns 200 and loads both assets at 1.1.0.
Temporary local browser customer removed. International site unchanged.
