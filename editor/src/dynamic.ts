import { compiler, data, request } from './env';

type Values = Record<string, string>;
const nothing = `data:image/svg+xml,${encodeURIComponent('<svg xmlns="http://www.w3.org/2000/svg" width="1024" height="576"><path fill="#d9d9de" d="M0 0h1024v576H0z"/></svg>')}`;
const escape = (v: string) => v.replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/</g, '&lt;').replace(/>/g, '&gt;');

/** Shows values of a post or the website in place of names like {{post.title}}. A sample gets a grey area for a missing picture. */
export const fill = (html: string, values: Values = data.values, sample = true) => (sample ? html : html.replace(/<img\b[^>]*? src="\{\{(post\.image|site\.logo)\}\}"[^>]*>/g, (tag, name: string) => (values[name] ? tag : ''))).replace(/\{\{([a-z]+(?:\.[\w-]+){1,2})\}\}/g, (all, name: string) =>
  name.startsWith('block.') ? values[name] ?? '' : escape(/^(post\.image|site\.logo)$/.test(name) ? values[name] || nothing : values[name] ?? all));

const known = new Map<string, { html?: string; items?: Values[] } | null>();
const waiting = new Set<() => void>();
/** Calls back when the server has sent what a block shows. */
export const onBlock = (run: () => void) => { waiting.add(run); return () => { waiting.delete(run); }; };

const load = (key: string) => {
  const [name, attributes] = JSON.parse(key);
  return request<{ html?: string; items?: Values[] }>(`${data.site}/blocks`, 'POST', { page: data.id, name, attributes }).then((result) => {
    known.set(key, result);
    waiting.forEach((run) => run());
  });
};
/** Look different for every product of a list, so they come with its other values. */
const perPost = ['gwb/price', 'gwb/rating', 'gwb/summary', 'gwb/addtocart'];
compiler.block = (name, attributes, body) => {
  if (perPost.includes(name)) return `{{block.${name.slice(4)}}}`;
  if (name === 'gwb/sale') return body;
  const key = JSON.stringify([name, attributes]);
  if (!known.has(key)) {
    known.set(key, null);
    load(key).catch(() => known.delete(key));
  }
  const result = known.get(key);
  if (name !== 'gwb/posts' && name !== 'gwb/products') return result?.html ?? '';
  return (result?.items?.length ? result.items : [data.values]).map((values, i) => fill(body, values, i === 0)).join('');
};
/** Menus and posts may have changed in another tab. The old state stays visible until the new one is here. */
export const refresh = () => known.forEach((_, key) => { load(key).catch(() => {}); });
