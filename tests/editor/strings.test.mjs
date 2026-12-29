// Every text of the editor must be in plugin/src/strings.php, or it could not be translated.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync, readdirSync } from 'node:fs';

const read = (path) => readFileSync(new URL(`../../${path}`, import.meta.url), 'utf8');
export function used() {
  const texts = new Set(['Top', 'Right', 'Bottom', 'Left', 'Margin', 'Padding', 'Border width', 'Desktop', 'Tablet', 'Phone', 'Slides', 'Position and size', 'Arrangement', 'Background and border', 'Typography', 'Entrance animation',
    'Colors', 'Fonts', 'Sizes', 'Add color', 'Add font', 'Add size', 'Accent', 'Headings', 'Small', 'Medium', 'Large', 'Extra large', 'Text', 'Background']);
  for (const file of readdirSync(new URL('../../editor/src', import.meta.url)).filter((f) => f.endsWith('.tsx')))
    for (const [, inner] of read(`editor/src/${file}`).matchAll(/\bt\(((?:[^()']|\([^()]*\)|'(?:[^'\\]|\\.)*')*)\)/g))
      for (const [, text] of inner.matchAll(/'((?:[^'\\]|\\.)+)'/g)) if (/^[A-Z%]/.test(text)) texts.add(text);
  const parts = (styles) => Object.keys(styles ?? {}).filter(Boolean).forEach((part) => texts.add(part.charAt(0).toUpperCase() + part.slice(1)));
  const labels = (value) => { if (value && typeof value === 'object') for (const [k, v] of Object.entries(value)) if (k === 'label' && typeof v === 'string') texts.add(v); else if (k !== 'select') labels(v); };
  for (const file of readdirSync(new URL('../../plugin/elements', import.meta.url))) { const def = JSON.parse(read(`plugin/elements/${file}`)); labels(def); for (const rule of Object.values(def.props ?? {})) if (rule.names) rule.values.forEach((v) => texts.add(v.charAt(0).toUpperCase() + v.slice(1).replace(/-/g, ' '))); if (def.type) parts(def.styles); }
  const visible = (rules) => Object.values(rules ?? {}).forEach((rule) => { if (rule.translate) [rule.default].flat().flatMap((v) => (typeof v === 'string' ? [v] : Object.entries(v).filter(([k]) => ['label', 'title', 'text'].includes(k)).map(([, v]) => v))).forEach((v) => texts.add(v)); if (rule.props) names(rule.props); });
  const names = (rules) => Object.values(rules).forEach((rule) => { if (rule.names) rule.values.forEach((v) => texts.add(v.charAt(0).toUpperCase() + v.slice(1).replace(/-/g, ' '))); });
  for (const file of readdirSync(new URL('../../plugin/elements', import.meta.url))) visible(JSON.parse(read(`plugin/elements/${file}`)).props);
  for (const name of Object.keys(JSON.parse(read('plugin/elements/styles.json')).props).map((name) => name.replace(/^--gwb-/, '')))
    if (!/^(margin|padding|border)-(top|right|bottom|left)/.test(name)) texts.add(name.charAt(0).toUpperCase() + name.slice(1).replace(/-/g, ' '));
  for (const name of JSON.parse(read('plugin/elements/styles.json')).props['animation-name'].slice(1)) { const text = name.replace('gwb-', '').replace(/-/g, ' '); texts.add(text.charAt(0).toUpperCase() + text.slice(1)); }
  return [...texts].sort();
}
test('all texts can be translated', () => {
  const listed = [...read('plugin/src/strings.php').matchAll(/^\t'(.+?)'\s+=> __\( '(.+?)', 'goo1-builder' \),$/gm)].map(([, key, text]) => { assert.equal(key, text); return key; });
  assert.deepEqual(listed.sort(), used());
});
