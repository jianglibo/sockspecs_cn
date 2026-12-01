# Everyday exercise choices and protein estimates

Replace yes/no strength-training question with low / active / strength habits,
with concrete Chinese examples including informal park pull-ups. Keep touch/hover
help, goals collapsed once saved, and direct targets editable.

Product defaults (g/kg/day): maintain = 0.8 / 1.2 / 1.6; fat loss, gain and
recomposition = 1.2 / 1.6 / 1.6. These are coarse adjustable starting points,
NOT a published formula mapping these exact options to nutritional requirements.
Different goals can share a protein factor. Existing calorie calculation unchanged.
References reviewed 2026-11-03:
- https://link.springer.com/article/10.1186/s12970-017-0177-8
  ISSN: 1.4–2.0 for most exercising individuals; nutrition interacts with training.
- https://www.medlineplus.gov/ency/article/002458.htm
  Exercise nutrition guidance; protein alone does not produce muscle growth.
- Existing DRI reference for sedentary-adult baseline remains in the page.

After estimation, changing selections updates the draft reference values. Manual
edits/saved targets remain untouched until explicit re-estimation. Nothing is
persisted until Save; prior-day target snapshots unchanged. Persist exerciseHabit
and trainingActivity with the existing private profile so editing restores choices.
Static asset version bumped to 20261103.2.

Validation: food-math.js unit checks, local WP food-diary.php persistence/isolation
checks, and 390x844 browser: 65kg active fat=104, maintain=78, manual99 preserved,
explicit re-estimate restores104; touch help opens, no horizontal overflow.
Live payload comparison confirmed only four target-related files differ.

Released 20261103T013832066625Z (rollback 20261103T010655346348Z).
Full deployment checks passed. Production /cal loaded version 20261103.2;
anonymous browser confirmed all three options and 65kg active fat goal=104g
with visible basis. No production diary/target was saved during verification.
