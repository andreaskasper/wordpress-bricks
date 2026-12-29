// Which CSS strategy lets builder styles win against real themes?
// Compares computed styles with the same declarations set as inline !important.
import { createRequire } from 'node:module';
import { execFileSync } from 'node:child_process';
const { chromium } = createRequire('/opt/node22/lib/node_modules/')('playwright');
const wp = (...a) => execFileSync('wp', a, { cwd: process.env.WP ?? process.env.HOME + '/wp', env: { ...process.env, WP_CLI_ALLOW_ROOT: '1' } }).toString();
const themes = JSON.parse(wp('theme', 'list', '--field=name', '--format=json')).filter((t) => t !== 'ipsum' || true);
const before = wp('option', 'get', 'stylesheet').trim();
const decl = {
  heading: { color: '#123456', 'font-size': '41px', 'font-weight': '300', 'line-height': '1.7', 'text-align': 'end', 'margin-top': '7px', 'margin-bottom': '9px' },
  container: { display: 'flex', 'flex-direction': 'row', gap: '13px', padding: '17px', 'background-color': '#abcdef', 'border-radius': '5px', 'max-width': '456px', 'margin-top': '7px', 'margin-bottom': '9px' },
};
const browser = await chromium.launch();
const total = { layer: 0, plain: 0, double: 0 }; let checks = 0;
for (const theme of themes) {
  try { wp('theme', 'activate', theme); } catch { console.log(theme.padEnd(20), 'cannot be activated'); continue; }
  const page = await browser.newPage({ viewport: { width: 1280, height: 800 } });
  await page.goto('http://localhost:8080/prototype/', { waitUntil: 'load' });
  const r = await page.evaluate((decl) => {
    document.querySelectorAll('link[href*="/gwb/"]').forEach((l) => l.remove());
    const box = document.querySelector('[class^=g-]'); if (!box) return null;
    const els = [];
    for (const tag of ['h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'div', 'section', 'header', 'footer']) {
      const e = document.createElement(tag); e.textContent = 'x'; e.className = 'g-t' + tag; box.after(e); els.push([e, /^h\d/.test(tag) ? decl.heading : decl.container]);
    }
    const names = (d) => Object.keys(d).flatMap((k) => k === 'padding' ? ['padding-left', 'padding-top'] : k === 'border-radius' ? ['border-top-left-radius'] : k === 'gap' ? ['column-gap'] : [k]);
    const read = () => els.map(([e, d]) => names(d).map((n) => getComputedStyle(e)[n]));
    const off = document.createElement('style'); off.textContent = '*{transition:none!important}'; document.head.append(off);
    for (const [e, d] of els) for (const [k, v] of Object.entries(d)) e.style.setProperty(k, v, 'important');
    const want = read(); els.forEach(([e]) => e.removeAttribute('style'));
    const out = { n: want.flat().length };
    for (const s of ['layer', 'plain', 'double']) {
      const st = document.createElement('style');
      const css = els.map(([e, d]) => `.${e.className}${s === 'double' ? '.' + e.className : ''}{${Object.entries(d).map((x) => x.join(':')).join(';')}}`).join('');
      st.textContent = s === 'layer' ? `@layer gwb{${css}}` : css; document.head.append(st);
      const got = read(); const bad = [];
      els.forEach(([e, d], i) => names(d).forEach((n, j) => { if (got[i][j] !== want[i][j]) bad.push(e.tagName.toLowerCase() + ':' + n); }));
      out[s] = bad; st.remove();
    }
    return out;
  }, decl);
  await page.close();
  if (!r) { console.log(theme.padEnd(20), 'no content'); continue; }
  checks += r.n; for (const s in total) total[s] += r[s].length;
  console.log(theme.padEnd(20), `layer ${r.layer.length}  plain ${r.plain.length}  double ${r.double.length} of ${r.n}`, [...new Set(r.double.map((b) => b.split(':')[1]))].join(' '));
}
wp('theme', 'activate', before); console.log('lost', total, 'of', checks); await browser.close();
