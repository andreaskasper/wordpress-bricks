import heading from '../elements/heading.json';
import container from '../elements/container.json';
import styleRules from '../elements/styles.json';

/** Browser twin of php/Compiler.php; both must match byte for byte. */
export type Bp = 'base' | 'md' | 'sm';
export type Strategy = 'layer' | 'plain' | 'double';
export interface Node { id: string; type: string; props: Record<string, string>; styles: Partial<Record<Bp, Record<string, string>>>; children?: Node[] }
interface Def {
  type: string; label: string;
  props: Record<string, { kind: string; default: string; values?: string[] }>;
  view: { tag: { prop: string }; attrs?: Record<string, { prop: string }>; body: 'children' | { prop: string } };
  base?: Record<string, string>; styles: string[];
}
export const elements = { heading, container } as unknown as Record<string, Def>;
export const rules = styleRules as Record<string, { kind: string; values?: string[] }>;
const media: Record<Bp, string> = { base: '', md: '(max-width:1024px)', sm: '(max-width:767px)' };

const escape = (v: string) => v.replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
export const prop = (def: Def, node: Node, name: string) => node.props[name] ?? def.props[name].default;
const hasCss = (node: Node, def: Def) => !!def.base || Object.values(node.styles).some((s) => s && Object.keys(s).length > 0);

export function valid(name: string, value: string): boolean {
  const rule = rules[name];
  switch (rule.kind) {
    case 'enum': return rule.values!.includes(value);
    case 'color': return /^(#([0-9a-fA-F]{3,4}|[0-9a-fA-F]{6}|[0-9a-fA-F]{8})|var\(--gwb-[a-z0-9-]+\))$/.test(value);
    case 'number': return /^[0-9]{1,4}(\.[0-9]{1,4})?$/.test(value);
    case 'length': return /^(0|auto|-?[0-9]{1,5}(\.[0-9]{1,4})?(px|rem|em|%|vw|vh|ch))$/.test(value);
  }
  return false;
}

export function html(nodes: Node[]): string {
  return nodes.map((node) => {
    const def = elements[node.type];
    const tag = prop(def, node, def.view.tag.prop);
    let attrs = hasCss(node, def) ? ` class="g-${node.id}"` : '';
    for (const [name, source] of Object.entries(def.view.attrs ?? {})) {
      const value = prop(def, node, source.prop);
      if (value !== '') attrs += ` ${name}="${escape(value)}"`;
    }
    const body = def.view.body === 'children' ? html(node.children ?? []) : prop(def, node, def.view.body.prop);
    return `<${tag}${attrs}>${body}</${tag}>`;
  }).join('');
}

export function css(nodes: Node[], strategy: Strategy = 'double'): string {
  const out: Record<Bp, string> = { base: '', md: '', sm: '' };
  const walk = (list: Node[]) => list.forEach((node) => {
    const def = elements[node.type];
    for (const bp of ['base', 'md', 'sm'] as Bp[]) {
      const set = node.styles[bp] ?? {};
      const decl: string[] = [];
      if (bp === 'base') for (const [p, v] of Object.entries(def.base ?? {})) if (set[p] === undefined) decl.push(`${p}:${v}`);
      for (const p of def.styles) if (set[p] !== undefined) decl.push(`${p}:${set[p]}`);
      if (decl.length) out[bp] += `.g-${node.id}${strategy === 'double' ? `.g-${node.id}` : ''}{${decl.join(';')}}`;
    }
    walk(node.children ?? []);
  });
  walk(nodes);
  let all = out.base;
  for (const bp of ['md', 'sm'] as Bp[]) if (out[bp]) all += `@media ${media[bp]}{${out[bp]}}`;
  return strategy === 'layer' && all ? `@layer gwb{${all}}` : all;
}
