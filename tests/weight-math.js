const assert=require('node:assert/strict');
const {day,date,series}=require('../sscn-commerce/assets/weight-math');
assert.equal(day('2025-02-29'),null);assert.equal(day('2024-02-29')+1,day('2024-03-01'));assert.equal(day('2026-1-1'),null);
const entries=Array.from({length:10},(_,i)=>({date:date(day('2026-10-25')+i),kg:60+i}));
let points=series(entries,'2026-11-03',10);
assert.equal(points[6].average,63);assert.equal(points[6].count,7);
assert.equal(points[7].average,64);assert.equal(points[9].average,66);
assert.equal(points[0].average,60);assert.equal(points[0].count,1);
// Calendar days, not the last seven entries; no invented zero/carry-forward measurements.
points=series([{date:'2026-10-01',kg:60},{date:'2026-10-07',kg:66},{date:'2026-10-20',kg:70}],'2026-10-20',20);
assert.equal(points[6].average,63);assert.equal(points[6].count,2);assert.equal(points[7].average,66);
assert.equal(points[13].average,null);assert.equal(points[18].average,null);assert.equal(points[19].average,70);
assert.equal(points[7].kg,null);
// Past visible-range boundary still contributes six look-back days.
assert.equal(series(entries,'2026-11-03',1)[0].average,66);
// Edits and deletions change every overlapping window, no stored stale aggregates.
let changed=entries.map(e=>({...e}));changed[3].kg=77;
assert.equal(series(changed,'2026-10-31',1)[0].average,65);
assert.equal(series(entries.filter((_,i)=>i!==3),'2026-10-31',1)[0].average,63);
assert.equal(series([],'2026-11-01',30).filter(p=>p.average!==null).length,0);
assert.equal(date(day('2026-12-31')+1),'2027-01-01');
assert.equal(series([{date:'2026-03-07',kg:60},{date:'2026-03-08',kg:62}],'2026-03-09',1)[0].average,61);
console.log('Weight: daily rolling windows, sparse records, gaps, leap dates, edits, deletion and visible-boundary look-back passed.');
