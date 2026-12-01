(function(root){
  'use strict';
  const fallback={quantity:100,unit:'g',gramsPerUnit:1,shortcuts:[50,100,150,200],note:''};
  function config(food){return food?.portion||fallback;}
  function grams(food,quantity,unit){const p=config(food);if(!Number.isFinite(quantity)||quantity<=0||!['g',p.unit].includes(unit))return NaN;return Math.round(quantity*(unit==='g'?1:p.gramsPerUnit)*1000)/1000;}
  function label(food,quantity,unit){const g=grams(food,quantity,unit);return quantity+' '+unit+(unit==='g'?'':'（约 '+g+' g）')+' · '+food.state;}
  const api={config,grams,label};if(typeof module==='object'&&module.exports)module.exports=api;else root.FoodPortions=api;
})(typeof window==='object'?window:globalThis);
