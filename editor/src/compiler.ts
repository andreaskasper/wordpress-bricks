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
export interface Rule { kind: string; label?: string; default?: Value; values?: string[]; names?: boolean; from?: string; translate?: boolean; when?: Record<string, string[]>; props?: Record<string, Rule> }
export type Source = string | { prop?: string; own?: true; before?: string; after?: string; map?: Record<string, string>; keep?: boolean };
export interface View {
  if?: string; is?: string[]; else?: View[];
  tag?: string | { prop: string }; attrs?: Record<string, Source> | string[]; part?: string;
  each?: string; lines?: string; body?: View[];
  prop?: string; children?: true; raw?: string;
  /** Something the server prints on every request, for example a menu. */
  block?: string; parts?: string[]; own?: string;
}
export interface Definition {
  type: string; label: string; group: string; script: string;
  props: Record<string, Rule>;
  view: View[];
  base: Record<string, Record<string, string>>;
  styles: Record<string, string[]>;
  start: Record<string, Record<string, string>>;
  /** What a new element contains. */
  fill: Omit<Node, 'id'>[];
  css: string;
  /** Selectors of parts whose HTML comes from another plugin. */
  select: Record<string, string>;
  /** New elements get an anchor beginning with this word. */
  anchor: string;
}

/** How an element comes in: where it starts from. It ends the way it is. */
const entrances = {
  'gwb-fade-in': '',
  'gwb-from-below': ';translate:0 32px',
  'gwb-from-above': ';translate:0 -32px',
  'gwb-from-left': ';translate:-32px 0',
  'gwb-from-right': ';translate:32px 0',
  'gwb-zoom-in': ';scale:.9',
};
export const breakpoints = { base: '', md: '(max-width:1024px)', sm: '(max-width:767px)' };
export type Breakpoint = keyof typeof breakpoints;
const names = Object.keys(breakpoints) as Breakpoint[];
const states = ['', 'hover'];
const line: Record<string, Rule> = { line: { kind: 'text' } };
const voids = ['img', 'input', 'br', 'hr', 'source'];

/** Quotes in a text stay as they are, shortcodes need them. */
const escape = (v: string, quotes = true) => v.replace(/&/g, '&amp;').replace(/"/g, quotes ? '&quot;' : '"').replace(/</g, '&lt;').replace(/>/g, '&gt;');
const typeClass = (type: string) => 'gwb-' + type.replace('/', '-');
/** Parts printed by another plugin have names of their own. */
const selector = (name: string, part: string, state: string, def?: Definition) => `.${name}.${name}${part && (def?.select[part] ? ` :is(${def.select[part]})` : ` .gp-${part}`)}${state && `:${state}`}`;
export const styleKey = (part: string, breakpoint: Breakpoint, state: string) => `${part && `${part}/`}${breakpoint}${state && `:${state}`}`;

export function read(props: Record<string, Rule>, values: Values, path: string): string {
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
    if (property === 'animation-name' && set[property] !== 'none') list.push(`animation-timing-function:ease-out;animation-fill-mode:backwards${set['animation-duration'] === undefined ? ';animation-duration:.6s' : ''}`);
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

  /**
   * With mark, every element carries its id and the name of the text it holds, so the editor
   * can find its way back from the page to the tree. The editor removes both after reading.
   */
  html(nodes: Node[], mark = false): string {
    return nodes.map((node) => {
      if (node.type === 'part') {
        const ref = Number.parseInt(String(node.props.ref ?? '')) || 0, id = ` data-gwb-id="${node.id}"`;
        if (!this.live) return ref > 0 ? `<!-- wp:gwb/part {"id":${ref}} /-->` : '';
        // Its first tag stands for the section in the editor. What is inside is changed in the section itself.
        const inner = this.partHtml(ref);
        if (!mark) return inner;
        return inner.startsWith('<') ? inner.replace(/^<[a-z0-9-]+/, (tag) => tag + id) : `<div${id}>${inner}</div>`;
      }
      const def = this.elements.get(node.type);
      const html = def ? this.view(def.view, def.props, node.props, node, def, true, mark) : this.html(node.children ?? [], mark);
      return mark && def && !html ? `<div data-gwb-id="${node.id}"></div>` : html;
    }).join('');
  }

  /** What a block shows in the editor. */
  block: (name: string, attributes: Record<string, string>, body: string) => string = () => '';
  private live = false;

  /** The page as the editor shows it, with everything the server would add later. */
  preview(nodes: Node[]): string {
    this.live = true;
    try { return this.html(nodes, true); } finally { this.live = false; }
  }

  /** Trees of the reusable sections, so the editor can show them. */
  parts = new Map<number, Node[]>();
  private open = new Set<number>();

  private partHtml(ref: number): string {
    if (this.open.has(ref)) return '';
    this.open.add(ref);
    const html = this.html(this.parts.get(ref) ?? []);
    this.open.delete(ref);
    return html;
  }

  /** Styles of the website's own classes. */
  classesCss(classes: { name: string; styles: Node['styles'] }[]): string {
    return names.map((breakpoint) => {
      const rules = classes.flatMap((c) => states.map((state) => {
        const set = c.styles[styleKey('', breakpoint, state)];
        return set && Object.keys(set).length ? `:root ${selector(c.name, '', state)}{${declarations(Object.keys(this.rules), set)}}` : '';
      })).join('');
      return rules && breakpoints[breakpoint] ? `@media ${breakpoints[breakpoint]}{${rules}}` : rules;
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
          if (set && Object.keys(set).length) rules[breakpoint] += `:root ${selector(`g-${node.id}`, part, state, def)}{${declarations(properties, set)}}`;
        }
      }
      walk(node.children ?? []);
    });
    walk(nodes);
    let css = '';
    for (const def of types) {
      for (const [part, set] of Object.entries(def.base)) css += `${selector(typeClass(def.type), part, '', def)}{${Object.entries(set).map((d) => d.join(':')).join(';')}}`;
      css += def.css;
    }
    for (const breakpoint of names) {
      const media = breakpoints[breakpoint];
      if (rules[breakpoint]) css += media ? `@media ${media}{${rules[breakpoint]}}` : rules[breakpoint];
    }
    const frames = Object.entries(entrances).map(([name, from]) => (css.includes(`animation-name:${name};`) ? `@keyframes ${name}{from{opacity:0${from}}}` : '')).join('');
    // Without the keyframes nothing moves and everything is visible, for example in print.
    return css + (frames && `@media screen and (prefers-reduced-motion:no-preference){body{overflow-x:clip}${frames}}`);
  }

  private view(views: View[], props: Record<string, Rule>, values: Values, node: Node, def: Definition, outer = false, mark = false): string {
    let html = '';
    for (const view of views) {
      const test = view.if === undefined ? '1' : read(props, values, view.if);
      if (view.is ? !view.is.includes(test) : test === '') {
        html += this.view(view.else ?? [], props, values, node, def, outer, mark);
      } else if (view.tag !== undefined) {
        const tag = typeof view.tag === 'string' ? view.tag : read(props, values, view.tag.prop);
        const classes = outer ? this.classes(node, def) : view.part ? `gp-${view.part}` : '';
        html += `<${tag}${classes && ` class="${classes}"`}`;
        if (mark) {
          const text = this.textOf(view.body ?? [], props, values);
          html += (outer ? ` data-gwb-id="${node.id}"` : '') + (text && values === node.props ? ` data-gwb-text="${node.id} ${text}"` : '');
        }
        if (outer && node.anchor !== undefined) html += ` id="${node.anchor}"`;
        for (const [name, source] of Object.entries((view.attrs ?? {}) as Record<string, Source>)) {
          const plain = typeof source === 'string';
          let value = plain ? source : source.own ? node.id : read(props, values, source.prop!);
          if (!plain && source.map) value = source.map[value] ?? '';
          if (value !== '' && !plain) value = (source.before ?? '') + value + (source.after ?? '');
          if (value !== '' || (!plain && source.keep)) html += ` ${name}="${escape(value)}"`;
        }
        html += '>';
        if (!voids.includes(tag)) html += `${this.view(view.body ?? [], props, values, node, def, false, mark)}</${tag}>`;
      } else if (view.each !== undefined) {
        const rule = props[view.each];
        for (const item of (values[view.each] ?? rule.default ?? []) as Fields[]) html += this.view(view.body ?? [], rule.props!, item, node, def, false, mark);
      } else if (view.lines !== undefined) {
        for (const text of read(props, values, view.lines).split('\n')) if (text) html += this.view(view.body ?? [], { ...props, ...line }, { ...values, line: text }, node, def, false, mark);
      } else if (view.block !== undefined) {
        const list = [...(view.own ? [[view.own, node.id]] : []), ...((view.attrs ?? []) as string[]).map((name) => [name, read(props, values, name)]).filter(([, value]) => value !== '')];
        const body = view.body && this.view(view.body, props, values, node, def, false, mark);
        const open = `<!-- wp:${view.block} ${list.length ? `{${list.map(([name, value]) => `"${name}":"${value}"`).join(',')}} ` : ''}`;
        html += this.live ? this.block(view.block, Object.fromEntries(list), body ?? '') : body === undefined ? `${open}/-->` : `${open}-->${body}<!-- /wp:${view.block} -->`;
      } else if (view.prop !== undefined) {
        const value = read(props, values, view.prop);
        html += ['inline', 'rich', 'html'].includes(props[view.prop]?.kind) ? value : escape(value, false);
      } else {
        html += view.children ? this.html(node.children ?? [], mark) : view.raw;
      }
    }
    return html;
  }

  /** The property a tag shows as its only content, if it is a text people can type into. */
  private textOf(body: View[], props: Record<string, Rule>, values: Values): string {
    if (body.length !== 1) return '';
    const [view] = body;
    if (view.if !== undefined && read(props, values, view.if) === '') return this.textOf(view.else ?? [], props, values);
    return view.prop !== undefined && view.tag === undefined && ['text', 'inline', 'rich'].includes(props[view.prop]?.kind) ? view.prop : '';
  }

  private classes(node: Node, def: Definition): string {
    const list = [...(node.classes ?? [])];
    if (Object.keys(def.base).length || def.css) list.unshift(typeClass(node.type));
    if (Object.keys(node.styles).length) list.unshift(`g-${node.id}`);
    return list.join(' ');
  }
}
