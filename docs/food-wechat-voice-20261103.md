# WeChat JS-SDK voice input — 2026-11-03

Domestic `/cal` uses WeChat JS-SDK inside MicroMessenger. Other browsers retain bounded PCM WAV capture and the existing metered ASR. The hold-to-talk, release and slide-cancel interaction remains shared.

## Implementation

- A logged-in, nonce-protected POST `/sscn/v1/food-wechat-config` signs only exact same-origin `/cal` or `/cal/` URLs, including the original query order/escaping and excluding fragments. Foreign origins, ports, userinfo, malformed URLs and other paths are rejected. Responses are private/no-store.
- Reuse the official account's existing app credentials and token cache. Cache `ticket/getticket?type=jsapi` under a separate lock. No ticket, secret or access token is returned to clients.
- Load `https://res.wx.qq.com/open/js/jweixin-1.6.0.js` only in WeChat after login. Sign the entry URL and configure startRecord/stopRecord/onVoiceRecordEnd/translateVoice. Check recording/transcription availability before use.
- Native recording starts from the active user gesture after preparation. Pending permission results are drained if the user released/cancelled. A slow first native grant prompts a fresh hold instead of unintentionally continuing recording. Startup/stop timeouts poison that page's recorder until refresh so late callbacks cannot interrupt a newer recording.
- Native speech becomes text via `wx.translateVoice`, with length validation and timeout/error handling, then fills the existing composer. It does not call the site's paid ASR, create a wallet charge, automatically analyze nutrition or save intake. User-triggered subsequent food interpretation uses the normal metered AI path. Billing/disclosure copy reflects the two paths.
- No silent getUserMedia fallback in WeChat: failure offers keyboard speech input. Native initial/system permission prompts cannot be eliminated or verified by desktop emulation.

## Sources

Official SDK source downloaded read-only from the above Tencent URL and inspected for startRecord, stopRecord, onVoiceRecordEnd and translateVoice. The WeChat documentation URL `https://developers.weixin.qq.com/doc/offiaccount/OA_Web_Apps/JS-SDK.html` could not be retrieved by the search tool. Tencent's first-party integration guide `https://cloud.tencent.com/document/product/884/84160` documents official account credentials, JSAPI ticket caching and JS-SDK integration; no reliance on a claim that all WebViews have identical permission behavior.

## Validation

- Existing browser hold tests remain passing.
- Native SDK mock tests cover exact entry URL signing, initialization cache, press/release, short taps, cancellation/interruption, pending and slow authorization, automatic recording end, timeout poisoning and late callbacks. No getUserMedia or paid ASR is used in these tests.
- PHP signature/endpoint tests cover URL scope, nonce/login requirements, ticket caching, response fields and credential secrecy.
- Local mobile viewport integration with a mocked WeChat bridge produced one native start/stop/transcription, filled the input, and made zero browser microphone or paid ASR calls. No real user's audio or account was used.
- Physical WeChat permission persistence and recognition quality require user testing after publication.

## Production verification

Deployed domestic release `20261103T113032921282Z`; rollback `20261103T111955690775Z`. The standard deployment's full checks passed and the payload hash comparison is clean. An authenticated server REST invocation with the real official-account configuration returned HTTP 200 and a valid JS-SDK signature; no token/ticket/secret was exposed. Anonymous HTTP POST returned 401. Live `/cal` serves version `20261103.10`, and ordinary browser access does not load the WeChat SDK. No real audio recognition, paid AI invocation or user diary mutation was performed.
