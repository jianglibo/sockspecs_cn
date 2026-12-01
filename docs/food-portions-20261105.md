# Food entry portions — 2026-11-05

Separate entry defaults from USDA's per-100-g nutrient basis. Published food IDs
have lightweight portion metadata; no catalogue reimport or historical migration.

Milk defaults to 250 ml (200/250/500 shortcuts), yogurt 150 g, eggs and selected
fruit one item, oats 40 g, nuts 20 g, oils 10 g, sugar/ginger/garlic 5 g.
Other foods retain 100 g. Dry grains retain dry-weight labels; these are entry
conveniences, not recommended dietary intakes.

Milk uses an approximate 1.03 g/ml conversion, supported by FAO/INFOODS Density
Database v2 (liquid whole/semi-skimmed/skimmed milk):
https://www.fao.org/fileadmin/templates/food_composition/documents/density_DB_v2_0_01.pdf
Item weights use USDA SR Legacy food_portion.csv medium fruit / large egg:
egg 50 g, banana 118 g, apple 182 g, orange 131 g, mandarin 88 g, kiwi 69 g.
All are approximate edible weights. Users may switch to grams and enter measured
amounts. Switching units preserves weight; no cosmetic ml/g relabelling.

Server uses trusted metadata to calculate grams and nutrients; it ignores client
conversion factors and recomputes reference values. Entry snapshots preserve the
quantity and unit. Historical and recent-entry totals stay as recorded.
AI candidates include the same defaults; prompt prioritizes explicit quantity and
package data, explains assumptions when missing, and preserves raw/cooked rules.
No real AI call is required for testing; provider behaviour remains probabilistic.

Validation: Node conversion tests, local diary REST tests (trusted density,
item units, invalid units, isolation/history), mocked AI integration, mobile browser
checks and standard deployment checks. Deployed release: `20261105T232206950616Z`; rollback: `20261104T005122559491Z`.
Production `/cal` verified at mobile width: milk defaults to 250 ml,
257.5 g equivalent and 157.08 kcal. Deployment payload hashes match local.
