# Domestic USDA database catalogue

## Data and scope

`tools/build-food-catalog.py` verifies the three archive hashes in `.local/food-data/usda/manifest.json` and builds `catalog-import.json`. There are 13,649 distinct FDC IDs (424 Foundation, 7,793 SR Legacy, 5,432 FNDDS). No raw archive or complete catalogue is embedded in the page or deployment payload. Public source data are independent of customer, order and product tables.

`sscn-commerce/data/food-catalog-zh.json` explicitly reviews 56 common foods, with Chinese names, aliases, weighing state, edible-part naming, original English description assertions, and stable FDC IDs. Previously selected 21 items retain their identity and values. Additional foods include oranges/mandarins, grapes, watermelon, vegetables, beef shank, fish, dry noodles, milk, oils and sugar. Remaining imported records stay unpublished. Cooking-state guesses and automatic translations are not published.

Energy is selected from USDA nutrient 1008 (kcal), then 2048 (specific Atwater), then 2047 (general Atwater); protein is 1003 (g), all per 100 g. Unit validation occurs during build. Missing values remain null. Negative by-difference carbohydrate values in 10 Foundation records are retained in raw provenance and null in normalized values, never silently treated as zero. Source type, version, archive hash, nutrient IDs and raw macro values are retained per row.

## Storage and search

`{prefix}sscn_food_catalog` is a dedicated InnoDB table keyed by FDC ID. The import command checks SHA256, domestic CLI/admin context, reviewed labels, input limits and nutrient bounds. It imports in a locked transaction, disables obsolete publications, and is safe to repeat. Table creation and import are explicit operations, not done on public page views. Source raw files remain local; the normalized import is transferred temporarily for the authorized domestic import.

GET `/sscn/v1/food-catalog?q=...` returns only reviewed foods (6 initial / 20 search results, plus refinement hint). SQL LIKE characters are escaped, words are ANDed, names/aliases/English originals are matched. Queries are capped at 60 characters. No private foods or user state appear in this public response. Private foods still belong to the current user's local page configuration. A publication index bounds scans; response caching is 5 minutes, with no unbounded query-key database cache.

The diary loads results on demand with debounce, cancellation/stale-response guard, timeout and explicit retry. Source links are shown on selection. Server recalculates reference totals from the database and saves food ID, name, weighing state, amounts and source/value snapshot in the diary. Future reference updates cannot rewrite old diary entries. Unknown/unpublished IDs are rejected.

## Validation and deployment

Local checks: full import, repeat import counts, default/search limits, Chinese aliases, English matching, SQL/wildcard handling, malformed requests, unpublished visibility, missing nutrients, source snapshot invariance, computed limits, diary integration/privacy/account isolation. Browser checked 390px search -> 150g mandarin -> account save -> reload; database food reference persisted. Failed network search exposes retry; retry recovered. 200g tomato gives 36 kcal / 1.76g protein. No full public catalogue in HTML config; no horizontal overflow. Disposable local customer removed.

Commands:

```
python3 tools/build-food-catalog.py
# With domestic WP-CLI and admin user, use the checksum emitted by the builder:
wp eval-file tools/deploy/import-food-catalog.php /path/to/catalog-import.json SHA256 --user=ADMIN
```

Database rollback is unnecessary for a code rollback: the isolated reference table may remain. Re-importing an earlier reviewed dataset can restore its public set; historical intake data are never changed by import.

Published domestic release `20261102T230200483374Z`; rollback release `20261102T224109193041Z`. Existing deployment checks passed. Production import confirmed 13,649 reference rows / 56 published rows; temporary transfer removed. Public mobile `/cal` verified alias search 西红柿 -> 番茄, 200g -> 36 kcal / 1.76g protein, and 牛腱肉 lookup. No complete public catalogue in HTML and no horizontal overflow. No production customer intake was saved during verification.

Follow-up: published raw taro (`169308`, original `Taro, raw`) as `芋头（去皮）`, alias `芋艿`, weighing state `生重`. Reviewed total is now 57. Per 100g: 112 kcal / 1.5g protein. Local import and catalogue checks passed; browser verified alias search and 100g calculation. No cooked taro/leaf/chip records were published.

## Plain-language food names

Reviewed catalogue version `20261102-3` uses familiar short names such as 牛肉, 鸡蛋, 牛奶, 豆腐, 大米, 芋头. Preparation, edible-part and fat-content qualifications move to a short `note` shown after selection. Source descriptions, numeric values, FDC IDs and weighing state remain unchanged. Notes are stored with the existing reviewed provenance and exposed as plain text; no schema expansion is needed. Existing descriptive terms remain searchable aliases. Query URLs include catalogue version to avoid showing stale names after an update. Local mobile browser verified beef, egg and taro names/notes; diary regression passed. Existing historical intake snapshots are not rewritten.
