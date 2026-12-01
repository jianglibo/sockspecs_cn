# UnionID login identity and removal of empty duplicate

Operator requested deletion of the newly created official-account user #4, without merging, and a unique UnionID identity. Prior read-only provider probe confirmed the official-account UnionID matches website user #3's captured UnionID.

## Login rules

Use existing sscn_auth_identities with provider wx_union. Its UNIQUE(provider, subject_hash) index enforces one owner per UnionID in this domestic site's configured WeChat platform; UNIQUE(user_id, provider) prevents multiple UnionIDs on one customer. The existing identity lock serializes resolution/creation. Keep AppID/OpenID identities for each application. Accept UnionID only from server-side verified OAuth responses, never browser input or arbitrary profile claims.

A newly encountered application OpenID with a known UnionID attaches to the same customer. Conflicting existing customer IDs, changed UnionID or changed same-app OpenID fail without merging or replacing identity. New accounts require UnionID in the public callback to avoid creating another duplicate when provider data is absent; existing exact OpenID login remains available. Explicit binding/reauthentication protections remain in force. Final WeChat unlink removes UnionID ownership, so unlink cannot leave a hidden login route. Failed new identity writes remove the new orphan user.

Official-account requests now use snsapi_userinfo so authorized sns/userinfo fallback can obtain UnionID even where the token response lacks it. Consent may be shown by WeChat. Profile content and OAuth tokens are discarded; only identifiers and capture status are saved. Website scope remains snsapi_login. In-flight old-scope callbacks without UnionID cannot create a new user.

## Operations

Back up domestic DB before deletion. Under account and identity locks, recheck #4 has no orders, email, phone, supplier relation, referral records, authored content or payment tokens. Validate same UnionID using the official user/info API and #3's private website observation. Register the proven UnionID owner as #3, delete #4 using WordPress API, invalidate #4 sessions and remove its empty selection/session records. Do not transfer #4's OpenID; next real official-account login will attach it through UnionID. Existing #3 orders and bindings are retained.

## Validation

Local mocked login tests cover cross-app account reuse, unique database index rejection, known-user login without UnionID, missing-UnionID no-create, existing account conflicts, binding takeover rejection, same-app mismatch, changed UnionID, and final unlink. Account binding regression suite passes. Existing deployment script runs full checks. Real user login remains operator-tested.

## Completed deployment and maintenance

- Release: `/srv/sockspecs-cn/releases/20261029T000513826588Z`; previous release retained.
- Verified private database backup: `/var/backups/sockspecs-cn/union-delete-user4-20261029/database.sql.gz`. SHA-256: `0c11d4be93df2804247d681406872a82024930b400d8653604dd907d6c4222ee`.
- Fresh provider probe confirmed official UnionID equals website user #3 UnionID. Empty customer #4 deleted through WordPress API. UnionID ownership registered to #3; target user metadata and order IDs unchanged. No source OpenID transferred.
- Public routing checked: MicroMessenger → official OAuth `snsapi_userinfo`; other browser → website QR `snsapi_login`, correct callback and state cookie. Real WeChat login remains for user verification.
