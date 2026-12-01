# Configurable minimum pairs — domestic store

WooCommerce → Settings → Products → 选袜设置 exposes 最低购买双数.
The native WooCommerce settings save path provides permissions and nonce checks;
the custom sanitizer accepts integers 1–9999 only, retaining the previous setting
on invalid input. Option: `sscn_selection_minimum`; absent/invalid fallback is 4
for compatibility. Operator requested current minimum 6.

Product hints, selection page, draft API and server quotation/cart validation all
read SelectionCart::minimum(). No tiers, discounts, identity or price changes.
New minimum applies to unsubmitted drafts/carts, including carts created before
the change. Existing orders are untouched.

tests/selection.php exercises real WooCommerce setting saves (4→6→4), rejecting
invalid values, existing-cart revalidation, five-pair rejection, six/seven-pair
acceptance at unchanged unit prices, draft/UI minimum, and prior price/stock/
concurrency/rollback coverage. Fixtures are local and cleaned up.
Read-only production content audit found no published post/page/product wording
hardcoded to a four-pair minimum outside the dynamic component.

Deployment uses sync-code.py followed by guarded set-selection-minimum.php 6.
Changing code alone does not overwrite future administrator choices.

Deployed release `20261030T022819943608Z`; rollback code release
`20261030T001226208888Z`. Project checks passed during deployment. Live option
set to 6. Read-only checks confirmed native settings UI displays 6, server rejects
five pairs, and public product page displays 合计至少6双. No real order submitted.
