# WeChat UnionID observation capture

Requested by the operator to compare website QR login and official-account login before any account unification.

- OAuth exchange returns only validated OpenID, optional validated UnionID, and a fixed acquisition status. OAuth tokens and profile data are not retained.
- Prefer UnionID in the code/token response. If absent, query sns/userinfo only when the issued token scope includes snsapi_login or snsapi_userinfo. Require matching OpenID and successful API response before accepting UnionID.
- Preserve current authorization scopes; official snsapi_base may not supply UnionID. Record not_returned instead of fabricating an identifier or silently requesting broader permission.
- After normal identity resolution, record a private per-user/per-AppID observation at _sscn_wechat_union_observation_<SHA256 AppID>, with unionid, status, observed_at. Under the existing identity lock, require that the observed OpenID belongs to that user's application binding. Missing or invalid latest responses clear the last observation value to prevent a stale positive comparison.
- No UnionID-based account lookup, merging, rebinding, order migration or public display. Existing users #3 and #4 are untouched until they sign in; the observations themselves do not unify them.
- The operator must sign out and sign in once with each flow after deployment; compare nonempty returned UnionIDs privately. A missing UnionID is not a mismatch. A real completed authorization is necessary to validate provider behavior.

Validation: local mocked OAuth integration covers token response, permitted profile fallback, base-scope absence, mismatched OpenID, API errors, malformed UnionID, unrelated account rejection, token exclusion, and identical UnionIDs retaining separate accounts. Full deployment checks run through the existing sync script.

Deployed release: /srv/sockspecs-cn/releases/20261028T231957512749Z; previous release retained for rollback. Local commerce-login integration and full sync checks passed. Post-deploy public routing still uses official OAuth for MicroMessenger and QR OAuth for external browsers. WordPress remains 7.1.4. Real UnionID comparison awaits operator logins.
