'use strict';
const assert=require('node:assert/strict'),p=require('../sscn-commerce/assets/food-portions.js'),data=require('../sscn-commerce/data/food-portions.json');
const food=id=>({state:'测试',portion:data[id]});
assert.equal(p.grams(food('172217'),250,'ml'),257.5);
assert.equal(p.grams(food('172217'),100,'g'),100);
assert.equal(p.grams(food('171287'),2,'个'),100);
assert.equal(p.grams(food('173944'),.5,'根'),59);
assert.equal(p.config(food('171413')).quantity,10);
assert.equal(p.config({}).quantity,100);
assert(Number.isNaN(p.grams(food('172217'),250,'个')));
assert(Number.isNaN(p.grams(food('172217'),0,'ml')));
assert.match(p.label(food('172217'),250,'ml'),/250 ml（约 257.5 g）/);
for(const portion of Object.values(data)){assert(portion.quantity>0);assert(portion.gramsPerUnit>0);assert(portion.shortcuts.includes(portion.quantity));}
console.log('Food portion conversion checks passed.');
assert.equal(p.grams(food('172430'),20,'颗'),20);
assert.equal(p.grams(food('170572'),20,'颗'),32);
assert.equal(p.grams(food('170563'),1,'颗'),0.1);
assert.equal(p.grams(food('170563'),5,'颗'),0.5);
assert.equal(p.grams(food('170187'),4,'半瓣'),8);
