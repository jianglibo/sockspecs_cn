# Supplier top entry — 2026-10-29

Moved the storefront supplier shortcut out of the account dropdown to a full-width highlighted strip directly beneath the header, with an “进入供货工作台” button. Only authenticated, explicitly linked members of an enabled private supplier see it; administrator capability alone does not show the strip. Customer and guest UI is unchanged. No provider call, polling, new script or persistent identity cache. Existing relation lookup measured 1.57 ms in one production CLI sample, not a latency guarantee.

Local integration checks cover enabled, disabled, unlinked and anonymous cases. Local browser screenshot confirms placement and button contrast. Temporary preview supplier cleaned up. Existing sync checks passed; release 20261029T110326278583Z. Read-only live rendering confirms the intended member sees the entry and an anonymous visitor does not. International site unchanged.
