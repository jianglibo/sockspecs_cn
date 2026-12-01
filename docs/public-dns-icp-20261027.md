# Public DNS and ICP footer — 2026-10-27

Operator confirmed ICP approval and authorized these DNS-only Cloudflare records:

| Type | Name | Value | TTL |
| --- | --- | --- | --- |
| A | sockspecs.cn | 139.196.167.200 | Auto (public answer: 300 seconds) |
| CNAME | www.sockspecs.cn | sockspecs.cn | Auto |

Records created through the Cloudflare API and read back successfully. All previously
existing records, including mail and ACME records, were compared and remain unchanged.
No credentials are stored in this document or committed to Git.

The theme footer now displays 浙ICP备2024130317号-3 linked to
https://beian.miit.gov.cn/ on its own footer row. Local changes were deployed through
`tools/deploy/sync-code.py --apply`; its Composer checks passed.

- Active release: `/srv/sockspecs-cn/releases/20261027T125137111264Z`
- Previous release: `/srv/sockspecs-cn/releases/20261026T022856151193Z`
- No database, inventory, price, payment, authentication or other-service changes.

## Verification

Google public DNS-over-HTTPS returned the new A record and www CNAME/A chain.
HTTPS checks used those public DNS answers explicitly, bypassing local hosts and
proxy environment settings, with TLS certificate verification enabled. Homepage,
product `ss-s0001` and account page 8 returned HTTP 200 and the ICP footer.
www redirected to the canonical HTTPS apex. The independent web-fetch tool could
not retrieve the site; no external crawler-success claim is made.

Browser footer screenshot:
`/home/jianglibo/Documents/Codex/sockspecs-cn-icp-footer.png`.

Existing noindex settings and commerce integration gates were preserved. Public
DNS availability does not mean search indexing or payment activation is complete.
