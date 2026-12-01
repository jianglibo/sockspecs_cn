# Unified food entry and Alibaba usage accounting — 2026-11-03

Domestic `/cal` only. No billing, recharge, shopping, order or international-site changes.

## Interface

One text composer with database suggestions, image upload/camera and recording (60 seconds). Search-as-you-type makes no model requests. Explicit recognition sends this input to Beijing Alibaba Bailian. Voice is transcribed first, then the user checks the text and chooses recognition. Keyboard dictation remains available on browsers without microphone APIs. Images are resized to 1280px JPEG with canvas before upload; original photo metadata is not retained. Server independently verifies image bytes/dimensions and PCM WAV duration. Media is not added to WordPress uploads.

Results are editable cards; a batch of up to 12 foods is saved only on confirmation. Record IDs derive from the request ID, so retrying a save updates the same entries. Batch validation completes before any usermeta write. Existing dated targets, records, personal food isolation and weights stay intact. Database-matched amounts are recomputed on the server; cooked weights cannot silently use raw references. Label readings use original energy/unit/per-amount/consumed fields: the server does kJ conversion and scaling. Other values are explicitly estimates. Empty/invalid model output is never silently saved.

## Configuration

Private `/etc/sockspecs-cn/commerce/food-ai.json` contains enabled/key/base_url/native_url. Local uses a file next to the local SSCN_COMMERCE_CONFIG. Only selected SSCN_AI_* entries were read from ignored `.env`; no other secrets transferred. API key never enters HTML, database, logs or browser requests. Hosts are restricted to Beijing maas workspace domains or dashscope.aliyuncs.com, HTTPS, no HTTP redirects.

Models: qwen-flash text, qwen3-vl-plus image, qwen3-asr-flash native transcription. Rates snapshot 2026-11-03: text CNY .15/1.5 per million input/output tokens; vision 1/10; audio .00022 per provider-reported second. Input/output are bounded below the rate tier boundaries. Estimates exclude free credits, cache discounts and account-specific pricing; not a bill. See official pricing https://help.aliyun.com/zh/model-studio/model-pricing and ASR https://help.aliyun.com/en/model-studio/qwen-asr-api-reference.

## Usage and resilience

Explicit installer `SockSpecsCN\FoodTool\ai_install()` creates two independent tables: requests (unique user+request ID) and usage (one row per actual provider invocation). Authenticated requests require REST nonce; no client-selected owner. A DB lock serializes reservations, checking per-user/minute, rolling 24-hour and global/inflight limits before a paid request. Defaults 5/min/user,100/day/user,2000/day/site,10 concurrent/site; editable in Tools → 饮食 AI 用量. One pending request per user. These are protective limits, not pricing packages.

Usage is recorded even if the response cannot be parsed or the user discards it. Raw provider usage, provider request ID, model, status, HTTP status and pricing snapshot retained. Transport failures and missing usage are unknown, not zero. No automatic provider retries. Repeating the same request retrieves its cached result, altered payload with reused ID is rejected. After browser/network timeout, a separate owner-only GET recovers the result without another paid call. Original text/audio/photos are not stored; normalized result cache cleared after 24 hours via daily WP cron. Request IDs/hashes remain for idempotency. Privacy export/erasure and user deletion cover usage tables. Diagnostic failures omit inputs/credentials.

## Verification

- Local mocked integration: anonymous and missing-nonce denial, database recomputation, replay, payload conflicts, user isolation, cost precision, timeout unknown cost, quota before provider, malformed media, batch persistence/idempotency, raw/cooked mismatch and label precedence.
- Local diary regression and full composer check pass.
- Live provider probes with synthetic input: text, artificial milk nutrition label, synthesized voice. Real API usage recorded locally. No real user images, history or measurements sent during probes. One initial short credential probe preceded the ledger installer.
- Mobile 390px browser: two-food recognition, confirmation, reload persistence; database selection; image upload and correct 250kJ/100ml ×250ml =149.38kcal,7.5g protein. No horizontal overflow.
- Physical mobile microphone, WeChat camera/recording permission behavior require user device testing; fallback keyboard speech/text retained.

Production release 20261103T003814600247Z installed with private selected AI config and schema. Production text probe successful; synthetic input only, no diary writes, one admin usage row. Anonymous API returns401 and live mobile page renders at390px without overflow. Further normalization guard validates name and state together; unique exact name/state repairs miscopied IDs (egg171287 vs yogurt171284).

Final release: `20261103T004234337804Z`; complete deployed payload matches local hashes. Production deterministic normalization corrects egg/yogurt ID confusion to171287/143kcal per100g. AI enabled, no user billing. Local browser test account and its data were deleted. Provider synthetic probes and actual request accounting passed; physical handset recording remains to be tried by the operator.
