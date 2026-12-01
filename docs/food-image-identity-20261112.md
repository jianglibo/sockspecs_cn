# Captionless photo recognition fix — 2026-11-12

Production logged Food identity conflicts with input on 2026-11-12. The recent identity guard required sourceName and origin even for photo-only inputs. A missing/misclassified provenance field or a different visual description could therefore reject an otherwise usable result, despite there being no user text to compare.

For validated image input without a caption, use the recognized name as identity; do not require sourceName/origin or compare model-generated descriptions to each other as if they were user text. Keep name, numerical bounds, nutrition consistency, catalogue name/state checks, metering and user confirmation intact. Text/transcription identity protection is unchanged. Captioned images retain the existing provenance rules; visual recognition accuracy still depends on the model. Clarify image-only sourceName semantics in the prompt. No customer records modified.

Validation: tests/food-identity.php covers missing, empty, mismatched or incorrectly labeled photo provenance, plus retained text/caption conflicts. tests/food-ai.php exercises the image endpoint with a valid PNG and mocked malformed provenance response. tests/food-chat.php verifies official-account image/transcription flows. All passed; no real AI call or outbound notification sent. The user's original photo was not retained/replayed. Deployment scope is food-ai.php only.

Published release `20261112T021159598711Z`; rollback `20261110T234819130609Z`. Required deployment checks passed. Post-deployment hashes match; read-only production probes accepted captionless image results without provenance fields and rejected conflicting text names. `/cal` HTTP 200.
