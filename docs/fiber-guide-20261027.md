# Fiber percentage guide — 2026-10-27

Published the operator-approved Chinese guide at https://sockspecs.cn/?p=219 and added it to the existing guide index. Sources: tools/deploy/content/fiber-percentage.html and guarded idempotent tools/deploy/publish-fiber-guide.php. The publisher snapshots the existing index in WordPress option sscn_fiber_guide_before_20261027 and preserves other content. Existing guide publisher recognizes the new managed article so later index rebuilds retain it.

Research consulted during drafting: https://journals.sagepub.com/doi/10.1177/0040517507074816 and https://pmc.ncbi.nlm.nih.gov/articles/PMC4249026/; these studies do not establish the performance of any particular sock. No competitor links were included in the public article.

Deployment through sync-code.py --apply passed composer checks; release /srv/sockspecs-cn/releases/20261027T234133576220Z, previous /srv/sockspecs-cn/releases/20261027T125137111264Z. WordPress apply and verify succeeded; HTTPS returned 200 for the new article and guide index and both contained the new title. No changes to products, stock, checkout or visibility were intended.
