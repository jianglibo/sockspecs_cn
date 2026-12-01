# Service-account food capture — 2026-11-04

Domestic only. Text, photo and voice messages now queue food interpretation against the existing linked site's user. Responses contain **确定记录** and **修改** links to `/cal`. Videos receive an unsupported-format explanation. An unlinked sender gets the existing official OAuth menu entry and is asked to resend after logging in; no account is silently created and no AI is charged before an owner is resolved.

## Flow and protections

- Existing encrypted/signed callback validates the receiver; message ID + app ID has a durable unique key in `sscn_food_chat`. Action Scheduler receives only a row ID. Explicit async dispatch is necessary because standard AS shutdown dispatch only runs in admin and this server's fallback cron is every five minutes.
- Queue caps: 5 messages/sender/minute and 2,000/site/day. The existing AI account/global/concurrency/budget checks and prepaid ledger still apply. No unauthenticated public processing endpoint or new billing path.
- Paid AI is never automatically retried on an uncertain outcome. Processing is claimed atomically. Message reply is claimed before sending, so an uncertain WeChat response cannot spam the user. Failed replies are logged by local row number without content or credentials.
- Text uses existing interpretation. Images are downloaded only via authenticated WeChat media IDs, bounded to 10MB/24MP and resized to 1280px before using existing image validation. PicUrl is ignored. Voice uses WeChat Recognition text when supplied, otherwise bounded AMR/Ogg download -> restricted FFmpeg subprocess -> canonical 16k mono PCM WAV -> existing metered ASR -> interpretation. No video analysis. Temporary media are removed in finally; input text/media IDs removed after processing. Draft links expire at 24h; daily cleanup purges rows; account deletion/privacy erasure also remove them.
- Owner-only, nonce-protected REST draft GET has no writes. An explicit confirm link authenticates through existing OAuth, waits for a visible document, then POSTs confirmation. GET/HTTP previews do not create entries. Link keys are random but are not authentication credentials.
- Confirm and edit reuse existing diary validation and the same per-user diary lock. Diary and draft status commit in one InnoDB transaction. Stable entry IDs, draft revision and diary revision prevent duplicate additions and stale edits. Reopening a saved draft reads latest diary values; deleted entries are not resurrected.
- Date/time derive from the message timestamp in the opening browser's offset, then freeze after save. Cross-midnight confirmation selects the original message day. UI ends on that day's overview; ordinary `/cal` continues opening today.
- Existing native WeChat hold-to-record and normal browser diary/AI flows remain intact. Menu configuration is unchanged.

## Validation

- Local WP integration `tests/food-chat.php`: actual local DB with temporary users, mocked AI and WeChat only; duplicate message/worker, one paid call, owner/nonce isolation, preview GET, OAuth destination validation, timezone, confirm/edit/idempotency, stale revisions, simulated second-write failure rollback, deletion/expiry, unlinked sender, voice transcription and resized image paths. No real message sent or AI charged.
- `tests/food-chat-js.js`: confirm/edit orchestration, hidden-page preview, saved replay, unauthenticated/expired errors, date selection.
- Existing official-account integration tests passed, including supplier notifications and menu destinations. Full composer checks passed before final deployment checks.
- 390px browser UI with mock API (no login credential): edit opened existing sheet, modified calories and returned to overview, no horizontal overflow; repeated confirmation showed existing record without reopening editor.
- Browser-tool transfer of a temporary local session cookie was blocked by automatic approval. Switched to credential-free UI mocks; temporary account and session deleted. Server integration tests cover actual persistence and authorization.
- Production capabilities checked read-only: AS, PHP GD, FFmpeg, timeout and proc_open available; existing cron is fallback only.

Physical WeChat delivery, link presentation and voice media format still require user testing. Desktop emulation cannot confirm these.

## Deployment status

User explicitly authorized production publication on 2026-11-04 (“发布吧”) after the previous approval block. Published with the standard deployment script; full Composer checks passed. Current release `20261104T005122559491Z`; rollback release `20261103T114801581583Z`.

- Post-deployment payload hashes exactly match the local intended runtime files.
- Homepage and `/cal` return HTTP 200; `/cal` loads `food-chat.js?v=20261104.1` and remains private/no-store. New JS returns 200. Anonymous draft API returns 401.
- Chat schema version 1, InnoDB storage, official-account readiness and AI readiness verified.
- No-op queue probe (action 1026, row ID 0 which cannot address a real message) completed via **Async Request**, verifying immediate wakeup independently of the five-minute cron fallback. No AI call, real diary change or outbound user message was made.
- Real WeChat text/photo/voice delivery and link presentation remain for the operator's physical-device test.
