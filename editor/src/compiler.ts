/** Browser twin of plugin/src/Compiler.php. Both must return the same bytes; tests/golden compares them. */
export type Fields = Record<string, string>;
export type Value = string | Fields | Fields[];
export type Values = Record<string, Value>;
export interface Node {
  id: string;
  type: string;
  props: Values;
  styles: Record<string, Record<string, string>>;
  name?: string;
  anchor?: string;
  classes?: string[];
  children?: Node[];
}
export interface Rule { kind: string; default?: Value; values?: string[]; props?: Record<string, Rule> }
export type Source = string | { prop: string; map?: Record<string, string>; keep?: boolean };
export interface View {
  if?: string; else?: View[];
  tag?: string | { prop: string }; attrs?: Record<string, Source>; part?: string;
  each?: string; body?: View[];
  prop?: string; children?: true; raw?: string;
}
export interface Definition {
  type: string; label: string; script: string;
  props: Record<string, Rule>;
  view: View[];
  base: Record<string, Record<string, string>>;
  styles: Record<string, string[]>;
}

export const breakpoints = { base: '', md: '(max-width:1024px)', sm: '(max-width:767px)' };
export type Breakpoint = keyof typeof breakpoints;
const names = Object.keys(breakpoints) as Breakpoint[];
const states = ['', 'hover'];
const voids = ['img', 'input', 'br', 'hr', 'source'];

const escape = (v: string) => v.replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
const typeClass = (type: string) => 'gwb-' + type.replace('/', '-');
const selector = (name: string, part: string, state: string) => `.${name}.${name}${part && ` .gp-${part}`}${state && `:${state}`}`;
export const styleKey = (part: string, breakpoint: Breakpoint, state: string) => `${part && `${part}/`}${breakpoint}${state && `:${state}`}`;

function read(props: Record<string, Rule>, values: Values, path: string): string {
  const [name, field] = path.split('.');
  let value: Value = values[name] ?? props[name]?.default ?? '';
  if (field !== undefined) value = typeof value === 'object' && !Array.isArray(value) ? value[field] ?? '' : '';
  return typeof value === 'string' ? value : Object.keys(value).length ? '1' : '';
}

function declarations(properties: string[], set: Record<string, string>): string {
  const list: string[] = [];
  for (const property of properties) {
    if (set[property] === undefined) continue;
    const side = /^(margin|padding)-(top|right|bottom|left)$/.exec(property);
    if (side) {
      const [top, right, bottom, left] = ['top', 'right', 'bottom', 'left'].map((s) => set[`${side[1]}-${s}`]);
      if ([top, right, bottom, left].every((v) => v !== undefined)) {
        if (side[2] === 'top') list.push(`${side[1]}:${left !== right ? `${top} ${right} ${bottom} ${left}` : top !== bottom ? `${top} ${right} ${bottom}` : top !== right ? `${top} ${right}` : top}`);
        continue;
      }
    }
    list.push(`${property}:${set[property]}`);
  }
  return list.join(';');
}

export class Compiler {
  readonly elements: Map<string, Definition>;

  constructor(definitions: Definition[], private rules: Record<string, string | string[]>) {
    this.elements = new Map(definitions.map((d) => [d.type, d]));
  }

  validStyle(property: string, value: string): boolean {
    const rule = this.rules[property] ?? [];
    return Array.isArray(rule) ? rule.includes(value) : value.length <= 4000 && new RegExp(`^${rule}$`).test(value);
  }

  html(nodes: Node[]): string {
    return nodes.map((node) => {
      const def = this.elements.get(node.type);
      return def ? this.view(def.view, def.props, node.props, node, def, true) : this.html(node.children ?? []);
    }).join('');
  }

  css(nodes: Node[]): string {
    const rules: Record<Breakpoint, string> = { base: '', md: '', sm: '' };
    const types = new Set<Definition>();
    const walk = (list: Node[]): void => list.forEach((node) => {
      const def = this.elements.get(node.type);
      if (def) {
        types.add(def);
        for (const breakpoint of names) for (const [part, properties] of Object.entries(def.styles)) for (const state of states) {
          const set = node.styles[styleKey(part, breakpoint, state)];
          if (set && Object.keys(set).length) rules[breakpoint] += `${selector(`g-${node.id}`, part, state)}{${declarations(properties, set)}}`;
        }
      }
      walk(node.children ?? []);
    });
    walk(nodes);
    let css = '';
    for (const def of types) for (const [part, set] of Object.entries(def.base)) {
      css += `${selector(typeClass(def.type), part, '')}{${Object.entries(set).map((d) => d.join(':')).join(';')}}`;
    }
    for (const breakpoint of names) {
      const media = breakpoints[breakpoint];
      if (rules[breakpoint]) css += media ? `@media ${media}{${rules[breakpoint]}}` : rules[breakpoint];
    }
    return css;
  }

  private view(views: View[], props: Record<string, Rule>, values: Values, node: Node, def: Definition, outer = false): string {
    let html = '';
    for (const view of views) {
      if (view.if !== undefined && read(props, values, view.if) === '') {
        html += this.view(view.else ?? [], props, values, node, def, outer);
      } else if (view.tag !== undefined) {
        const tag = typeof view.tag === 'string' ? view.tag : read(props, values, view.tag.prop);
        const classes = outer ? this.classes(node, def) : view.part ? `gp-${view.part}` : '';
        html += `<${tag}${classes && ` class="${classes}"`}`;
        if (outer && node.anchor !== undefined) html += ` id="${node.anchor}"`;
        for (const [name, source] of Object.entries(view.attrs ?? {})) {
          const plain = typeof source === 'string';
          let value = plain ? source : read(props, values, source.prop);
          if (!plain && source.map) value = source.map[value] ?? '';
          if (value !== '' || (!plain && source.keep)) html += ` ${name}="${escape(value)}"`;
        }
        html += '>';
        if (!voids.includes(tag)) html += `${this.view(view.body ?? [], props, values, node, def)}</${tag}>`;
      } else if (view.each !== undefined) {
        const rule = props[view.each];
        for (const item of (values[view.each] ?? rule.default ?? []) as Fields[]) html += this.view(view.body ?? [], rule.props!, item, node, def);
      } else if (view.prop !== undefined) {
        const value = read(props, values, view.prop);
        html += ['inline', 'rich', 'html'].includes(props[view.prop]?.kind) ? value : escape(value);
      } else {
        html += view.children ? this.html(node.children ?? []) : view.raw;
      }
    }
    return html;
  }

  private classes(node: Node, def: Definition): string {
    const list = [...(node.classes ?? [])];
    if (Object.keys(def.base).length) list.unshift(typeClass(node.type));
    if (Object.keys(node.styles).length) list.unshift(`g-${node.id}`);
    return list.join(' ');
  }
}
