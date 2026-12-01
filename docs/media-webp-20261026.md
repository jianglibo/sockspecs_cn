# Single-image WebP conversion — domestic store

The media details dialog and attachment edit page now expose a WebP conversion control. Authorized uploaders must also have edit permission for the specific attachment. AJAX operations require POST and an attachment-specific nonce. There is no batch or automatic-upload conversion.

JPG and static PNG use WordPress's image editor at quality 82. Dimensions and PNG alpha are preserved; registered, applicable thumbnail sizes are generated as WebP. Already-WebP and unsupported/animated formats are not converted. Animated PNG is detected before its image data is processed. Files must resolve beneath this site's uploads root.

The attachment ID, title, description, alt text, parent and product references remain unchanged. `_wp_attached_file`, MIME and attachment metadata change only after all new images are ready. Old files remain available, including direct URLs embedded in article content. No global URL replacement is performed. WordPress object caches are cleared, and new unique filenames avoid stale image URLs. An existing page-cache/CDN layer, if added later, may need separate purging.

A private `_sscn_webp_original` metadata record retains the pre-conversion attachment snapshot, including existing native edit backup records. Restore returns to that snapshot (including any crop already applied before conversion), rather than to the original camera image. Subsequent WebP edits are discarded by restore; its confirmation explains this. Old converted files remain available to existing links after restoring. Retained files consume disk space; this feature does not garbage-collect media history.

Per-attachment locking prevents duplicate tool operations. Permission, source type and snapshot checks precede commit. Encoder/thumbnail failure leaves original references intact and removes partial generated files. A durable recovery snapshot precedes attachment changes and is retained if rollback fails. Conversion statistics describe the main attached image, not the sum of thumbnails; larger outputs are explicitly noted with an option to restore.

Implementation: `sscn-commerce/includes/media-webp.php`, `sscn-commerce/assets/media-webp.js`. Development Dockerfile includes GD with JPEG/PNG/WebP support.

Validation (2026-10-26):
- `tests/media-webp.php`: 36 integration checks passed in local WordPress with GD; JPEG, PNG alpha, dimensions, thumbnails, rendered image URLs, fixed media IDs, product references, alt text, restore after metadata edit, size reporting, repeat prevention, permission denial, upload-root boundary, missing backup source and encoder failure rollback.
- Authenticated local HTTP AJAX conversion and restoration passed; anonymous requests and invalid nonces rejected; edit-page button, result sizes, and restored control verified. Temporary local attachment, draft product and user fixtures removed.
- `composer check` and JavaScript syntax checks passed. No existing live image converted automatically.

Deploy with `tools/deploy/sync-code.py --apply`, domestic only. Preserve store visibility, products, prices, stock, and all other services.

Deployed release: `/srv/sockspecs-cn/releases/20261026T022856151193Z`; rollback code release: `/srv/sockspecs-cn/releases/20261025T101727374309Z`. Live attachment editor (existing PNG ID 154) displays the conversion button; it was inspected without converting that image. Site home and shipped JavaScript return HTTP 200. Current visibility is preserved. Screenshot: `/home/jianglibo/Documents/Codex/webp-media-button.png`.
