# Diary percentages and tap explanations — 2026-11-03

User requested the existing two-column overview, with a dynamic remaining percentage and short explanations opened by tapping either number. No target formulas, stored profiles, records or API/schema changes.

Energy percentage = (selected day target - recorded kcal) / selected day target × 100. Under target shows remaining; over target shows the absolute percentage under the existing over-target heading. No target/invalid denominator hides the percentage. Nonzero magnitudes under 0.1% display <0.1%. Percentages use raw totals before display rounding, and follow day type/date/target edits. Unknown protein continues to display a dash, never assumed zero.

Both number blocks are native buttons with accessible names, focus outlines and an info hint. Explanations reuse the existing mobile panel with close, Escape, focus restoration and a link to goal settings. Heat explanation distinguishes recorded difference from real-time physiological energy balance; a 100% remainder may simply mean nothing has been logged. Protein copy recommends including protein with meals while retaining vegetables, fruit, whole grains and appropriate fats; reaching protein target alone does not imply nutritional adequacy.

Nutrition source read on 2026-11-03: https://www.nhs.uk/better-health/lose-weight/healthy-eating-when-trying-to-lose-weight/ (protein priority alongside a balanced diet). It does not justify treating all other foods as interchangeable calorie filler. Existing estimation defaults remain unchanged.

Validation: focused diary-math cases for 100%, 20%, -5%, zero, missing/zero targets and sport-day denominator. Local guest browser: create/edit records, 400/2000=20%, 100 over 2000=5%, switch to sport day=33.3%, change target to2500=16%, unknown protein dash. Both panels open by tap/Enter; Escape and focus restoration pass. Layout checked at 320,390,1280px, no horizontal overflow. No real user records or AI calls used. Required deployment checks run by sync-code.py; live release verification recorded below.

Deployed release `20261103T045803744207Z` (rollback `20261103T041159402869Z`). Required deployment checks passed. Public /cal serves asset version20261103.6; both explanation panels open and close on a390px viewport without overflow. Payload hashes match local files. No database migration or changes to user targets.
