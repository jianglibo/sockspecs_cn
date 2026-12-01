# Private weight records — 2026-11-01

Domestic `/cal` adds a compact weight entry form above saved food plans. Users
record one kg value per calendar date, edit/backfill/delete, and view 30/90 days.
The chart shows pale actual observations and a green daily 7-calendar-day moving
average. Click/touch or arrow keys inspect the date, observation, mean and count.

The averaging window includes the plotted date and its six preceding dates.
Missing days do not become zeros or carried-forward measurements. Partial windows
are shown with their observation count. Zero observations produce a gap in the
line. The chart's left edge still uses observations outside the visible period
when they fall within its six-day look-back. Means are recomputed from records,
not stored. Display rounds to one decimal without rounding the mean calculation.

No diet/profile writes occur on recording weight. A separate explicit button
copies today's rolling average into the current calculation's weight; direct
protein targets remain unchanged and saving settings is still explicit.

Storage: `_sscn_food_weight_v1` user meta, `{revision,entries:[{date,kg}]}`.
REST `sscn/v1/food-weight` GET/POST, login + core REST nonce, session owner only,
per-user lock + revision check, private/no-store, 2000-byte request maximum.
Values: 20–300 kg, one decimal; up to 5000 dates. One date is updated in place.
Strict real calendar dates, no future dates according to the browser's UTC offset
(validated -840..720 minutes). The client uses local calendar dates; mathematical
calendar arithmetic uses UTC day indices to avoid DST-duration errors.

Guest input is preserved only for explicit login in sessionStorage (30 minutes),
then removed and presented for manual saving. History is never kept in browser
storage. WP privacy exporter/eraser includes the weight meta. Independent clear
removes all weight records without clearing food plans or personal defaults.
No third-party charts, scripts or analytics are introduced.

Validation:
- `node tests/weight-math.js`: sliding windows, missing days, gaps, date boundaries,
  leap dates, edits/deletions and look-back outside chart range.
- Local `wp eval-file tests/food-weight.php`: anonymous denial, own-user upsert,
  cross-account isolation, stale revisions, valid dates/timezones, deletion,
  unchanged profile/plans, privacy export and erasure.
- Existing food tests remain passing.
- Local browser: guest input survives native login, save/reload, 36 fixture dates,
  edit and delete, partial-window counts, chart selection and range, direct target
  unchanged on explicit average use. Missing nonce is 401, stale revision is 409.
- Mobile viewport checks at 320/390px, desktop 1280px; no horizontal overflow.
  No physical WeChat/device testing. Fixture user and records removed afterward.

Deployment uses the standard domestic sync script. Asset revision 20261101.8.
