/* Calendar-day arithmetic: missing days are omitted, never filled or counted as zero. */
(function(root){
  'use strict';
  const dayMs=86400000;
  function day(s){
    if(typeof s!=='string'||!/^\d{4}-\d{2}-\d{2}$/.test(s))return null;
    const n=Date.parse(s+'T00:00:00Z');
    return Number.isFinite(n)&&new Date(n).toISOString().slice(0,10)===s?n/dayMs:null;
  }
  const date=n=>new Date(n*dayMs).toISOString().slice(0,10);
  function series(entries,end,days=30){
    const last=day(end);if(last===null||!Number.isInteger(days)||days<1||days>366)return [];
    const map=new Map(entries.filter(e=>day(e.date)!==null&&typeof e.kg==='number'&&Number.isFinite(e.kg)&&e.kg>=20&&e.kg<=300).map(e=>[day(e.date),e.kg]));
    const out=[];
    for(let d=last-days+1;d<=last;d++){
      let total=0,count=0;for(let k=d-6;k<=d;k++)if(map.has(k)){total+=map.get(k);count++;}
      out.push({date:date(d),kg:map.get(d)??null,average:count?total/count:null,count});
    }
    return out;
  }
  const api={day,date,series};if(typeof module==='object'&&module.exports)module.exports=api;else root.WeightMath=api;
})(typeof window==='undefined'?globalThis:window);
