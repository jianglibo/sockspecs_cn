/* Run with a Playwright page and the local or live static-tool URL. */
module.exports = async function testMd2wx(page, base) {
  const assert = (ok, message) => { if (!ok) throw new Error(message); };
  const context = await page.context().browser().newContext({ viewport: { width: 1280, height: 960 }, permissions: ['clipboard-read', 'clipboard-write'] });
  const p = await context.newPage();
  const errors = [], requests = [];
  p.on('pageerror', e => errors.push(e.message));
  p.on('request', r => requests.push(r.url()));
  try {
    await p.goto(base);
    await p.locator('#sample').click();
    assert((await p.locator('#article-title').innerText()).includes('好的排版'), 'Title extracted');
    assert(await p.locator('#preview table').count() === 1, 'Table rendered');
    await p.locator('#copy-body').click();
    let clipboard = await p.evaluate(async () => {
      const c = (await navigator.clipboard.read())[0];
      return { html: await (await c.getType('text/html')).text(), text: await (await c.getType('text/plain')).text() };
    });
    assert(clipboard.html.includes('border-bottom: 2px') && clipboard.html.includes('<table'), 'Rich clipboard retains inline styles/table');
    assert(!clipboard.text.includes('好的排版'), 'Title not duplicated in body');
    await p.locator('#copy-title').click();
    assert((await p.evaluate(() => navigator.clipboard.readText())).includes('好的排版'), 'Title copy');
    await p.locator('#theme').selectOption('ink');
    await p.locator('#font').selectOption('18');
    await p.reload();
    assert(await p.locator('#theme').inputValue() === 'ink', 'Theme restored');
    assert(await p.locator('#font').inputValue() === '18', 'Font restored');
    assert((await p.locator('#source').inputValue()).includes('好的排版'), 'Draft restored');
    await p.screenshot({ path: '/tmp/md2wx-desktop.png', fullPage: true });
    const hostile = '# 安全测试\n\n<script>window.xss=1</script>\n\n<img src=x onerror="window.xss=2">\n\n[bad](javascript:alert(1))\n\n![local](/wp-admin/)\n\n![data](data:image/svg+xml,evil)\n\n[relative](/wp-admin/)\n\n[site](https://sockspecs.cn)\n\n正文 **保留**';
    await p.locator('#source').fill(hostile);
    // Clicking before the debounce runs must copy current text, never a stale draft.
    await p.locator('#copy-body').click();
    const safe = await p.evaluate(() => ({ xss: window.xss, unsafe: document.querySelectorAll('#preview script,#preview svg,#preview iframe,#preview [onerror],#preview a[href^="javascript:"],#preview img[src^="/"]').length, html: document.getElementById('preview').innerHTML }));
    assert(!safe.xss && !safe.unsafe, 'Pasted HTML/URLs cannot execute');
    assert(!requests.some(url => url.includes('/wp-admin/')), 'Local image URLs must not be requested');
    assert(safe.html.includes('正文'), 'Current edit rendered by copy');
    await p.locator('#source').fill('# 手机预览\n\n一段简洁的正文，含有**重点**。\n\n## 小标题\n\n- 第一项\n- 第二项');
    await p.locator('#copy-body').click();
    await p.setViewportSize({ width: 390, height: 844 });
    assert(await p.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'No mobile page overflow');
    await p.screenshot({ path: '/tmp/md2wx-mobile.png', fullPage: true });
    // Clipboard denied + legacy copying unavailable: select content and report truthfully.
    await p.evaluate(() => {
      Object.defineProperty(navigator, 'clipboard', { configurable: true, value: { write: async () => { throw new Error('denied'); } } });
      document.execCommand = () => false;
    });
    await p.locator('#copy-body').click();
    assert((await p.locator('#status').innerText()).includes('未允许自动复制'), 'Clipboard denial fallback');
    assert((await p.evaluate(() => getSelection().toString())).includes('一段简洁'), 'Manual copy selection');
    p.once('dialog', d => d.accept());
    await p.locator('#clear').click();
    assert(await p.locator('#source').inputValue() === '', 'Clear source');
    await p.reload();
    assert(await p.locator('#source').inputValue() === '', 'Clear stored draft');
    assert(await p.locator('#copy-body').isDisabled(), 'Empty body cannot copy');
    assert(!errors.length, 'No browser errors: ' + errors.join(', '));
    return { passed: true, checks: ['Markdown/title/table', 'rich clipboard + styles', 'draft/settings/clear', 'unsafe HTML/URLs', 'fresh-copy debounce', 'clipboard-denial fallback', 'mobile layout'], requests: requests.length };
  } finally { await context.close(); }
};
