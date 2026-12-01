# Bound phone in the domestic user list

The user list had no custom columns; phone identities already existed in the private authentication table. Added a read-only 绑定手机号 column immediately after email. It reads provider `phone` from the existing identity table, displays normalized mainland numbers without +86, and shows 未绑定 when absent. Delivery/billing phone fields are not treated as account bindings. No identity or user data migration.

The column requires list_users; individual values additionally require edit_user for the target account. Output is escaped. Local `tests/admin-user-columns.php` passed for staff display, missing binding, billing-only user, ordinary/anonymous denial, preserving other columns, and immediate removal after unbinding. Fixtures are removed and no messages sent.

Before deployment, all files in the sync payload were compared by SHA-256 against the production release: 1,031 identical files, one new column module, and one modified bootstrap whose sole difference is the require_once for that module. No payment or other historical changes are introduced. Standard domestic sync includes full composer checks.
