# Domestic comparison crawl controls — 2026-12-01

The domestic store has the same combinatorial `pc_compare` navigation risk as
other parameter-based catalogs, although the inspected ten-minute traffic sample
had no ClaudeBot/GPTBot requests and no PHP overload. No emergency rate limit
was added.

Comparison-state responses now receive WordPress `noindex`, including empty and
malformed state. Comparison controls and state-bearing catalog, product-heading,
pagination and language links use `nofollow`. Normal product URLs remain
followable. A WordPress `robots_txt` filter appends a wildcard comparison-state
exclusion, preserving existing WooCommerce exclusions and the native sitemap.
The existing Nginx `/robots.txt` rewrite needs no change.

There is no persistent cache, database migration, inventory reset or change to
payments, customer identities or publication permissions. International project
files and services are outside this deployment. Crawlers may cache robots rules;
these signals do not guarantee immediate compliance.

Validation: full domestic Composer lint/style/test suite, 12 crawl-control
regressions and deployment-route rollback tests. Deployment payload comparison
against the active release found exactly four intended plugin file changes,
with no missing or additional payload files. Release uses the existing atomic
sync workflow and retains its previous release for rollback.

Deployed release: `/srv/sockspecs-cn/releases/20261201T121953069870Z`.
Rollback release: `/srv/sockspecs-cn/releases/20261112T021804672764Z`.
Post-release manifest matches local deployment source exactly. Public HTTPS
robots exclusion and retained WooCommerce rules passed; origin XML sitemap,
normal sock product indexing, valid/empty/malformed state noindex passed.
All 31 state-bearing catalog links and both comparison-page links were nofollow.
The sampled sock product template rendered no comparison-state links. Nginx,
PHP-FPM and MySQL were active. Live checks are saved in
`tests/crawl-controls-live.py`; run over SSH using root on claw-host, not locally.
The first Store API result is an AI-credit product redirecting to `/cal`; live
checks deliberately select a variable sock product instead. No live order,
payment or account mutation tests were performed.
