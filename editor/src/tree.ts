import type { Node } from './compiler';

/** Where something is or goes. An empty parent is the page itself. */
export interface Place { parent: string; index: number }

export const newId = () => Array.from(crypto.getRandomValues(new Uint8Array(6)), (n) => 'abcdefghijklmnopqrstuvwxyz234567'[n % 32]).join('');

export function find(root: Node[], id: string): Node | null {
  for (const node of root) {
    if (node.id === id) return node;
    const hit = node.children && find(node.children, id);
    if (hit) return hit;
  }
  return null;
}

export function placeOf(root: Node[], id: string, parent = ''): Place | null {
  for (let index = 0; index < root.length; index++) {
    if (root[index].id === id) return { parent, index };
    const hit = placeOf(root[index].children ?? [], id, root[index].id);
    if (hit) return hit;
  }
  return null;
}

export const listOf = (root: Node[], parent: string): Node[] | undefined => (parent ? find(root, parent)?.children : root);
export const contains = (node: Node, id: string): boolean => node.id === id || (node.children ?? []).some((child) => contains(child, id));

/** Changes one node and copies only the way to it, so earlier versions stay as they are. */
export function edit(root: Node[], id: string, change: (node: Node) => Node): Node[] {
  let changed = false;
  const next = root.map((node) => {
    if (changed) return node;
    if (node.id === id) { changed = true; return change(node); }
    if (!node.children) return node;
    const children = edit(node.children, id, change);
    if (children === node.children) return node;
    changed = true;
    return { ...node, children };
  });
  return changed ? next : root;
}

const editList = (root: Node[], parent: string, change: (list: Node[]) => Node[]) =>
  parent ? edit(root, parent, (node) => ({ ...node, children: change(node.children ?? []) })) : change(root);

export const insert = (root: Node[], nodes: Node[], to: Place) => editList(root, to.parent, (list) => list.toSpliced(to.index, 0, ...nodes));

export function remove(root: Node[], id: string): Node[] {
  const place = placeOf(root, id);
  return place ? editList(root, place.parent, (list) => list.toSpliced(place.index, 1)) : root;
}

export function move(root: Node[], id: string, to: Place): Node[] {
  const node = find(root, id), from = placeOf(root, id);
  if (!node || !from || (to.parent && contains(node, to.parent)) || !listOf(root, to.parent)) return root;
  // Taking the node out first shifts the places behind it.
  const index = to.parent === from.parent && to.index > from.index ? to.index - 1 : to.index;
  return to.parent === from.parent && index === from.index ? root : insert(remove(root, id), [node], { parent: to.parent, index });
}

export const withNewIds = (nodes: Node[]): Node[] => nodes.map((node) => ({ ...node, id: newId(), ...(node.children ? { children: withNewIds(node.children) } : {}) }));

/** Where a new element goes: into the selected container, else behind the selected element. */
export function placeFor(root: Node[], selected: string): Place {
  const node = find(root, selected), at = placeOf(root, selected);
  if (!node || !at) return { parent: '', index: root.length };
  return node.children ? { parent: node.id, index: node.children.length } : { parent: at.parent, index: at.index + 1 };
}

/** Ids from the outermost element down to this one. */
export function pathTo(root: Node[], id: string): string[] {
  const path: string[] = [];
  for (let at = id && find(root, id) ? id : ''; at; at = placeOf(root, at)!.parent) path.unshift(at);
  return path;
}
