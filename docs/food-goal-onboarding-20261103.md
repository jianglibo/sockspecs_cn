# Goal setup empty state — 2026-11-03

User requested guidance instead of “已摄入 0 / 未设目标 千卡”. The overview now replaces unconfigured meters with a concise setup card and primary “设置目标” button opening the existing sheet. Saving goals hides the card and shows normal meters/percentages. Recording before setup remains possible; the card shows recorded totals and saving targets preserves existing entries. A historical date without a target snapshot explicitly says so, without implying that changing current settings edits history. No goal algorithms, database fields or saved data changed.

Local mobile guest browser checked: unset state hides meters; button opens setup; 300 kcal/10 g recorded first remains after direct 2000/2400 kcal/100 g targets are saved; overview displays1700 kcal/85% remaining. No overflow at390px. Required deployment checks run by sync-code.py. Only template, diary JS and CSS are in deployment scope.

Release `20261103T050348974274Z` deployed; rollback `20261103T045803744207Z`. Required checks passed; live anonymous /cal shows setup card, hides empty meters, and setup opens/closes correctly at320px. Payload hashes match. No production user data changed.
