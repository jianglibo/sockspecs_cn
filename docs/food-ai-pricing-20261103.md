# AI pricing and monthly reconciliation — 2026-11-03

Domestic only. No charging, balance, invoice collection, payment, or automatic
margin changes are enabled. Admin: Tools → AI 计价与对账.

- Schema v2 adds nullable projected_cny (DECIMAL 16,8) to the usage ledger,
  plus append-only pricing policies and manual monthly invoice revisions.
- First policy is 10% target gross margin. Each provider call captures policy ID,
  margin basis points and public supplier unit prices before network dispatch.
  Projected charge = estimated cost / (1 - margin). Policies affect future calls
  only; historical pre-policy calls stay unpriced, not retroactively charged.
- Fixed-point eight-decimal calculations, sum then round each user's calendar
  month to cents. Total simulated revenue is the sum of those per-user amounts.
  Tiny-call eight-decimal rounding is still an estimate, not an Alibaba invoice.
- Month boundaries are Asia/Shanghai, converted to UTC for ledger queries.
- Manual Alibaba bill must cover this tool only. Other allocated costs are
  separate. Missing bills are blank, not zero. Unknown/missing usage remains
  unknown. Incomplete pricing suppresses simulated effective margin; open months
  are labelled provisional. Actual bill amounts do not reprice historical users.
- Changes require manage_options, nonce and matching revision; previous margin
  and bill revisions retain actor/time. No user can read the admin report.
- Privacy exports include price snapshots/projected amounts. Erasure/deletion
  still removes individual usage; reports recompute. Manual bill revisions remain.
  This is operational cost accounting, not an immutable settled financial ledger.
- Current public model tariffs remain versioned in food-ai.php. Update those
  after verifying Alibaba's pricing; each existing call retains its own snapshot.

Validation: local WP tests/food-ai-pricing.php covers fixed-point calculations,
per-user monthly rounding, unknown and legacy records, leap-month boundaries,
in-flight policy changes, history, optimistic concurrency, validation and access.
Existing tests/food-ai.php covers API nonce, idempotency, quotas, unknown usage and
food parsing. Both use mocked provider calls, no real billing.

Deployment: run ai_install() explicitly after code sync to upgrade the additive
schema; AI endpoints require schema v2 and fail closed until then. Rollback code
can ignore the additive columns/tables. Do not downgrade or erase ledger data.

Production validation: deployed release 20261103T010655346348Z; rollback release
20261103T004234337804Z. Full composer check passed via deploy. Hash comparison
before deploy confirmed exactly four AI module files differed from production.
Explicit schema upgrade succeeded (v2), default margin 1000 bps and AI ready.
Production admin renderer and /cal HTTP 200 verified. Local browser checked the
admin page at 1280px; its temporary administrator was deleted. No real AI calls,
SMS, emails, customer charges or fabricated production bills were created.
