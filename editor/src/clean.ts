import type { Compiler, Fields, Node, Rule, Value, Values } from './compiler';

const url = /^(?:https?:\/\/|mailto:|tel:|sms:|(?![a-zA-Z][a-zA-Z0-9+.-]*:))[^\x00-\x20"<>\\\x7f]*$/;
export const objects: Record<string, Record<string, Rule>> = {
  link: { url: { kind: 'url' }, target: { kind: 'enum', values: ['_blank'] }, rel: { kind: 'text' } },
  image: { id: { kind: 'number' }, url: { kind: 'url' }, alt: { kind: 'text' }, width: { kind: 'number' }, height: { kind: 'number' }, srcset: { kind: 'srcset' }, sizes: { kind: 'text' } },
};
const icon = /^[MmZzLlHhVvCcSsQqTtAa0-9 ,.-]{1,8000}$/;
const srcset = /^(?:https?:\/\/|\/)[^\x00-\x20"<>\\\x7f,]+ [0-9]{1,5}w(?:, (?:https?:\/\/|\/)[^\x00-\x20"<>\\\x7f,]+ [0-9]{1,5}w){0,19}$/;
/** One or more email addresses. */
export const validMail = (value: string) => value === '' || /^(?:[^\s@<>",;]+@[^\s@<>",;]+\.[^\s@<>",;]+(?:, ?(?=\S)|$)){1,10}$/.test(value);
export const validUrl = (value: string) => url.test(value);

/** Removes everything from HTML that could run. */
function harmless(html: string): string {
  const doc = new DOMParser().parseFromString(html, 'text/html');
  doc.querySelectorAll('script,style,iframe,object,embed,link,meta,base,form,svg,math,template').forEach((e) => e.remove());
  for (const element of doc.body.querySelectorAll('*')) for (const { name, value } of [...element.attributes]) {
    if (name.startsWith('on') || name === 'style' || name === 'srcdoc' || (['href', 'src', 'action', 'formaction', 'xlink:href'].includes(name) && !url.test(value))) element.removeAttribute(name);
  }
  return doc.body.innerHTML;
}

function props(rules: Record<string, Rule>, given: unknown): Values {
  const out: Values = {}, values = (given && typeof given === 'object' ? given : {}) as Record<string, unknown>;
  for (const [name, rule] of Object.entries(rules)) {
    const value = values[name];
    if (rule.kind === 'list') {
      if (Array.isArray(value)) out[name] = value.map((item) => props(rule.props!, item) as Fields);
    } else if (objects[rule.kind]) {
      const fields = props(objects[rule.kind], value) as Fields;
      if (Object.keys(fields).length) out[name] = fields;
    } else if (typeof value === 'string') {
      const ok: Value | null = rule.kind === 'enum' ? (rule.values!.includes(value) ? value : null)
        : rule.kind === 'url' ? (url.test(value) ? value : null)
          : rule.kind === 'icon' ? (icon.test(value) ? value : null)
          : rule.kind === 'ref' ? (/^[a-zA-Z0-9_]{1,64}(?:-[a-zA-Z0-9_]+)*$/.test(value) ? value : null)
          : rule.kind === 'key' ? (/^[a-z][a-z0-9]{0,15}$/.test(value) ? value : null)
          : rule.kind === 'mail' ? (validMail(value) ? value : null)
          : rule.kind === 'srcset' ? (srcset.test(value) ? value : null)
          : rule.kind === 'number' ? (/^-?[0-9]{1,9}(\.[0-9]{1,4})?$/.test(value) ? value : null)
            : ['inline', 'rich', 'html'].includes(rule.kind) ? harmless(value) : value;
      if (ok !== null) out[name] = ok;
    }
  }
  return out;
}

/** The clipboard can hold anything, also from another website. The server checks again when saving. */
export function cleanPaste(compiler: Compiler, given: unknown, depth = 0): Node[] {
  if (!Array.isArray(given) || depth > 40) return [];
  return given.flatMap((raw): Node[] => {
    const def = typeof raw?.type === 'string' ? compiler.elements.get(raw.type) : undefined;
    if (!def) return [];
    const styles: Node['styles'] = {};
    for (const [key, set] of Object.entries(raw.styles ?? {})) {
      const kept = Object.entries(set ?? {}).filter(([name, value]) => typeof value === 'string' && compiler.validStyle(name, value)) as [string, string][];
      if (kept.length) styles[key] = Object.fromEntries(kept);
    }
    const classes = Array.isArray(raw.classes) ? raw.classes.filter((c: unknown) => typeof c === 'string' && /^-?[_a-zA-Z][_a-zA-Z0-9-]{0,99}$/.test(c)) : [];
    return [{
      id: '', type: def.type, props: props(def.props, raw.props), styles,
      ...(typeof raw.name === 'string' ? { name: raw.name.slice(0, 100) } : {}),
      ...(classes.length ? { classes } : {}),
      ...(Array.isArray(raw.children) || holdsChildren(def.view) ? { children: cleanPaste(compiler, raw.children, depth + 1) } : {}),
    }];
  });
}

/** Whether an element has a place for other elements. */
export function holdsChildren(views: import('./compiler').View[]): boolean {
  return views.some((view) => view.children || holdsChildren(view.body ?? []) || holdsChildren(view.else ?? []));
}
