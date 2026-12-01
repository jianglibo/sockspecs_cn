const assert=require('node:assert/strict'),M=require('../sscn-commerce/assets/diary-math');
const day={type:'rest',targets:{rest:1800,training:2100,protein:104},entries:[{kcal:1000,protein:70},{kcal:900,protein:40}]};
assert.equal(M.summary(day).energyRemaining,-100);assert.equal(M.summary(day).proteinRemaining,0);
assert.equal(M.summary({...day,type:'training'}).energyRemaining,200);
assert.equal(M.summary({...day,entries:[{kcal:200,protein:null}]}).proteinRemaining,null);
assert.equal(M.summary({...day,targets:null}).energyRemaining,null);
assert.equal(M.summary({...day,entries:[]}).energyRemaining,1800);
assert.equal(M.summary({...day,entries:[{kcal:0,protein:0}]}).unknown,0);
console.log('Daily totals, both day types, over-target, missing protein and empty records passed.');

assert.equal(M.summary({...day,targets:{rest:2000,training:2400,protein:100},entries:[{kcal:1600,protein:80}]}).energyRemainingPercent,20);
assert.equal(M.summary({...day,targets:{rest:2000,training:2400,protein:100},entries:[{kcal:2100,protein:80}]}).energyRemainingPercent,-5);
assert.equal(M.summary({...day,entries:[]}).energyRemainingPercent,100);
assert.equal(M.summary({...day,entries:[{kcal:1800,protein:104}]}).energyRemainingPercent,0);
assert.equal(M.summary({...day,targets:null}).energyRemainingPercent,null);
assert.equal(M.summary({...day,targets:{rest:0}}).energyRemainingPercent,null);
assert.equal(M.summary({...day,type:'training',targets:{rest:2000,training:2400,protein:100},entries:[{kcal:1200,protein:null}]}).energyRemainingPercent,50);
console.log('Dynamic percentages use the selected day target; over-target, empty and unset targets passed.');
