# S0003 / supplier 364: two sales sizes

Operator approved changing lilac L (EU 40–43) to L (EU 39–44) and removing
the old size option. The migration preserves the existing variation ID and
commercial data; it does not delete the lilac color. Parent size options and
any old default are normalized as well.

`tools/deploy/normalize-s0003-size.php` supports plan/apply/verify, is restricted
to the domestic site and administrators, and retains a private baseline option.
Current claims receive audited revisions with the new size label; their values,
measurement dates and evidence remain unchanged. Historical claim versions
retain their original labels. This is an operator-approved sales label change,
not a claim that the supplier verified a new fit range.

Tested apply and repeat verification locally: only M (EU 35–39) and L (EU 39–44)
remain, weight summary has two rows, no SKU, price, stock, status or stored
WooCommerce weight changes. The existing deployment script runs standard checks.

Deployed release `20261024T225651373269Z`, then applied to live parent 55 / lilac
variation 67. Seven current claim labels revised. Repeat verification reports
zero pending changes. Browser confirms two weight rows (61 g M, 68 g L), two
dimension rows, and lilac under L (EU 39–44).
