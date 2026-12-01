# AI prepaid wallet — domestic only (2026-11-03)

User approved a one-time small allowance, prepaid custom amounts below ¥100 and no automatic renewals. Implemented ¥2 welcome credit per account; ¥1–99.99 top-ups with ¥5/10/20/50 shortcuts. Entry: `/cal#ai-wallet` or More → AI余额. No retroactive debit of pre-launch usage.

## Money and limits

Immutable ledger in 1e-8 CNY units, InnoDB transactions and a database mutex. A unique event identifies each welcome credit, verified recharge, usage debit and refund. Reserve a conservative maximum before calling the provider; settle actual reported usage at the saved pricing policy and release the difference. Existing gross-margin formula is cost/(1-margin), currently default 10%. No per-call cent rounding. Model prices are from https://help.aliyun.com/zh/model-studio/model-pricing ; image bound follows https://help.aliyun.com/en/model-studio/vision . Public rates are estimates of supplier cost; actual account discounts are reconciled in the existing AI pricing admin, never retroactively billed to the user.

User balance and whole-site rolling 24-hour provider-cost cap (initial ¥10, editable) are checked before any provider HTTP. Unknown usage retains reservations, including across dates. Above-bound cost pauses new AI calls; users are never debited beyond their reservation. Admin Tools → AI余额与充值 can inspect balances, set budget/pause and resolve unknown calls after checking provider records. Ordinary food search and manual records remain available. Monthly projection appears after seven elapsed days, from up to 30 days of ledger usage; it is an estimate.

## Orders

Hidden virtual simple product; dedicated orders use existing WeChat/Alipay gateways. No cart clearing, merchandise minimum, address, shipping, coupon, referral reward or supplier allocation. A paid recharge does not consume first merchandise-order eligibility. Server-verified provider transaction, matching amount/currency/customer and paid date are required before credit. Browser return alone never credits money. Duplicate callbacks and retries share unique ledger events. Recovery cron and return-page checks repair interrupted credit; polling is bounded to a recently initiated recharge. No unattended real test payment was made.

Refunds are handled by staff: first check unused paid funds and any holds; return money through provider, then record the corresponding WooCommerce refund. Each native refund record reverses credit once. Gift credit is nonrefundable. No automatic refund gateway, expiry or renewal was added. Financial and associated usage rows survive diet-data erasure; WordPress privacy export includes ledger entries. Account merge is temporarily blocked for accounts with wallet ledger entries, preventing accidental balance loss or repeat grants.

## Validation

Local provider-mocked wallet integration: recharge bounds, duplicate submission/payment/refund, wrong amounts and cross-user status, precise usage deductions, insufficient balance before HTTP, retained unknown cost, global cap, privacy retention, referral and supplier exclusion. Separate PHP processes verified only one competing reservation succeeds. Existing food AI and pricing suites pass. Domestic referral lifecycle/concurrency passes (71 checks); its old four-pair fixture was updated to use the current configurable minimum. Composer checks and mobile/desktop UI checked before deployment. Live mobile WeChat/Alipay recharge remains an operator test; no paid test, SMS or email was initiated.

Deployment uses `tools/deploy/sync-code.py --apply`, then admin WP-CLI `tools/deploy/enable-food-wallet.php apply`; installer is domestic-only and idempotent. It creates only new ledger/hold tables, options and the hidden virtual product. Existing purchase and AI usage data is preserved. Deployment release/verification noted below after rollout.

## Deployment result

Deployed domestic release `20261103T041159402869Z`; prior release `20261103T023536982670Z`. Installer reported wallet_ready=true, ai_ready=true, hidden virtual product #242, rolling cost limit ¥10, paused=false. Local/remote payload hashes match. Home and /cal return 200; unauthenticated wallet API returns 401; direct virtual-product access redirects to /cal#ai-wallet. Mobile 390px and desktop 1280px have no horizontal overflow. Read-only gateway checks: desktop WeChat+Alipay, ordinary mobile Alipay, WeChat browser WeChat. These are availability checks, not completed live payments. Temporary local UI/race accounts and ledger rows were removed.
