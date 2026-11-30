// Audit WCAG 2.2 AA cepat di browser: buka halaman, lalu jalankan isi berkas ini di console.
// Memeriksa nama aksesibel, alt, urutan judul, kontras teks, ukuran target 24px, overflow horizontal, dan skip link.
(() => { document.querySelectorAll("details").forEach((d) => { d.open = true; });
  const out = [];
  const add = (t, el, extra = '') => { if (out.length < 40) out.push(t + ': ' + describe(el) + (extra ? ' ' + extra : '')); };
  const describe = (el) => { if (!el) return ''; const id = el.id ? '#' + el.id : ''; const cls = el.className && typeof el.className === 'string' ? '.' + el.className.trim().split(/\s+/).slice(0, 2).join('.') : ''; const txt = (el.innerText || el.value || el.getAttribute('aria-label') || '').trim().slice(0, 30); return el.tagName.toLowerCase() + id + cls + (txt ? ' "' + txt + '"' : ''); };
  const visible = (el) => { const s = getComputedStyle(el); if (s.display === 'none' || s.visibility === 'hidden') return false; const r = el.getBoundingClientRect(); return r.width > 0 && r.height > 0; };
  const name = (el) => {
    if (el.getAttribute('aria-label')?.trim()) return true;
    const lb = el.getAttribute('aria-labelledby'); if (lb && lb.split(/\s+/).some((i) => document.getElementById(i)?.textContent.trim())) return true;
    if (el.id && document.querySelector('label[for="' + CSS.escape(el.id) + '"]')) return true;
    if (el.closest('label')) return true;
    if (el.title?.trim()) return true;
    if (['BUTTON', 'A', 'SUMMARY'].includes(el.tagName)) return (el.innerText || el.textContent || '').trim() !== '' || [...el.querySelectorAll('img[alt]')].some((i) => i.alt.trim());
    if (el.type === 'submit' || el.type === 'button') return !!el.value;
    return false;
  };
  if (!document.documentElement.lang) add('no-lang', document.documentElement);
  if (!document.title.trim()) add('no-title', document.documentElement);
  const h1 = [...document.querySelectorAll('h1')].filter(visible); if (h1.length === 0) add('no-h1', document.body);
  let last = 0; document.querySelectorAll('h1,h2,h3,h4,h5,h6').forEach((h) => { if (!visible(h)) return; const l = +h.tagName[1]; if (last && l > last + 1) add('heading-skip', h, 'h' + last + '->h' + l); last = l; });
  document.querySelectorAll('img').forEach((i) => { if (!i.hasAttribute('alt')) add('img-no-alt', i, i.src.slice(-40)); if (!i.getAttribute('width') && !i.getAttribute('height') && visible(i)) add('img-no-size', i, i.src.slice(-40)); });
  document.querySelectorAll('input:not([type=hidden]),select,textarea,button,a[href],summary,[role=button]').forEach((el) => { if (!visible(el)) return; if (!name(el)) add('no-name', el); });
  const ids = {}; document.querySelectorAll('[id]').forEach((e) => { ids[e.id] = (ids[e.id] || 0) + 1; }); Object.entries(ids).filter(([, n]) => n > 1).slice(0, 5).forEach(([i]) => add('dup-id', document.getElementById(i)));
  // Ukuran target 2.5.8 (24x24), tautan di dalam kalimat dikecualikan.
  document.querySelectorAll('button,a[href],input[type=checkbox],input[type=radio],select,summary').forEach((el) => {
    if (!visible(el)) return; const r = el.getBoundingClientRect();
    if (el.tagName === 'A' && getComputedStyle(el).display === 'inline' && el.parentElement && (el.parentElement.innerText || '').trim().length > (el.innerText || '').trim().length + 3) return;
    if ((el.type === 'checkbox' || el.type === 'radio') && el.closest('label')) { const lr = el.closest('label').getBoundingClientRect(); if (lr.height >= 24) return; }
    if (r.width < 24 || r.height < 24) add('target-small', el, Math.round(r.width) + 'x' + Math.round(r.height));
  });
  // Kontras teks.
  const parse = (c) => { const m = c.match(/rgba?\(([^)]+)\)/); if (!m) return null; const p = m[1].split(/[ ,/]+/).filter(Boolean).map(Number); return { r: p[0], g: p[1], b: p[2], a: p.length > 3 ? p[3] : 1 }; };
  const lum = ({ r, g, b }) => { const f = (v) => { v /= 255; return v <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4; }; return 0.2126 * f(r) + 0.7152 * f(g) + 0.0722 * f(b); };
  const blend = (top, bot) => ({ r: top.r * top.a + bot.r * (1 - top.a), g: top.g * top.a + bot.g * (1 - top.a), b: top.b * top.a + bot.b * (1 - top.a), a: 1 });
  const bgOf = (el) => { const stack = []; let e = el; while (e) { const s = getComputedStyle(e); if (s.backgroundImage && s.backgroundImage !== 'none' && !s.backgroundImage.startsWith('linear-gradient(transparent')) return null; const c = parse(s.backgroundColor); if (c && c.a > 0) { stack.push(c); if (c.a >= 1) break; } e = e.parentElement; } let base = { r: 255, g: 255, b: 255, a: 1 }; for (let i = stack.length - 1; i >= 0; i--) base = blend(stack[i], base); return base; };
  const seen = new Set();
  document.querySelectorAll('body *').forEach((el) => {
    if (!visible(el) || ['SCRIPT', 'STYLE', 'SVG', 'PATH', 'IMG', 'CANVAS'].includes(el.tagName.toUpperCase())) return;
    const own = [...el.childNodes].some((n) => n.nodeType === 3 && n.textContent.trim());
    if (!own) return;
    if (el.closest('[aria-hidden=true]') || el.closest('.sr-only')) return;
    const s = getComputedStyle(el); const fg = parse(s.color); const bg = bgOf(el); if (!fg || !bg) return;
    const f = blend({ ...fg, a: fg.a * (parseFloat(s.opacity) || 1) }, bg);
    const L1 = lum(f), L2 = lum(bg); const ratio = (Math.max(L1, L2) + 0.05) / (Math.min(L1, L2) + 0.05);
    const size = parseFloat(s.fontSize); const bold = parseInt(s.fontWeight, 10) >= 700; const large = size >= 24 || (bold && size >= 18.66);
    const need = large ? 3 : 4.5;
    if (el.disabled || el.closest('[disabled],fieldset:disabled')) return;
    if (ratio < need) { const key = s.color + s.backgroundColor + el.tagName; if (!seen.has(key)) { seen.add(key); add('contrast', el, ratio.toFixed(2) + ' < ' + need); } }
  });
  if (document.documentElement.scrollWidth > window.innerWidth + 1) add('h-overflow', document.body, document.documentElement.scrollWidth + '>' + window.innerWidth);
  document.querySelectorAll('[tabindex]').forEach((el) => { if (+el.getAttribute('tabindex') > 0) add('tabindex-positive', el); });
  if (!document.querySelector('a[href="#isi-utama"], a[href^="#main"], .skip-link')) add('no-skip-link', document.body);
  return { url: location.pathname, w: innerWidth, issues: out };
})()
