// Generates random trees and compares both compilers byte for byte.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { buildSync } from 'esbuild';
import { execFileSync } from 'node:child_process';
import { mkdtempSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
const dir = mkdtempSync(join(tmpdir(), 'gwb-'));
buildSync({ entryPoints: ['src/compiler.ts'], bundle: true, format: 'esm', outfile: join(dir, 'c.mjs') });
const c = await import(join(dir, 'c.mjs'));
let seed = 42; const rnd = (n) => (seed = (seed * 1103515245 + 12345) % 2147483648) % n;
const pick = (a) => a[rnd(a.length)];
const texts = ['Hallo', 'Größe & <strong>Maß</strong>', '', 'a "b" \'c\' $1 \\1 {$x}', '日本語 😀', '<a href="https://x.y/?a=1&amp;b=2">x</a>', '0'];
const values = { color: ['#fff', '#12345678', 'var(--gwb-main)', 'red', '#ggg', '#fff;}'], length: ['0', '12px', '-1.5rem', '10', 'auto', '1px\n', 'calc(1px)'], number: ['1.5', '0', 'x'] };
let n = 0;
const node = (d) => {
  const type = d < 4 && rnd(2) ? 'container' : 'heading', def = c.elements[type];
  const props = {}, styles = {};
  for (const [k, r] of Object.entries(def.props)) if (rnd(2)) props[k] = r.values ? pick([...r.values, 'script']) : pick(texts);
  for (const bp of ['base', 'md', 'sm']) for (const s of def.styles) if (!rnd(4)) (styles[bp] ??= {})[s] = pick([...(values[c.rules[s].kind] ?? []), ...(c.rules[s].values ?? [])]);
  return { id: (n++).toString(36).padStart(6, 'a'), type, props, styles, ...(type === 'container' ? { children: Array.from({ length: rnd(4) }, () => node(d + 1)) } : {}) };
};
const cases = [[], ...Array.from({ length: 300 }, () => Array.from({ length: 1 + rnd(4) }, () => node(0)))];
test('PHP and TypeScript agree on 301 trees and three strategies', () => {
  writeFileSync(join(dir, 'in.json'), JSON.stringify(cases));
  const out = JSON.parse(execFileSync('php', ['tests/run.php', join(dir, 'in.json')], { maxBuffer: 1 << 28 }));
  out.forEach((r, i) => { for (const s of ['layer', 'plain', 'double']) { assert.equal(c.html(r.root), r[s].html, `html ${i}`); assert.equal(c.css(r.root, s), r[s].css, `css ${i} ${s}`); } });
  assert.ok(out.some((r) => r.double.css.includes('@media')));
  assert.ok(!JSON.stringify(out).match(/<script|calc\(|#ggg|#fff;}/));
});
