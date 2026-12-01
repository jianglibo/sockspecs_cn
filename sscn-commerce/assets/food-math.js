/* Pure calculation module: Uses public reference entries or the user’s private label snapshots. */
(function (root) {
  'use strict';
  const finite = (n, min, max) => typeof n === 'number' && Number.isFinite(n) && n >= min && n <= max;
  function target(s) {
    if (s.mode === 'kcal') return finite(s.calorieTarget, 100, 10000) ? s.calorieTarget : null;
    if (s.mode !== 'protein') return null;
    if (s.proteinMode === 'direct') return finite(s.proteinTarget, 1, 500) ? s.proteinTarget : null;
    return s.proteinMode === 'weight' && finite(s.weight, 20, 300) && finite(s.factor, .1, 3) ? s.weight * s.factor : null;
  }
  function calculate(s, foods) {
    const goal = target(s), byId = new Map(foods.map(f => [f.id, f]));
    if (goal === null) return { ok: false, reason: '请先填写有效的每日目标。', rows: [] };
    if (!Array.isArray(s.items) || !s.items.length) return { ok: false, reason: '请选择打算吃的食物。', rows: [] };
    if (s.items.length > 12 || new Set(s.items.map(i => i.id)).size !== s.items.length) return { ok: false, reason: '食物选择无效。', rows: [] };
    const rows = [];
    for (const i of s.items) {
      const f = byId.get(i.id);
      if (!f || typeof i.fixed !== 'boolean' || !Number.isInteger(i.share) || !finite(i.share, 1, 5) || !finite(i.grams, 0, 10000)) return { ok: false, reason: '请检查食物的数量和比例。', rows: [] };
      rows.push({ ...i, food: f, nutrient: f[s.mode] });
    }
    const fixed = rows.filter(r => r.fixed).reduce((sum, r) => sum + r.grams * r.nutrient / 100, 0);
    const remaining = Math.max(0, goal - fixed), adjustable = rows.filter(r => !r.fixed && r.nutrient > 0);
    const shares = adjustable.reduce((sum, r) => sum + r.share, 0);
    const notes = [];
    if (fixed > goal + .01) notes.push('固定用量已超过目标，其他食物自动用量为 0；请减少固定数量或调整目标。');
    if (remaining > .01 && !shares) notes.push('没有可自动分配的食物，当前固定用量尚未达到目标。');
    if (rows.some(r => !r.fixed && r.nutrient === 0)) notes.push('不含所选目标营养的食物不能自动分配，请为它设置固定用量。');
    for (const r of rows) {
      r.grams = r.fixed ? r.grams : (r.nutrient > 0 && shares ? remaining * r.share / shares * 100 / r.nutrient : 0);
      // Keep 0.1 g internally; the UI separately rounds approximate portions.
      r.grams = Math.round(r.grams * 10) / 10;
      r.protein = r.grams * r.food.protein / 100;
      r.kcal = r.grams * r.food.kcal / 100;
    }
    if (rows.some(r => r.grams > 1000)) notes.push('有食物超过 1 kg。这是数学折算量，可换一种食物或降低它的分配比例。');
    return { ok: true, goal, rows, notes, protein: rows.reduce((sum, r) => sum + r.protein, 0), kcal: rows.reduce((sum, r) => sum + r.kcal, 0) };
  }
  // These are adjustable starting points, not individual prescriptions.
  function estimate(s) {
    if (!finite(s.weight,20,300)||!finite(s.height,100,230)||!finite(s.age,18,100)||!Number.isInteger(s.age)||!['male','female'].includes(s.sex)||!['1.2','1.4','1.6','1.8'].includes(s.activity)) return null;
    const rest=10*s.weight+6.25*s.height-5*s.age+(s.sex==='male'?5:-161);
    const maintenance=rest*Number(s.activity);
    const adjustment=s.bodyState==='fat'?.9:s.bodyState==='slim'?1.05:1;
    return { rest, maintenance, calories:Math.round(maintenance*adjustment/10)*10, adjustment };
  }
  // Product starting points within reference ranges, not an exact physiological formula.
  function estimateProtein(s) {
    if (!finite(s.weight,20,300)||!['maintain','fat','slim','recomp'].includes(s.bodyState)||!['low','active','strength'].includes(s.exerciseHabit)) return null;
    const factors=s.bodyState==='maintain'?{low:.8,active:1.2,strength:1.6}:{low:1.2,active:1.6,strength:1.6};
    const factor=factors[s.exerciseHabit];
    const reason=s.exerciseHabit==='strength'?'持续做力量训练':s.exerciseHabit==='active'?(s.bodyState==='maintain'?'经常锻炼，保持当前状态':'经常锻炼，并希望增肌或减脂'):(s.bodyState==='maintain'?'活动较少，保持当前状态':'以增肌或减脂为目标，先用较高的参考量');
    return {factor,grams:Math.round(s.weight*factor),reason};
  }
  function displayGrams(n, exact=false) {
    if(exact)return n;
    if(n<10)return Math.round(n*10)/10;
    return Math.round(n/(n<100?1:5))*(n<100?1:5);
  }
  const api = { target, calculate, estimate, estimateProtein, displayGrams };
  if (typeof module === 'object' && module.exports) module.exports = api;
  else root.FoodMath = api;
})(typeof window === 'undefined' ? globalThis : window);
