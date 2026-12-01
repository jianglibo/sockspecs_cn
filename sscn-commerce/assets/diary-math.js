(function(root){
  'use strict';
  function summary(day){
    const kcal=day.entries.reduce((n,e)=>n+e.kcal,0),protein=day.entries.reduce((n,e)=>n+(e.protein??0),0),unknown=day.entries.filter(e=>e.protein===null).length;
    const energyGoal=day.targets?.[day.type]??null,proteinGoal=day.targets?.protein??null;
    return {kcal,protein,unknown,energyGoal,proteinGoal,energyRemaining:energyGoal===null?null:energyGoal-kcal,energyRemainingPercent:Number.isFinite(energyGoal)&&energyGoal>0?(energyGoal-kcal)/energyGoal*100:null,proteinRemaining:proteinGoal===null||unknown?null:Math.max(0,proteinGoal-protein)};
  }
  const api={summary};if(typeof module==='object'&&module.exports)module.exports=api;else root.DiaryMath=api;
})(typeof window==='undefined'?globalThis:window);
