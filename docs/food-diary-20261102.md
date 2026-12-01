# /cal daily intake redesign

The operator changed the workflow from planning portions to recording actual intake and asked not to retain a compatibility UI or migrate old plans. `/cal` now serves a dedicated mobile diary. Existing WeChat menu and authentication return paths still point here. There is no portions-mode link or plan import in the new UI.

## Interaction

- First-use goals are open: choose estimate or enter known targets. Estimate uses plain-language purpose, body measurements, ordinary activity on rest/training days and strength-training habit. It uses the existing Mifflin calculation, adjustable activity multipliers and .8/1.6 protein starting points with explanation/source links. Both daily calorie targets and common protein target can be edited directly. Settings collapse on save and load collapsed afterward. Recording weight does not change them.
- Date selection, rest/training toggle, calorie remainder/excess, protein progress and a record action lead the page. Missing protein is unknown, not zero; remaining protein is suppressed until missing values are supplied.
- Any food/drink can be recorded independently at a time, using a reference food and its actual gram weight or directly entered totals/portion text. No breakfast/lunch/dinner grouping. Reference state is explicit (raw/dry/purchased); server recalculates its nutrients from the user's reference/private food. Manual values are labelled totals for that serving. Recent entries can prefill a new editable entry.
- Entries support editing, deletion, past dates, refresh after conflict, private JSON export and deleting diary/settings independently of weight. Original daily rolling weight chart remains below.
- Logged-out usage is explicitly temporary, not persisted. Signed-in writes belong exclusively to the current account. AI is deferred by operator request: `/food-diary-estimate` is an authenticated 503 placeholder; there is no remote model call and no fake AI UI.

## Storage/security

`_sscn_food_diary_v1` contains revision, settings and day-keyed entry/target snapshots. Changes to settings update today and future starting targets, preserving previously recorded dates. One daily mode selects between stored calorie targets. A client-generated stable entry ID means a retry/edit updates rather than duplicates. Cookie/REST nonce authentication, per-user write lock, revision conflict checks, body size and entry/day count bounds, finite numeric/date/text validation, and escaped/textContent rendering protect writes. No client-supplied user ID is accepted. GET is read-only and no-store. Privacy exporter and eraser include diary data.

## Verification

- `tests/food-diary.php`: real local WordPress REST dispatch verifies private reads/writes, snapshots, reference recalculation, same-ID retry, invalid data/future dates, stale revision, export, privacy erasure and AI-unavailable behavior.
- `tests/diary-math.js`: calorie excess/remaining, both day types, empty records and unknown protein.
- Existing weight tests pass.
- Browser: 320/390/1280 widths without horizontal overflow; guided/manual goals, collapsed saved goals, actual login return, milk-tea entry, editing, reference egg entry, persisted training day and reload, backdated entry, historical target preservation, over-target notice, concurrent-edit conflict with retained form input, JSON download, and weight save/curve all checked using a disposable local customer.
- Production uses the existing sync script and full composer checks. No real customer intake is created in verification.

## Deployment verification

Published with `tools/deploy/sync-code.py --apply`, release `20261102T123146734806Z` (previous `20261102T052011243244Z`). Preflight SHA256 comparison: six added and three changed food-tool files only; 1030 other payload files identical. Full deployment checks passed. Local REST integration and weight regression tests passed; disposable browser test account deleted. Tested guided/direct targets, save/reload, exercise/rest switch, historical target snapshots, reference and manual entries, unknown protein, edit/conflict recovery, export, and weight save; widths 320/390/1280 had no horizontal overflow.

Public `/cal` serves the new diary, no old portions link, mobile width 390 fits. Anonymous diary API correctly returns 401; no production customer data was written during verification.

## Strength-training help

Added a question-mark tooltip beside the strength-training field. Desktop hover and keyboard focus open it; touch/click toggles it, outside click and Escape close it. Copy describes a regular resistance-training habit with examples and explains that a rest day still counts as having the habit. Weekly frequency is illustrative, not a protein-requirement cutoff; calculation logic is unchanged. Reference: WHO adult muscle-strengthening guidance, https://www.ncbi.nlm.nih.gov/books/NBK566046/ .

Verified desktop hover/focus/Escape/outside click, touch open/close at 320px, and mobile layout at 390px. Only diary template/CSS/JS differ from the previous production release.

Follow-up: reduced the visible question mark circle from 36px to 18px (12px glyph), keeping a transparent 44px-wide touch target. Mobile touch open/close tested at 390px; only template and CSS changed, no calculation changes.
