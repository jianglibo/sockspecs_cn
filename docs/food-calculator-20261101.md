# Food calculator — 2026-11-01

Standalone domestic route: `/cal`. The old `/food-calculator/` route is not retained,
as requested by the operator. No shop/service-account menu is
changed. Mobile single column, sticky result shortcut, desktop two columns; no
shop navigation, checkout scripts, external fonts or analytics on this route.

## Scope and calculation

- 28 USDA SR Legacy food/preparation entries, energy kcal and protein g per 100 g
  edible portion. Each entry has its exact FDC ID, English description, state and
  source URL. Chinese names are labels, not claims of identical composition in
  all Chinese products. Source ZIP SHA256 is in the JSON.
- Source: https://fdc.nal.usda.gov/download-datasets/ ; official CSV archive
  `https://fdc.nal.usda.gov/fdc-datasets/FoodData_Central_sr_legacy_food_csv_2018-04.zip`.
  Rebuild from repository root with `python3 tools/import-food-reference.py ZIP`.
- Protein target: weight × user-adjustable coefficient (DRI adult reference 0.8),
  or direct grams. Energy target can be manually entered or explicitly estimated from adult age, height, weight, sex and activity. Body-state choices suggest a direction; they never silently overwrite targets. Initial weight/targets are blank; explicit example is
  marked 60 kg and fixes two eggs.
- Fixed quantities contribute first; remaining chosen nutrient is split by integer
  relative shares (1–5), equal by default. Other nutrient is a simultaneous total,
  not a second optimization objective. Internal 0.1 g quantities drive totals; automatic displayed portions use practical approximate rounding.
- One cooked large egg = 50 g edible portion (FDC portion data); other amounts are
  grams, including milk. Raw/cooked are distinct entries, never interchangeable.
- All-fixed below target, fixed above target, zero-protein automatic food, invalid
  inputs, empty list and unusually large amounts have explicit states. At most
  12 selected entries. This is an arithmetic calculator, not a complete diet planner.

## Accounts and privacy

Guest use requires no login. Explicit saves store a private library in
`_sscn_food_library_v2`: personal defaults, up to 30 private food labels, and up to
20 named plans (12 foods per plan). Each plan contains its own targets and label
snapshots. Profile/label edits never silently rewrite existing plans; “use latest
personal settings” is explicit. Plan save updates only that plan. No dated food logs.

REST `/sscn/v1/food-library` GET/POST requires cookie authentication and REST nonce.
Ownership always comes from the session. Whitelisted numeric/enum/label fields,
48 KB request cap, per-user lock and revision compare prevent malformed and stale
writes. There is no public custom-food endpoint. Private labels accept protein and
energy per 100 g; browser converts kJ to kcal with 4.184. User labels are not treated
as verified public database entries. Page/config and REST data are private/no-store.

V1 settings remain a read-only migration view until the first V2 save, which retains
them as a backup. Stale V1 writes/deletes are then blocked. Explicit clear and WP
privacy erasure remove both versions. No shopping/customer identity changes.

Energy calculation uses Mifflin–St Jeor (https://pubmed.ncbi.nlm.nih.gov/2305711/).
Activity coefficients and +5%/-10% goal adjustments are editable tool heuristics,
not claims from that paper. Automatic energy fill is bounded 1200–6000 kcal.
Training-related protein shortcut 1.6 g/kg assumes regular resistance training,
with primary reference https://pmc.ncbi.nlm.nih.gov/articles/PMC5477153/.
The UI explains these in the optional estimator and collapsed calculation sources.

Explicit tool login uses an existing browser-bound 30-minute transient for return
to a constant tool URL. Native account/SMS/email and WeChat completion converge on
that return. Supplier return wins unless deliberately entering tool login. Ordinary
login destination is unchanged. Guest draft is retained in sessionStorage only on
explicit login, expires in 30 minutes and is removed after login; never auto-saved.

## Validation

- `node tests/food-math.js`: numeric allocation, fixed/excess/all-fixed/zero nutrient,
  invalid/duplicate entries, precision and catalog constraints.
- `bash tools/wp.sh eval-file tests/food-tool.php`: local disposable users,
  validation, anonymous denial, cross-account isolation, explicit deletion,
  privacy hooks and login/OAuth destination handling.
- Local real-browser checks: 390px and 320px layouts, desktop, both calculation
  modes; guest draft survives native customer login; save + reload and delete +
  reload; cookie REST writes without nonce and with bad nonce rejected.
- `tests/account-landing-http.py`: existing ordinary login/account flow regression.
- `composer check`: project PHP lint, coding standards and existing regression suite.
- No real phone/WeChat authentication or physical WeChat browser used in testing.
  Their shared return function is tested, but hardware-specific browser behavior
  still needs user verification.

Deployment uses `tools/deploy/sync-code.py --apply`; no database migration or page
publisher is needed. The route is provided by the domestic plugin. Removing its
bootstrap include disables it; saved meta may be erased independently.

## Published verification

V1 release: `/srv/sockspecs-cn/releases/20261101T032355502852Z`.
Public URL returns HTTP 200 with `Cache-Control: private, no-store, max-age=0`.
Live browser confirmed search, 48 g protein example, 390 px layout without
horizontal overflow, and manual-copy fallback when clipboard access is denied.
Site ICP link is included in the independent footer. Service-account menu and
shop menus remain unchanged. Temporary local browser-test account was removed.

## V2 validation

Extended math tests cover energy estimates, practical rounding and private labels.
Local disposable-account API tests cover legacy migration, independent plans,
unchanged snapshots after profile/food changes, account isolation, stale revision
409, stale V1 write blocking, invalid labels, and complete deletion without legacy
resurrection. Browser checks cover 390/320 px layouts, kJ label conversion, guest
custom-food draft through native login, two plans, reload, old label snapshots and
explicit latest-profile application. Missing-nonce POST remains denied.

V2 published release: `/srv/sockspecs-cn/releases/20261101T035033435950Z`.
Full deployment checks passed. Live route returns 200/private-no-store, loads
20261101.3 assets, guest library is empty, example computes 48 g protein, and
390 px / 1280 px layouts have no horizontal overflow. Local fixture removed.

## Goal wording refinement

The selector now asks “你希望有什么变化？” with goal-only choices: gain muscle,
reduce fat while retaining muscle, gain muscle while reducing fat, or maintain.
Existing enum keys, saved plans and calculation factors are unchanged. Supporting
copy uses goal terminology rather than inferring the user’s current body state.

Route shortened to `/cal`; login return and canonical links use the shared URL helper.
Saved account data and browser draft keys are unchanged. `/cal/` also renders.

## Target explanation

A question-mark button next to the protein target selector opens a native modal
with the operator-approved 80 g → 90 g example. It explains switching from
weight × coefficient to a directly specified target. Close button, Escape,
backdrop dismissal and focus return are supported. No calculation or saved data
changes. Asset revision 20261101.5.

## Raw-weight catalogue

Public choices now contain 21 entries: uncooked meat/fish/egg/vegetables, dry
rice/oats/legumes, and purchased-state milk/yogurt/tofu/oil. Raw egg 171287,
soybean 174270, lentil 172420, peanut 172430 are extracted from the same official
SR Legacy CSV archive, not estimated by converting cooked coefficients.
Per operator instruction, cooked records and their compatibility UI are removed.
Plans containing unavailable catalogue IDs are not loaded; there is no automatic
raw/cooked conversion. Private food labels retain their user-entered state.
Importer regenerates the 21 active entries. Asset revision 20261101.7.
