# Hold-to-record food input — 2026-11-03

The domestic `/cal` recorder now uses hold-to-talk, release-to-transcribe. It retains the existing WAV upload, ASR quota/billing and text review flow; no automatic extra nutrition request or intake save is added. This change does not switch to WeChat JS-SDK or claim to remove WebView permission prompts.

- Pointer capture handles release outside the button; slide up 64px to cancel (sliding back restores submission).
- Touch/mouse fallback for older embedded browsers, Space/Enter hold/release and Escape cancellation.
- Under 600ms recordings are discarded without ASR; the 60s cap ends a valid recording once.
- First unknown/prompt permission acquisition warms up and releases the stream, asking the user to press again. Late permission responses cannot revive a released gesture.
- Hidden page, window blur, pagehide, pointer cancellation and unexpected device stop cancel capture. Tracks are stopped immediately, and decode contexts closed after processing.
- Other composer actions are unavailable while acquiring/recording/converting; active or finishing capture prevents duplicate requests.

## Validation

`node tests/food-hold-record.js` tests hold/release, cancellation/undo, short taps, first permission, late acquisition, all interruption events, keyboard, time limit and legacy touch fallback. It verifies no cancelled ASR calls and no retained streams/contexts. Included in composer checks.

Browser integration on local `/cal` used mocked capture and ASR, no real microphone, billing or saved intake. A 1-second hold populated the textarea with the mock transcript on release and released the track. At 320×568, slide cancellation produced zero ASR requests and no horizontal overflow. Physical WeChat device behavior requires user confirmation.

## Release

Deployed `20261103T111433202299Z`; rollback `20261103T105928627449Z`. Official deployment passed composer checks. Live anonymous 320×568 inspection confirmed asset version `20261103.9`, hold label, pointer touch-action and no overflow. Payload hash comparison has no differences. No production recording or paid AI call was made.
