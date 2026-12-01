# Food photo enlarged preview — 2026-11-12

Upload thumbnail is now a labeled button with 点击放大. Opens an in-page full-screen viewer, with fit-to-screen image, 放大细节 / 适合屏幕 toggle and a 44px close button. Expanded view uses the prepared image's native dimensions and scrolls to inspect detail. No navigation or API request. It displays the same resized image sent for recognition (up to 1280px); no additional original-photo storage is introduced.

Uses a lightweight overlay compatible with the existing embedded-browser sheets; preserves their inert/aria state and restores thumbnail focus. Escape closes the photo without closing the editing sheet. Tab is trapped within viewer controls. Removing/replacing the upload releases the displayed image reference. Photo remains available while reviewing the unsaved result.

Validation: JavaScript syntax; Playwright 390×844 using generated 1200×900 test image, no AI/network upload or diary write. Fit bounds 366×274.5, detail bounds 1200×900; close restores active intake sheet and focus. Escape, reopening after closing the parent panel, and image removal passed. Only food-ai.js, food-diary.css and template asset version changed (20261112.1).

Published `20261112T021804672764Z`, rollback `20261112T021159598711Z`. Required deployment checks passed; full payload hashes match production. Public `/cal` returns HTTP 200 with new asset version, and the served JS contains the photo viewer.
