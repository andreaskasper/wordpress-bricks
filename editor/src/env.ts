import { Compiler, type Definition, type Node } from './compiler';

export interface Token { id: string; name: string; value: string }
export interface Class { name: string; styles: Node['styles'] }
export interface Site { colors: Token[]; fonts: Token[]; sizes: Token[]; classes: Class[]; css: string }
export interface Part { id: number; title: string; root: Node[] }

interface Data {
  id: number; full: boolean; css: boolean; site: string; edit: string; new: string; panel: string; fonts: string[]; fontPage: string; parts: Part[];
  options: Record<string, [string, string][]>; fields: Record<string, string>; values: Record<string, string>;
  design: { design: Site; version: string }; designDraft: Site | null;
  page: { root: Node[]; version: string; draft: { root: Node[]; time: string } | null };
  title: string; status: string; publish: boolean; upload: boolean; replaces: boolean; lockedBy: string;
  canvas: string; view: string; back: string; api: string; media: string; nonce: string; locale: string;
  definition: { elements: Definition[]; rules: Record<string, string | string[]>; kinds: Record<string, string>; groups: Record<string, string[]> };
  strings: Record<string, string>;
}
export const data = JSON.parse(document.getElementById('data')!.textContent!) as Data;
export const compiler = new Compiler(data.definition.elements, data.definition.rules);
compiler.parts = new Map(data.parts.map((part) => [part.id, part.root]));
export const tokens = { colors: 'color', fonts: 'font', sizes: 'size' } as const;
export const tokenValue = (group: keyof typeof tokens, id: string) => `var(--gwb-${tokens[group]}-${id})`;

/** The same rules the server writes into the stylesheet of the website, without the fonts. */
export const siteCss = (site: Site): string => {
  const list = (Object.keys(tokens) as (keyof typeof tokens)[]).flatMap((group) => site[group].map((token) => `--gwb-${tokens[group]}-${token.id}:${token.value}`));
  return (list.length ? `:root{${list.join(';')}}` : '') + compiler.classesCss(site.classes) + site.css;
};
export function partsCss(nodes: Node[], seen = new Set<number>()): string {
  return nodes.map((node) => {
    const ref = node.type === 'part' ? Number(node.props.ref) : 0, root = compiler.parts.get(ref);
    if (root && !seen.has(ref)) { seen.add(ref); return partsCss(root, seen) + compiler.css(root); }
    return partsCss(node.children ?? [], seen);
  }).join('');
}

/** Translates an English text. %s is replaced by the value. */
export const t = (text: string, value = ''): string => (data.strings[text] ?? text).replace('%s', () => value);
/** "font-size" becomes "Font size", then translated. */
export const words = (name: string): string => {
  const plain = name.replace(/^(--)?gwb-/, '').replace(/[-_]/g, ' ');
  return t(plain.charAt(0).toUpperCase() + plain.slice(1));
};

export async function request<T>(url: string, method = 'GET', body?: FormData | object): Promise<T> {
  const json = body !== undefined && !(body instanceof FormData);
  const response = await fetch(url, {
    method, headers: { 'X-WP-Nonce': data.nonce, ...(json ? { 'Content-Type': 'application/json' } : {}) },
    ...(body === undefined ? {} : { body: json ? JSON.stringify(body) : (body as FormData) }),
  });
  const result = await response.json().catch(() => ({}));
  if (!response.ok) throw Object.assign(new Error(result.message ?? response.statusText), { status: response.status });
  return result as T;
}
