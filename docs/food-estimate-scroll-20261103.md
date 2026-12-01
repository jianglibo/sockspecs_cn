# Mobile estimate feedback — 2026-11-03

A successful explicit “估算我的目标” click now focuses the results heading without invoking the keyboard and scrolls the existing panel to the reference targets. The scroll helper accepts an optional ending element; on short screens the Save button is included even when the whole results block cannot fit. Other callers retain their previous behavior. Invalid estimates keep the visible validation message and current position; ordinary field-change recalculations do not scroll. No formula, persistence or schema change.

Local browser checks:390×700 and320×568 both show Save after valid estimation; invalid inputs leave scrollTop unchanged and retain button focus. Valid reference values unchanged (65kg,170cm,35,male,active =>1670 kcal rest,104g protein). No horizontal overflow. Deployment uses the required sync-code checks and three-file allowlist (diary JS, panel JS, template).

## Deployment verification

Deployed domestic release `20261103T105928627449Z`; rollback `20261103T050348974274Z`. Official deployment checks passed. Live anonymous 390×700 viewport verified asset version `20261103.8`, focus on `dg-results-heading`, and Save button fully visible (top 583.69, bottom 631.28). No goals were saved to a production account. Post-deployment payload scope comparison returned no differences.
