# Food diary mobile layout — 2026-11-03

Domestic /cal only, asset version 20261103.3. Daily overview and saved entries are
the main screen; introductory marketing text removed. More menu opens goals,
weight, data or help. Goal setup appears in overview only if no saved settings.

Custom role=dialog sheets avoid dependence on native dialog support in WeChat.
Fixed body scroll preserves background position; dedicated scrolling sheet,
visual viewport handling, prominent Close, outside click, Escape, focus trapping,
background inert/aria-hidden and focus restoration. No autofocus on inputs:
selecting food scrolls to its visible confirmation without opening a keyboard.
Existing #intake-form and #weight-form links explicitly open the appropriate sheet.

Input -> collapsed AI processing disclosure -> recent entries -> catalogue ->
manual-known-nutrition entry -> confirmation. Recent entries retain stored totals;
public reference items recalculate current nutrients by grams. Successful save
returns to overview; dismissing sheets keeps drafts. In-progress recording/AI
requests block closing until complete. Pending request recovery remains available.
AI consent/processing information and error messages remain accessible.

Logged-in catalogue defaults prioritize up to eight current public/private food
references used most in previous 90 calendar days (relative to viewed date).
Frequency counts derive only from that user's reference entries, no shared data
changes and no automatic AI estimates inserted into the public food catalogue.
Manual/AI foods can be reused from recent records. Deletion naturally recomputes.

Validation: local real WP diary tests including personal-frequency payload;
390x844 browser checks: overview first, menu tools, direct target save, reference
entry save/reload/ranking, recent-entry reuse, draft dismissal/reopen, Escape,
no horizontal overflow. AI browser request mocked (no provider call): editable
review scrolls into view and batch save closes sheet. Existing privacy/isolation
checks passed. WeChat native device testing not available here.

Deployment: 20261103T020925253455Z; rollback 20261103T013832066625Z.
Full deploy checks passed. Public /cal at 390px: intro removed, record button opens
sheet, food selection reveals form, Close returns to overview, no overflow.
No production entry was saved. Local test account 367 and records removed.
Desktop 1280px and both deep-link anchors also verified. WeChat hardware/browser
itself was not available; actual device behavior remains for operator testing.
