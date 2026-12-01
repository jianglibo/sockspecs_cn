# Measurement date validation uses the store timezone

The shape editor defaults its date using the store timezone (Asia/Shanghai), but
claim validation compared against UTC. From midnight through 07:59 China time,
a valid local date was rejected as future. Validator now uses the same
`current_time('Y-m-d')` as the editor. Date syntax, calendar validity, and future
date rejection remain enforced.

Validation: reproduced the failure locally at 2026-10-24 22:45 UTC / 2026-10-25
06:45 Asia/Shanghai with the native shape editor integration test. After the fix,
site-local today saves successfully; tomorrow, impossible dates, missing dates,
and other invalid inputs still fail. All shape editor integration cases pass,
including native save and unchanged stock/prices. Test-only fixtures are removed.

No live product measurements are fabricated or resubmitted. The user can retry
saving their existing form without changing today's date.

Deployed using the existing sync script as release `20261024T224703561236Z`.
Composer checks passed. Read-only live validation accepts `2026-10-25`, rejects
`2026-10-26` and `2026-02-30`. Public product endpoint returns HTTP 200.
