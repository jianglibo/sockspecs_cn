# Supplier account selection — 2026-10-29

The domestic supplier edit box replaces manual comma-separated user IDs with account search and checked associated users. Search supports display name, login, email and exact verified mainland phone (including +86); contact phone/address data is not treated as a login identity. Results contain account identifiers and masked verified phone to distinguish names, exclude merged accounts and cap at 20. Search makes no binding changes. Saving uses the existing supplier user-ID relation; unchecking revokes access. Existing associations and invitations are preserved.

The authenticated AJAX endpoint requires manage_woocommerce, permission to edit the supplier and a supplier-scoped nonce. Save retains nonce checks and adds edit-post permission, validates selected IDs, rejects merged accounts, deduplicates IDs and accepts pre-deployment forms. Missing picker fields do not erase associations. No public search endpoint. No notification or live association changed by deployment.

Validation: local real-WordPress fixtures passed account/phone searches, merged-account exclusion, permission denial, checked rendering, save/deduplication, clear and invalid-nonce denial. Fixtures cleaned up. Browser verified local admin search and selecting without submitting the form. Screenshot in task outputs: supplier-user-picker.png. JavaScript syntax and deployment composer checks passed.

Deployed using existing sync script to /srv/sockspecs-cn/releases/20261029T082642178886Z. Previous release: 20261029T080819446949Z. Domestic only.
