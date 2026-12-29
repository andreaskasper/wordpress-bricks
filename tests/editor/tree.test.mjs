import { test } from 'node:test';
import assert from 'node:assert/strict';
import { buildSync } from 'esbuild';
import { mkdtempSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';

const file = join(mkdtempSync(join(tmpdir(), 'gwb-')), 'tree.mjs');
buildSync({ entryPoints: ['editor/src/tree.ts'], bundle: true, format: 'esm', outfile: file });
const { edit, move, remove, insert, placeFor, withNewIds, find } = await import(file);
const n = (id, ...children) => ({ id, type: 'x', props: {}, styles: {}, ...(children.length || id === id.toUpperCase() ? { children } : {}) });
const show = (list) => list.map((x) => x.id + (x.children ? `(${show(x.children)})` : '')).join(' ');
const root = [n('A', n('a'), n('b'), n('B', n('c'))), n('d'), n('E')];

test('moves within a list, between lists and to the end', () => {
  assert.equal(show(move(root, 'a', { parent: 'A', index: 2 })), 'A(b a B(c)) d E()');
  assert.equal(show(move(root, 'a', { parent: 'A', index: 1 })), show(root));
  assert.equal(show(move(root, 'd', { parent: 'B', index: 0 })), 'A(a b B(d c)) E()');
  assert.equal(show(move(root, 'c', { parent: '', index: 3 })), 'A(a b B()) d E() c');
  assert.equal(show(move(root, 'A', { parent: 'E', index: 0 })), 'd E(A(a b B(c)))');
});
test('never moves an element into itself or to an unknown place', () => {
  for (const parent of ['A', 'B', 'nope']) assert.equal(move(root, 'A', { parent, index: 0 }), root);
});
test('changes copy only what they touch', () => {
  const next = edit(root, 'c', (x) => ({ ...x, name: 'new' }));
  assert.equal(find(next, 'c').name, 'new');
  assert.equal(find(root, 'c').name, undefined);
  assert.equal(next[1], root[1]);
  assert.equal(next[0].children[0], root[0].children[0]);
  assert.equal(edit(root, 'nope', (x) => x), root);
});
test('new elements go into a container or behind the selected element', () => {
  assert.deepEqual(placeFor(root, 'E'), { parent: 'E', index: 0 });
  assert.deepEqual(placeFor(root, 'a'), { parent: 'A', index: 1 });
  assert.deepEqual(placeFor(root, ''), { parent: '', index: 3 });
  assert.equal(show(insert(remove(root, 'A'), [n('z')], { parent: 'E', index: 0 })), 'd E(z)');
});
test('copies get new ids on every level', () => {
  const ids = (list) => list.flatMap((x) => [x.id, ...ids(x.children ?? [])]), copy = ids(withNewIds(root));
  assert.equal(new Set([...copy, ...ids(root)]).size, 14);
  assert.ok(copy.every((id) => /^[a-z0-9]{6}$/.test(id)));
});
