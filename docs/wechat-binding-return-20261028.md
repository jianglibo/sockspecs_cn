# WeChat identity verification return — 2026-10-28

Reproduced the reported return to the account dashboard: login_url() supplied an
unencoded nested URL to WordPress add_query_arg(). A return URL ending in
`?page_id=8&sscn-bindings=1` was parsed as next=`...?page_id=8`, with
sscn-bindings mistakenly becoming a parameter of the OAuth-start URL.

Encode the complete validated next value before constructing that URL. For
already-authenticated binding/reauthentication callbacks, explicitly choose the
binding endpoint after the existing session/browser/identity checks. This also
handles previously issued states with a truncated next value. Ordinary sign-in,
checkout and supplier return rules remain in login_destination(). No identity
checks or recent-verification requirements were removed.

Validation: local commerce-login integration passes nested query/fragment
roundtrips, external redirect rejection, old truncated callback destinations,
ordinary login and checkout destinations, browser/state expiry/replay and mock
OAuth exchange. Local identity suite passes the full add-email intent -> WeChat
identity reauth -> binding destination -> email editor -> verified email binding
sequence, without restarting the original operation. No real WeChat provider call
or verification message sent. The operator performs the real scan.

Deployed after composer check passed: `20261028T052642847237Z`, rollback
`20261028T051748726866Z`. Live login.php hash matches tested local file; a read-only
WP runtime check confirms the full nested URL roundtrip and canonical binding
callback destination. Public account page returns 200. No customer data changed.
