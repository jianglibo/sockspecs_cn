# Domestic navigation simplification

Removed the standalone 自由选袜 primary menu entry at the operator's request. The page, product selection links, saved selections and cart behavior remain unchanged. The selection setup script no longer recreates the menu entry.

Deployment: existing tools/deploy/sync-code.py --apply, followed by the guarded remove-selection-menu.php updater. The updater snapshots each removed menu item in a non-autoloaded option and verifies it is absent.
