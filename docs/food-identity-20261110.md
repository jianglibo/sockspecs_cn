# Preserve food identity during AI recognition — 2026-11-10

Problem: the user confirmed entering 青占鱼, but recognition showed 三文鱼. The published catalogue contains salmon but no 青占鱼. There was no explicit substitution mapping; the old prompt preferred catalogue matches and normalization trusted the model's returned name, without comparing it to input.

Changes:
- Require a literal sourceName and origin for every recognized food. Text-origin names must occur in the original input. Original and displayed names must be identical or curated equivalents.
- Keep identity aliases separate from broad search keywords. 鱼肉 is not an identity alias for 罗非鱼/鳕鱼; an unknown food stays an independent AI estimate with its original name.
- Verify identity before catalogue nutrient substitution. Keep existing weighing-state, portion, nutrition-label, quota and accounting checks.
- Reject conflicting results with HTTP 422 and a readable retry/manual-selection message. No savable result or diary entry is produced. Actual provider consumption remains metered; there is no automatic paid retry.
- Both H5 text/transcription/photo and official-account recording use this shared path. Photo-only classification still depends on the model; caption precedence is instructed, not independently proven from pixels.
- Clarify that ordinary catalogue matches use estimate rather than label; label requires actual packaging nutrition values from input.

Validation:
- tests/food-identity.php: original unknown, conflicting/forged names, missing name, misleading origin, broad fish search aliases, valid salmon and peanut aliases, mistyped catalogue ID, inferred oil, photo-only input.
- tests/food-ai.php: auth/nonce/user isolation, idempotent billing/save, quotas, portions and label rules (mock provider).
- tests/food-chat.php: callback/draft ownership, replay, edits and photo/transcription paths (mock provider/replies).
- Bounded real provider tests on local synthetic user accounts only: 青占鱼100克 returned 青占鱼 as AI estimate; 20颗花生米 preserved identity and count. Initial salmon attempt failed with Missing label values, prompting the explicit label rule above; follow-up recorded separately.

No historical diary records or catalogue nutrition data changed. No model switch. Existing request IDs retain normal short-lived result-cache behavior. Identity validation does not establish nutrient accuracy.
- Salmon follow-up returned HTTP 200 after the label prompt clarification. The model retained 生三文鱼 including its preparation prefix, so the conservative exact identity matcher left it as an AI estimate, rather than silently overriding it with catalogue nutrients.
- Real test accounts and their metered calls remain local for accounting; the one-off executable fixture was removed to prevent accidental future live API calls.

Deployment: domestic release `20261110T232027649255Z`; rollback `20261107T103020483346Z`. Required deploy checks passed. Preflight found only food-ai.php and food-identity-aliases.json differed from production; post-deploy hashes match the full payload. Read-only production normalization probe preserved 青占鱼 and rejected substitution to 三文鱼 (422), with no API or diary writes. Public `/cal` returned HTTP 200.
