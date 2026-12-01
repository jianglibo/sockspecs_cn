# Domestic checkout contact and address — 2026-10-30

Requested scope: require a delivery contact phone; no login binding, SMS check,
identity lookup or phone autofill changes. Street, city and province were already
required. Supplemental address line 2 remains optional (a complete address may
be entered in line 1).

Use WooCommerce's native `woocommerce_checkout_phone_field=required` option,
set by `tools/deploy/require-checkout-phone.php apply`. The script snapshots the
old option once; it does not change customer or order data. Checkout Blocks and
server address validation both consume this setting.

`sscn-commerce/includes/address-format.php` replaces only the CN country format:
country, province/city/street/building/unit/room, company, name, postcode.
Previously WooCommerce placed address_2 before address_1. The filter is shared by
Checkout Blocks summaries, order/email addresses and supplier addresses. Stored
address fields are unchanged; no historical addresses are rewritten.

Validation: local `tests/checkout-address.php` passed against real WooCommerce,
using unsaved order objects: billing/shipping phone required, missing phone
rejected server-side, complete address accepted, room line optional, CN format
orders building before room. No payments, orders, SMS or emails created.
A correctly formatted but mistyped phone cannot be detected by these checks.

Deployment: existing sync script passed lint, standards and regression checks;
release `20261030T001226208888Z`, prior `20261029T234200030877Z`.
Applied native phone setting on production through the guarded staff CLI script.
