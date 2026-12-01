# Recognition review subtotal — 2026-11-10

Display 本次合计 below recognized foods and above save when two or more items are present. Sum only this review batch, not the day's diary. Recalculate on manual nutrient edits, quantity/unit changes, restoring automatic values, and removal. Missing protein is explicitly marked as partial/unknown; invalid values show 待核对. Hide subtotal below two items. Use a wrapping mobile layout and polite live status. Shared review UI covers H5 and official-account edit links. No API, database or accounting changes.

Validation: JavaScript syntax check; local Playwright 390×844 fixture without AI calls or diary writes. Verified 290 kcal / 20 g initial, manual edit to 350 kcal, missing protein to 已知12 g（部分未填）, restore, hide after removal, and reference quantity 100→200 g updating to 430 kcal / 32 g. No horizontal overflow; subtotal sits immediately above save within viewport. Deployment scope: food-ai.js, food-diary.css, food-diary.php. Asset version 20261110.1.

Published domestic release `20261110T234819130609Z`, rollback `20261110T232027649255Z`. Required deployment checks passed. Post-deploy payload hash comparison matched; public `/cal` HTTP 200 includes subtotal markup and new asset version.
