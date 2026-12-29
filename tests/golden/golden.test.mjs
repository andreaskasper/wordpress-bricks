// Compiles random trees with PHP and TypeScript and compares every byte.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { buildSync } from 'esbuild';
import { execFileSync } from 'node:child_process';
import { mkdtempSync, readFileSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';

const dir = mkdtempSync(join(tmpdir(), 'gwb-'));
buildSync({ entryPoints: ['editor/src/compiler.ts'], bundle: true, format: 'esm', outfile: join(dir, 'compiler.mjs') });
const { Compiler } = await import(join(dir, 'compiler.mjs'));
const php = (trees, classes = []) => {
  writeFileSync(join(dir, 'in.json'), JSON.stringify({ trees, classes }));
  return JSON.parse(execFileSync('php', ['tests/golden/run.php', join(dir, 'in.json')], { maxBuffer: 1 << 28 }));
};

let seed = 42;
// mulberry32
const rnd = (n) => {
  let t = (seed = (seed + 0x6d2b79f5) | 0);
  t = Math.imul(t ^ (t >>> 15), t | 1);
  t ^= t + Math.imul(t ^ (t >>> 7), t | 61);
  return ((t ^ (t >>> 14)) >>> 0) % n;
};
const pick = (list) => list[rnd(list.length)];
const texts = ['Hallo', 'Größe & <strong>Maß</strong>', '', 'a "b" \'c\' $1 \\1 {$x}', '日本語 😀', '<a href="https://x.y/?a=1&amp;b=2">x</a>', '0', '$& $$ %s', '<!-- /wp:gwb/page -->x'];
const urls = ['https://example.org/a?b=1&c=2', '/kontakt/', '#top', 'mailto:a@example.org', '', '0', 'javascript:alert(1)', 'JaVaScRiPt:alert(1)', 'java\nscript:alert(1)', ' javascript:alert(1)', 'data:text/html,x'];
const values = {
  good: ['0', '12px', '-1.5rem', 'auto', 'none', '#fff', '#12345678', 'var(--gwb-main)', '1.5', '3', 'clamp(1rem, 2vw + 1rem, 3rem)', '16/9', '1fr 2fr', 'repeat(auto-fit, minmax(200px, 1fr))',
    'url("https://example.org/a.jpg")', 'linear-gradient(90deg,#000 0%,#ffffff80 100%),url("/b.jpg")', '0 2px 8px #0003', '"Open Sans", sans-serif', '.6s', '1.25s', '300ms'],
  bad: ['red;}', '#ggg', '1px\n', 'calc(1px)', 'url(javascript:x)', 'url("https://x")/*', 'expression(1)', '1px}a{b:c'],
};
const make = (rule) => {
  if (rule.kind === 'list') return Array.from({ length: rnd(4) }, () => props(rule.props));
  if (rule.kind === 'link') return { url: pick(urls), target: pick(['_blank', 'x']), rel: pick(texts) };
  if (rule.kind === 'image') return rnd(4) ? { url: pick(urls), alt: pick(texts), width: pick(['10', 'x']), srcset: pick(['https://a.b/c-300x200.jpg 300w, https://a.b/c.jpg 900w', 'javascript:x 1w', 'x" y']), sizes: '100vw' } : {};
  if (rule.kind === 'ref') return pick(['3', 'post', 'my-type', 'a--b', '-->', 'x"y', '']);
  if (rule.kind === 'icon') return pick(['M1 2l3-4z', 'M0 0" onload="x', '<']);
  if (rule.kind === 'enum') return pick([...rule.values, 'script']);
  return pick(rule.kind === 'url' ? urls : rule.kind === 'number' ? ['5', 'x', '0', '-3', '12a'] : rule.kind === 'bool' ? ['1', '', 'x'] : texts);
};
const props = (rules) => Object.fromEntries(Object.entries(rules).filter(() => rnd(2)).map(([name, rule]) => [name, make(rule)]));

const { definitions } = php([]);
const compiler = new Compiler(definitions.elements, definitions.rules);
let count = 0;
const node = (depth) => {
  const def = pick(definitions.elements), styles = {};
  for (const part of Object.keys(def.styles)) for (const bp of ['base', 'md', 'sm']) for (const state of ['', ':hover']) {
    if (rnd(4)) continue;
    const dense = rnd(3);
    for (const name of def.styles[part]) if (dense ? !rnd(6) : /margin|padding/.test(name) || !rnd(9)) {
      const rule = definitions.rules[name];
      (styles[`${part && `${part}/`}${bp}${state}`] ??= {})[name] = Array.isArray(rule) ? pick(rule) : pick(rnd(6) ? values.good : values.bad);
    }
  }
  return {
    id: (count++).toString(36).padStart(6, '0'), type: rnd(20) ? def.type : 'gone/element', props: props(def.props), styles,
    ...(rnd(4) ? {} : { anchor: pick(['top', 'x"y', 'a b']) }), ...(rnd(4) ? {} : { classes: [pick(['card', 'x"y', 'is-big']), 'b'] }),
    ...(depth < 4 && rnd(2) ? { children: Array.from({ length: rnd(4) }, () => node(depth + 1)) } : {}),
  };
};
const trees = [[], ...Array.from({ length: 1500 }, () => Array.from({ length: 1 + rnd(3) }, () => node(0)))];
const classes = Array.from({ length: 60 }, (_, i) => ({ name: `class-${i}`, styles: Object.fromEntries(['base', 'base:hover', 'md', 'sm', 'sm:hover', 'item/base'].filter(() => rnd(3)).map((key) =>
  [key, Object.fromEntries(Object.entries(definitions.rules).filter(() => !rnd(8)).map(([name, rule]) => [name, Array.isArray(rule) ? pick(rule) : pick(rnd(4) ? values.good : values.bad)]))])) }));
const { trees: results, ...site } = php(trees, classes);

test('PHP and TypeScript return the same HTML and CSS', () => {
  results.forEach((result, i) => {
    assert.equal(compiler.html(result.root), result.html, `HTML of tree ${i}`);
    assert.equal(compiler.css(result.root), result.css, `CSS of tree ${i}`);
  });
});

test('PHP and TypeScript return the same CSS for classes', () => {
  assert.equal(compiler.classesCss(site.classes), site.site);
  for (const text of [':root .class-1.class-1', '@media (max-width:767px)', ':hover{']) assert.ok(site.site.includes(text), text);
  for (const bad of values.bad) assert.ok(!site.site.includes(`:${bad}`), bad);
});

test('both languages accept the same style values', () => {
  const kept = new Set(), given = [];
  const walk = (list, fn) => list.forEach((n) => { fn(n); walk(n.children ?? [], fn); });
  results.forEach((r) => walk(r.root, (n) => n.type !== 'gone/element' && Object.entries(n.styles).forEach(([key, set]) => Object.entries(set).forEach(([name, value]) => kept.add([n.id, key, name, value].join('|'))))));
  trees.forEach((t) => walk(t, (n) => n.type !== 'gone/element' && Object.entries(n.styles).forEach(([key, set]) => Object.entries(set).forEach(([name, value]) => given.push([n.id, key, name, value])))));
  assert.ok(given.length > 5000);
  for (const [id, key, name, value] of given) assert.equal(compiler.validStyle(name, value), kept.has([id, key, name, value].join('|')), `${name}: ${value}`);
});

test('the trees cover the whole format and nothing dangerous gets through', () => {
  const html = results.map((r) => r.html).join('\n'), css = results.map((r) => r.css).join('\n');
  for (const text of ['<i></i>', 'class="gp-icon"', ' id="top"', 'data-tone="!"', 'data-open=""', ' d="M1 2l3-4z"', ' srcset="https', '<img ']) assert.ok(html.includes(text), text);
  for (const text of ['@media (max-width:767px)', ':hover{', ' .gp-item{', '.gwb-test-list.gwb-test-list .gp-item{display:flex}', 'clamp(', 'url("/b.jpg")', 'repeat(auto-fit', '@keyframes gwb-from-left{', 'animation-duration:.6s']) assert.ok(css.includes(text), text);
  assert.doesNotMatch(html, /(href|src)="[^"]*(script:|data:)/i);
  assert.match(html, / class="[^"]*\bcard/);
  for (const text of ['<!-- wp:gwb/content /-->', '"type":"my-type"', '<!-- /wp:gwb/posts -->']) assert.ok(html.includes(text), text);
  assert.doesNotMatch(html, /"[a-z]+":"[^"]*--/);
  assert.match(html, /<!-- wp:gwb\/part {"id":5} \/-->/);
  assert.ok(site.parts.some((ids) => ids.includes(5)));
  assert.doesNotMatch(html.replace(/<!-- \/?wp:gwb\/[a-z]+ ({("[a-z]+":("[\w.-]*"|\d+),?)+} )?\/?-->/g, ''), /<!--|onload="x|javascript:x/);
  for (const bad of values.bad) assert.ok(!css.includes(`:${bad}`), bad);
  assert.equal((css.match(/{/g) ?? []).length, (css.match(/}/g) ?? []).length);
});
