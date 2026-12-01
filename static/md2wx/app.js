/* Browser-only editor. Do not add analytics, upload endpoints or CDN dependencies. */
(() => {
  'use strict';
  const $ = id => document.getElementById(id);
  const source = $('source'), preview = $('preview'), status = $('status');
  const key = 'sscn-md2wx-draft-v1', limit = 100000;
  source.maxLength = limit;
  if (!window.markdownit || !window.DOMPurify) {
    status.textContent = '排版组件加载失败，请刷新页面重试。';
    return;
  }
  const md = window.markdownit({ html: false, linkify: false, typographer: false, breaks: false });
  // Strip unsafe/relative URLs in the inert sanitizer document, before parsing into
  // a live-document element: detached <img> elements can already start requests.
  DOMPurify.addHook('afterSanitizeAttributes', node => {
    if (node.tagName === 'IMG' && !/^https:\/\//i.test(node.getAttribute('src') || '')) node.removeAttribute('src');
    if (node.tagName === 'A' && !/^https?:\/\//i.test(node.getAttribute('href') || '')) node.removeAttribute('href');
  });
  const sample = '# 好的排版，让阅读更轻松\n\n文章不必复杂。清楚的标题、适当的留白和**值得强调的重点**，就能帮助读者理解内容。\n\n## 从一段文字开始\n\n把 Markdown 粘贴到左侧，就能看到排版效果。段落之间留一个空行。\n\n> 引用可以放一段补充说明，让正文保持连贯。\n\n### 发布前检查\n\n- 标题是否简洁\n- 图片是否清楚\n- 链接是否可用\n\n| 内容 | 建议 |\n| --- | --- |\n| 正文 | 字号适中，段落清晰 |\n| 图片 | 检查公众号编辑器中的显示 |\n\n1. 复制标题\n2. 复制正文\n3. 在公众号编辑器中粘贴并检查\n\n---\n\n支持 `行内代码` 和代码块：\n\n```js\nconst message = "Hello";\nconsole.log(message);\n```';
  let title = '', timer;
  function settings() {
    return { source: source.value, theme: $('theme').value, font: $('font').value, leading: $('leading').value };
  }
  function save() {
    try {
      localStorage.setItem(key, JSON.stringify(settings()));
      $('save-state').textContent = '草稿已保存到当前浏览器';
    } catch (_) { $('save-state').textContent = '浏览器无法保存草稿，请勿关闭页面'; }
  }
  function render() {
    const raw = source.value.slice(0, limit);
    const clean = DOMPurify.sanitize(md.render(raw), {
      ALLOWED_TAGS: ['p','h1','h2','h3','h4','h5','h6','strong','em','s','blockquote','ul','ol','li','a','img','hr','br','pre','code','table','thead','tbody','tr','th','td'],
      ALLOWED_ATTR: ['href','src','alt','title','start'],
      ALLOW_DATA_ATTR: false, ALLOW_ARIA_ATTR: false
    });
    const body = document.createElement('section');
    body.innerHTML = clean;
    const first = body.firstElementChild;
    title = first && first.tagName === 'H1' ? first.textContent.trim() : '';
    if (title) first.remove();
    $('article-title').textContent = title || '尚未填写标题';
    $('copy-title').disabled = !title;
    const accent = $('theme').value === 'ink' ? '#262626' : '#236447';
    const pale = $('theme').value === 'ink' ? '#f5f5f5' : '#f1f6f2';
    const font = Number($('font').value), leading = Number($('leading').value);
    body.style.cssText = `font-family:-apple-system,BlinkMacSystemFont,"Segoe UI","PingFang SC","Microsoft YaHei",sans-serif;font-size:${font}px;line-height:${leading};color:#333333;text-align:left;word-break:normal;overflow-wrap:anywhere;`;
    const styles = {
      p: 'margin:0 0 20px;line-height:inherit;',
      h1: `font-size:${font+8}px;line-height:1.5;margin:30px 0 18px;font-weight:700;color:${accent};`,
      h2: `font-size:${font+5}px;line-height:1.5;margin:30px 0 18px;padding-bottom:9px;border-bottom:2px solid ${accent};font-weight:700;color:${accent};`,
      h3: `font-size:${font+2}px;line-height:1.6;margin:24px 0 14px;font-weight:700;color:${accent};`,
      h4: 'font-size:16px;line-height:1.6;margin:22px 0 12px;font-weight:700;',
      h5: 'font-size:15px;margin:20px 0 12px;font-weight:700;',
      h6: 'font-size:14px;margin:20px 0 12px;font-weight:700;',
      strong: `font-weight:700;color:${accent};`, em: 'font-style:italic;', s: 'text-decoration:line-through;',
      blockquote: `margin:20px 0;padding:16px 18px 1px;border-left:3px solid ${accent};background-color:${pale};color:#59645b;`,
      ul: 'margin:14px 0 22px;padding-left:26px;list-style-type:disc;',
      ol: 'margin:14px 0 22px;padding-left:26px;list-style-type:decimal;',
      li: 'margin:8px 0;line-height:inherit;',
      a: `color:${accent};text-decoration:underline;word-break:break-all;`,
      img: 'display:block;max-width:100%;height:auto;margin:20px auto;border-radius:4px;',
      hr: 'border:0;border-top:1px solid #dfe5df;margin:28px 0;',
      pre: 'background-color:#f5f5f5;color:#333333;border:1px solid #e7e7e7;padding:16px;margin:20px 0;font-size:13px;line-height:1.7;white-space:pre-wrap;overflow-wrap:anywhere;',
      code: 'font-family:Menlo,Consolas,monospace;font-size:0.9em;background-color:#f3f4f2;padding:2px 4px;color:#414b42;',
      table: 'border-collapse:collapse;width:100%;margin:20px 0;font-size:14px;line-height:1.6;',
      th: `border:1px solid #dfe5df;background-color:${pale};padding:10px;text-align:left;font-weight:700;`,
      td: 'border:1px solid #dfe5df;padding:10px;text-align:left;'
    };
    body.querySelectorAll('*').forEach(el => {
      const tag = el.tagName.toLowerCase();
      if (styles[tag]) el.style.cssText = styles[tag];
      if (tag === 'code' && el.parentElement.tagName === 'PRE') el.style.cssText = 'font-family:Menlo,Consolas,monospace;font-size:inherit;background:transparent;padding:0;white-space:pre-wrap;';
      if (tag === 'a') {
        // No relative URLs: pasted content must not navigate to store/admin endpoints.
        if (!/^https?:\/\//i.test(el.getAttribute('href') || '')) el.removeAttribute('href');
        else { el.target = '_blank'; el.rel = 'noopener noreferrer'; }
      }
      if (tag === 'img') {
        if (!/^https:\/\//i.test(el.getAttribute('src') || '')) {
          const note = document.createElement('p');
          note.textContent = `[图片：${el.getAttribute('alt') || '请在公众号编辑器中上传'}]`;
          note.style.cssText = 'color:#68756e;font-size:14px;margin:16px 0;';
          el.replaceWith(note);
        } else { el.referrerPolicy = 'no-referrer'; }
      }
    });
    preview.replaceChildren(body);
    const hasBody = !!body.textContent.trim() || !!body.querySelector('img,hr');
    $('copy-body').disabled = !hasBody;
    $('empty').hidden = hasBody;
    $('count').textContent = raw.length.toLocaleString('zh-CN') + ' 字符';
  }
  function changed() {
    status.textContent = '';
    clearTimeout(timer);
    timer = setTimeout(() => { render(); save(); }, 180);
  }
  function legacyCopy(html, plain) {
    let written = false;
    const onCopy = event => {
      if (!event.clipboardData) return;
      event.preventDefault();
      event.clipboardData.setData('text/plain', plain);
      if (html) event.clipboardData.setData('text/html', html);
      written = true;
    };
    document.addEventListener('copy', onCopy);
    try { return document.execCommand('copy') && written; }
    catch (_) { return false; }
    finally { document.removeEventListener('copy', onCopy); }
  }
  async function copy(isTitle) {
    // Flush pending edits so copy never exports the previous preview.
    clearTimeout(timer); render(); save();
    const plain = isTitle ? title : preview.innerText;
    const html = isTitle ? '' : preview.innerHTML;
    if (!plain.trim() && !preview.querySelector('img,hr')) return;
    let done = false;
    try {
      if (isTitle) {
        await navigator.clipboard.writeText(plain);
      } else {
        await navigator.clipboard.write([new ClipboardItem({
          'text/html': new Blob([html], { type: 'text/html' }),
          'text/plain': new Blob([plain], { type: 'text/plain' })
        })]);
      }
      done = true;
    } catch (_) { done = legacyCopy(html, plain); }
    if (done) status.textContent = isTitle ? '标题已复制。' : '正文已复制，请粘贴到公众号编辑器并检查排版。';
    else {
      const selection = window.getSelection(), range = document.createRange();
      range.selectNodeContents(isTitle ? $('article-title') : preview);
      selection.removeAllRanges(); selection.addRange(range);
      status.textContent = '浏览器未允许自动复制。已选中内容，请按 Ctrl+C（Mac 使用 ⌘C）复制。';
    }
  }
  source.addEventListener('input', changed);
  ['theme','font','leading'].forEach(id => $(id).addEventListener('change', () => { render(); save(); }));
  $('copy-body').addEventListener('click', () => copy(false));
  $('copy-title').addEventListener('click', () => copy(true));
  $('clear').addEventListener('click', () => {
    if (source.value && !window.confirm('清空当前文章和本地草稿？')) return;
    clearTimeout(timer); source.value = ''; render();
    try { localStorage.removeItem(key); $('save-state').textContent = '本地草稿已清空'; } catch (_) {}
    status.textContent = ''; source.focus();
  });
  $('sample').addEventListener('click', () => {
    if (source.value && !window.confirm('用示例替换当前文章？')) return;
    clearTimeout(timer); source.value = sample; render(); save();
  });
  document.addEventListener('visibilitychange', () => { if (document.hidden && source.value) save(); });
  try {
    const draft = JSON.parse(localStorage.getItem(key) || 'null');
    if (draft && typeof draft.source === 'string') {
      source.value = draft.source.slice(0, limit);
      for (const id of ['theme','font','leading']) {
        if ([...$(id).options].some(option => option.value === draft[id])) $(id).value = draft[id];
      }
      $('save-state').textContent = '已恢复当前浏览器的草稿';
    }
  } catch (_) { /* Private browsing or malformed local drafts must not prevent editing. */ }
  render();
})();
