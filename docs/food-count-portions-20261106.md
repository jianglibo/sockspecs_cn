# Nuts and seeds by count

Default entry units: peanut kernels 20 pieces (1 g each), cashews 10 pieces
(1.6 g each), almonds 10 pieces (1.2 g each), sunflower seeds 20 pieces
(0.1 g edible kernel each), walnuts 4 halves (2 g per half). Shortcut buttons
include small counts; arbitrary user quantities and grams remain available.
Defaults are entry conveniences, not recommended daily portions.

Three existing USDA records are now reviewed/searchable: cashew 170572, almond
170567, sunflower seed 170563. Existing peanut 172430 gains 花生米 search alias.
The explicit domestic CLI publisher updates only these labels/publication flags,
never nutrients, other catalog rows or diary snapshots. Complete import labels
are also updated for reproducibility.

Sources and assumptions:
- USDA SR Legacy food_portion.csv: dry roasted peanut 173806 = 1 g/kernel
  (approximate proxy for the existing raw peanut reference); cashew 170572 =
  28.35 g/18 kernels, rounded to 1.6 g; almond 170567 = 1.2 g; walnut 170187 =
  100 g/50 halves. No shells in these values.
- Li et al., Foods 2024 13(8):1188, Table 1, edible sunflower cultivars:
  100 kernels 8.47–13.49 g. Use a rounded 0.1 g/kernel estimation, not a measured
  value for the user's snack. Nutrients use USDA dry roasted unsalted kernels.
  https://pmc.ncbi.nlm.nih.gov/articles/PMC11048903/
- No automatic equation of Chinese small hickory walnuts with English walnuts;
  note clarifies those should use actual grams. Sunflower entry excludes pumpkin
  and watermelon seeds; flavoured/coated products should use packaging values.

AI matched references may return structured quantity/unit; trusted server metadata
converts to grams, disregarding model conversion factors. Count is preserved in
review, confirmation and diary snapshots. Review allows count/gram switching.
Explicit input quantities take precedence over defaults; no live AI was called
for verification, so model interpretation itself remains approximate.

Tests: portion conversion including single/small seed counts; mocked AI normalize
and diary save; full diary and official-chat integration; mobile width manual
search/shortcuts/unit switching/save; AI review quantity and unit conversion.

Deployed: `20261105T233502148679Z`; rollback code:
`20261105T232206950616Z`. Four previous reference rows/version backed up privately
at `.local/food-data/nuts-before-20261106.json`. Publisher ran successfully on
production; payload hash comparison has no differences. Production mobile-width
checks: 花生米 search/count, 腰果 count, 瓜子 count, 核桃 half count, no overflow.
