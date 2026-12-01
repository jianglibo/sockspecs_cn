# Manual nutrition totals — 2026-11-07

Food picker and AI review both allow editing kcal/protein. First manual edit
freezes both totals and locks numeric quantity/unit/shortcut controls. Changing
name on a database reference also marks it manual so server normalization cannot
silently replace the user's food name. A small status and restore button provide
an explicit return to automatic calculation. No proportional scaling of corrected
totals. Plain AI estimates restore their original recognized values; reference
items recalculate using their displayed reference data and retained quantity.

POST nutritionMode=manual explicitly retains validated user totals and name.
Reference ID, weight, portion and provenance are still validated/stored; no shared
food data changes. Automatic posts continue to use authoritative catalogue values.
Reference snapshots now contain name/state/portion information to support reopening
and recent-entry reuse. Null protein remains unknown. Invalid/inconsistent values
remain rejected. Existing records are not migrated.

Busy/unlock handling reapplies the manual quantity lock after failed requests.
AI per-card restore snapshots remain client-only and are excluded from saved
payloads. Reference manual markers survive server-side save and official chat
confirmation/edit paths. No schema changes or paid AI calls.

Validation:
- tests/food-nutrition-override.php: auto vs manual server values, repeated save,
  name/quantity/provenance, null protein, restore, invalid inputs, AI and diary save.
- Existing local diary and official-chat integration suites passed.
- 390px browser: picker edit/lock/time edit/restore/save/reopen; AI database and
  estimated cards edit/lock/failed-save preservation/restore; no real user writes.

Published release `20261107T103020483346Z`, rollback
`20261105T233502148679Z`. Full deployment checks passed; production payload hashes
match local. Public production mobile-width check verified editable totals,
quantity locking and restore; no production diary records created.
