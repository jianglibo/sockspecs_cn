const assert = require('node:assert/strict');
const { calculate, target } = require('../sscn-commerce/assets/food-math');
const catalogue = require('../sscn-commerce/data/food-reference.json');
const foods = catalogue.foods;
const state = () => ({ version:1, mode:'protein', proteinMode:'weight', weight:60, factor:.8, proteinTarget:null, calorieTarget:null, items:[{id:'174030',fixed:false,share:1,grams:100},{id:'171287',fixed:true,share:1,grams:100},{id:'172476',fixed:false,share:1,grams:100}] });
const near=(a,b,e=.03)=>assert(Math.abs(a-b)<e,`${a} ≈ ${b}`);
let s=state(),r=calculate(s,foods);assert(r.ok);near(r.protein,48);assert.equal(r.rows[1].grams,100);near(r.rows[0].grams,88.6);near(r.rows[2].grams,219.3);
s.items[0].share=3;r=calculate(s,foods);near(r.rows[0].protein/r.rows[2].protein,3,.01);near(r.protein,48);
s=state();s.items[1].grams=500;r=calculate(s,foods);assert(r.notes.some(n=>n.includes('超过')));assert.equal(r.rows[0].grams,0);assert(r.protein>48);
s=state();s.items=s.items.map(i=>({...i,fixed:true,grams:10}));r=calculate(s,foods);assert(r.notes.some(n=>n.includes('尚未达到')));
s=state();s.mode='kcal';s.calorieTarget=2000;r=calculate(s,foods);near(r.kcal,2000,.2);assert(r.protein>0);
s=state();s.items=[{id:'171413',fixed:false,share:1,grams:10}];r=calculate(s,foods);assert(r.ok);assert(r.notes.length);assert.equal(r.protein,0);assert.equal(r.rows[0].grams,0);
s.mode='kcal';s.calorieTarget=2000;r=calculate(s,foods);near(r.kcal,2000,.5);
s=state();s.proteinMode='direct';s.weight=null;s.proteinTarget=80;r=calculate(s,foods);near(r.protein,80);
for(const invalid of [NaN,Infinity,-1,0,301,null]) {s=state();s.weight=invalid;assert.equal(target(s),null);assert(!calculate(s,foods).ok);}
s=state();s.items[0].grams=NaN;assert(!calculate(s,foods).ok);
s=state();s.items.push(s.items[0]);assert(!calculate(s,foods).ok);
s=state();s.items[0].id='<script>';assert(!calculate(s,foods).ok);
s=state();s.items=[];assert(!calculate(s,foods).ok);
assert.equal(new Set(foods.map(f=>f.id)).size,foods.length);
for(const f of foods){assert(f.url.endsWith('/'+f.id+'/nutrients'));assert(f.protein>=0&&f.protein<=100&&f.kcal>=0&&f.kcal<=900);assert(f.state);}
assert.equal(foods.find(f=>f.id==='171287').unitGrams,50);
console.log('Food calculator: protein/energy allocation, fixed quantities, ratios, rounding, impossible/invalid inputs and catalogue checks passed.');

const {estimate,displayGrams}=require('../sscn-commerce/assets/food-math');
let person={weight:60,height:170,age:30,sex:'male',activity:'1.2',bodyState:'maintain'};
near(estimate(person).rest,1517.5);near(estimate(person).maintenance,1821);
assert.equal(estimate({...person,bodyState:'slim'}).calories,1910);
assert.equal(estimate({...person,bodyState:'fat'}).calories,1640);
assert.equal(estimate({...person,sex:'female'}).rest,1351.5);
assert.equal(estimate({...person,age:17}),null);
assert.equal(estimate({...person,activity:''}),null);
assert.equal(displayGrams(127.8),130);assert.equal(displayGrams(127.8,true),127.8);assert.equal(displayGrams(38.6),39);
s=state();s.items=[{id:'custom',fixed:false,share:1,grams:100}];
r=calculate(s,[{id:'custom',protein:80,kcal:400}]);assert.equal(r.rows[0].grams,60);assert.equal(r.kcal,240);
console.log('Energy estimates, practical portions and custom label calculation passed.');

assert.equal(foods.length,21);
assert.equal(foods.filter(f=>f.name==='猪里脊（瘦肉）').length,1);
assert(!foods.some(f=>/熟|烤/.test(f.state)));
assert.equal(foods.find(f=>f.id==='171287').protein,12.56);
assert.equal(foods.find(f=>f.id==='169756').kcal,365);
for(const id of ['174270','172420','172430'])assert(foods.some(f=>f.id===id));
assert(!catalogue.archivedFoods);
console.log('Raw catalogue and unique pork entry passed.');

const {estimateProtein}=require('../sscn-commerce/assets/food-math');
assert.equal(estimateProtein({weight:65,bodyState:'maintain',exerciseHabit:'low'}).grams,52);
assert.equal(estimateProtein({weight:65,bodyState:'fat',exerciseHabit:'low'}).grams,78);
for(const purpose of ['fat','slim','recomp']) {
  assert.equal(estimateProtein({weight:65,bodyState:purpose,exerciseHabit:'active'}).grams,104);
  assert.equal(estimateProtein({weight:65,bodyState:purpose,exerciseHabit:'strength'}).grams,104);
}
assert.equal(estimateProtein({weight:65,bodyState:'maintain',exerciseHabit:'active'}).grams,78);
for(const change of [{weight:NaN},{weight:0},{exerciseHabit:'yes'},{exerciseHabit:''},{bodyState:'unknown'}])assert.equal(estimateProtein({weight:65,bodyState:'fat',exerciseHabit:'active',...change}),null);
console.log('Protein estimates: goal and exercise habit, park exercise, invalid inputs.');
