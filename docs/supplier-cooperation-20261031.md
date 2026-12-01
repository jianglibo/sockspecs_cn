# Supplier cooperation page — 2026-10-31

Approved copy published as a normal WordPress page, slug supplier-cooperation,
title 寻找认真做袜子的合作伙伴. Footer entry 供应商合作 appears beside 关于索克派
only when the page is published. Main navigation and private supplier portal
are unchanged. Public contact uses hello@sockspecs.cn and existing support page.

Sources: tools/deploy/content/supplier-cooperation.html;
tools/deploy/publish-supplier-cooperation.php. Publisher is staff CLI/domestic-only,
refuses unmanaged existing slug, verifies repeat runs, and never overwrites later
admin edits. Creates no supplier users or access grants.

Local rendered HTML checked for approved sections, resolved support link and
footer target (local page 1134). Deploy uses existing sync-code script and its
project checks, followed by explicit content publisher.

Deployed release 20261031T011234793737Z, prior 20261031T005904029146Z.
Production page ID 237. Public page and homepage footer HTTP checks passed;
contact mailto and support page 158 retained. No private supplier data published.
