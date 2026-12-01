# Service-account follow QR — 2026-10-29

Domestic-only. The operator supplied five official-account QR images in Downloads. Use the unmodified 344×344 JPEG (`qrcode_for_gh_25579d9c5369_344.jpg`, about 7.5 KiB), copied to `sscn-commerce/assets/official-account-qr.jpg`. No generative editing, re-encoding or third-party image load. Display width is 258 CSS pixels, constrained to its container, with explicit intrinsic dimensions and lazy loading.

- Footer: native expandable “微信公众号” entry.
- Signed-in account dashboard: same optional collapsed entry.
- Supplier workbench: one QR above the linked supplier user's notification controls. Expanded when follow status is unknown; collapsed only when the existing short-lived follow cache confirms subscription. Rendering makes no WeChat network requests and never changes notification consent.
- Name remains “源界星图科技”, labelled “索克派运营方服务号”. After the actual WeChat rename, update the `sscn_official_account_name` option to 索克派; the card and opt-in validation message share this value.
- Native details/summary needs no JavaScript. Mobile hint specifies long-press recognition inside WeChat; desktop hint says scan with WeChat. No popup, login requirement for the footer, or checkout gate.

Validated with composer check and the existing local official-account integration test (new disclosure/cache/no-network checks). Local browser inspection confirmed the footer expands and renders the supplied QR at its expected size. Deploy using the existing domestic sync script. No notification is sent by this change.

Deployed release: `/srv/sockspecs-cn/releases/20261029T080002754386Z`. Public browser check confirmed the footer's collapsed entry opens the correct image and account label; screenshot saved in the task outputs as `wechat-follow-footer.png`. Composer and local official-account integration checks passed. No real follow/subscription action or notification was performed.

About-page follow-up: the main About content now appends the shared QR card as a directly visible section, without a disclosure. Other contexts remain unchanged. Scoped to the main about-page loop, excluded from admin and feeds. Local browser and public page 14 verified; composer checks passed during sync. Release `/srv/sockspecs-cn/releases/20261029T080819446949Z`. Screenshot: task outputs `wechat-follow-about.png`.
