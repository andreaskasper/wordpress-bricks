import { useContext, useEffect, useId, useRef, useState } from 'preact/hooks';
import { createContext, type ComponentChildren } from 'preact';
import { validMail, validUrl } from './clean';
import type { Breakpoint, Definition, Fields, Node, Rule, Value, Values } from './compiler';
import { read, styleKey } from './compiler';
import { compiler, data, request, t, tokenValue, tokens, words, type Site, type Token } from './env';
import { Icon, Tool } from './icons';
import { Menu } from './panels';

type Set = (value: Value | undefined, key: string) => void;

export const sizes: [Breakpoint, string, number, string][] = [['base', 'Desktop', 1280, 'desktop'], ['md', 'Tablet', 820, 'tablet'], ['sm', 'Phone', 390, 'phone']];
/** The screen size whose design is shown, for the small buttons at each setting. */
export const Screens = createContext<{ now: Breakpoint; set: (size: Breakpoint) => void }>({ now: 'base', set: () => {} });

function Screen({ label }: { label: string }) {
  const { now, set } = useContext(Screens), [at, setAt] = useState<HTMLElement | null>(null);
  const [, name, , icon] = sizes.find(([size]) => size === now)!;
  return <><Tool icon={icon} class={now === 'base' ? 'screen' : 'screen on'} label={`${label}: ${t(name)}`} onClick={(e) => setAt(at ? null : e.currentTarget)} />
    {at ? <Menu at={at} label={t('Screen size')} close={() => setAt(null)}>{sizes.map(([size, name, , icon]) => <button aria-pressed={size === now} onClick={() => { setAt(null); set(size); }}><Icon type={icon} />{t(name)}</button>)}</Menu> : null}</>;
}

function Row({ label, id, screen, children }: { label: string; id: string; screen?: boolean; children: ComponentChildren }) {
  return <div class="row">{screen ? <span class="name"><label for={id}>{label}</label><Screen label={label} /></span> : <label for={id}>{label}</label>}{children}</div>;
}

/** An input that hands on only valid values and shows when what it holds is not one. */
export function Checked({ id, value, placeholder, label, list, check, set }: { id?: string; list?: string; value: string; placeholder?: string; label?: string; check: (v: string) => string | null; set: (v: string) => void }) {
  const [draft, setDraft] = useState(value), active = useRef(false);
  useEffect(() => { if (!active.current) setDraft(value); }, [value]);
  const bad = draft.trim() !== '' && check(draft.trim()) === null;
  return <input id={id} list={list} aria-label={label} value={draft} placeholder={placeholder} aria-invalid={bad} spellcheck={false}
    onFocus={() => { active.current = true; }}
    onBlur={() => { active.current = false; setDraft(value); }}
    onInput={(e) => { const v = e.currentTarget.value; setDraft(v); const ok = v.trim() === '' ? '' : check(v.trim()); if (ok !== null) set(ok); }} />;
}

/* ---------- content ---------- */

/** What people without the whole editor may change. The server checks the same list. */
const simple = ['text', 'lines', 'inline', 'rich', 'link', 'url', 'image', 'icon', 'list'];

export function Content({ node, def, set }: { node: Node; def: Definition; set: Set }) {
  return <>{Object.entries(def.props).filter(([, rule]) => data.full || simple.includes(rule.kind)).map(([name, rule]) => <Field key={name} name={name} rule={rule} value={node.props[name]} set={(v, k) => set(v === undefined ? undefined : v, `${name} ${k}`)} />)}</>;
}

function Field({ name, rule, value, set }: { name: string; rule: Rule; value: Value | undefined; set: Set }) {
  const id = useId(), label = rule.label ? t(rule.label) : words(name), now = (value ?? rule.default ?? '') as string;
  const box = () => document.getElementById(id) as HTMLInputElement;
  const insert = (field: string) => { const { selectionStart: from, selectionEnd: to } = box(); set(now.slice(0, from ?? now.length) + field + now.slice(to ?? now.length), ''); };
  switch (rule.kind) {
    case 'key': return null;
    case 'mail':
      return <Row label={label} id={id}><Checked id={id} value={now} placeholder={t('Email of the website')} check={(v) => (validMail(v) ? v : null)} set={(v) => set(v || undefined, 'typing')} /></Row>;
    case 'lines':
      return <div class="row tall"><label for={id}>{label}</label><textarea id={id} rows={4} value={now} onInput={(e) => set(e.currentTarget.value, 'typing')} /></div>;
    case 'ref':
      return <Row label={label} id={id}><select id={id} value={now} onChange={(e) => set(e.currentTarget.value || undefined, '')}><option value="">{t('Automatic')}</option>{(data.options[rule.from!] ?? []).map(([v, name]) => <option value={v}>{name}</option>)}</select></Row>;
    case 'enum':
      return <Row label={label} id={id}><select id={id} value={now} onChange={(e) => set(e.currentTarget.value, '')}>{rule.values!.map((v) => <option value={v}>{rule.names ? words(v) : v}</option>)}</select></Row>;
    case 'bool':
      return <Row label={label} id={id}><input id={id} type="checkbox" checked={now === '1'} onChange={(e) => set(e.currentTarget.checked ? '1' : '', '')} /></Row>;
    case 'number':
      return <Row label={label} id={id}><Checked id={id} value={now} check={(v) => (/^-?[0-9]{1,9}(\.[0-9]{1,4})?$/.test(v) ? v : null)} set={(v) => set(v || undefined, 'typing')} /></Row>;
    case 'url':
      return <Row label={label} id={id}><Checked id={id} value={now} check={(v) => (validUrl(v) ? v : null)} set={(v) => set(v, 'typing')} /><Dynamic kind="url" pick={(v) => set(v, '')} /></Row>;
    case 'link':
      return <Link label={label} value={(value ?? rule.default ?? {}) as Fields} set={set} />;
    case 'icon':
      return <IconField label={label} value={now} set={set} />;
    case 'image':
      return <Image label={label} value={(value ?? rule.default ?? {}) as Fields} set={set} />;
    case 'list':
      return <List label={label} rule={rule} items={(value ?? rule.default ?? []) as Fields[]} set={set} />;
    case 'text':
      return <Row label={label} id={id}><input id={id} value={now} onInput={(e) => set(e.currentTarget.value, 'typing')} /><Dynamic kind="text" pick={insert} /></Row>;
    default:
      return <div class="row tall"><label for={id}>{label}</label>{rule.kind === 'html' ? null : <Dynamic kind="text" pick={insert} />}<textarea id={id} rows={rule.kind === 'inline' ? 2 : 6} value={now} onInput={(e) => set(e.currentTarget.value, 'typing')} /></div>;
  }
}

/** Offers values that differ from post to post, like the title. */
function Dynamic({ kind, pick }: { kind: 'text' | 'url' | 'image'; pick: (field: string) => void }) {
  const kindOf = (name: string) => (/^(post\.image|site\.logo)$/.test(name) ? 'image' : /url$/.test(name) ? 'url' : 'text');
  const list = Object.entries(data.fields).filter(([name]) => kindOf(name) === kind || (kind === 'url' && (name === 'post.image' || name.startsWith('post.meta.'))));
  if (!data.full) return null;
  return <select class="dynamic" value="" aria-label={t('Insert dynamic value')} title={t('Insert dynamic value')} onChange={(e) => { if (e.currentTarget.value) pick(`{{${e.currentTarget.value}}}`); e.currentTarget.value = ''; }}>
    <option value="">{'{ }'}</option>{list.map(([name, label]) => <option value={name}>{label}</option>)}</select>;
}

function Link({ label, value, set }: { label: string; value: Fields; set: Set }) {
  const id = useId();
  return <fieldset><legend>{label}</legend>
    <Row label={t('Address')} id={id}><Checked id={id} value={value.url ?? ''} placeholder="https://" check={(v) => (validUrl(v) ? v : null)} set={(url) => set({ ...value, url }, 'url')} /><Dynamic kind="url" pick={(url) => set({ ...value, url }, '')} /></Row>
    <Row label={t('Open in new tab')} id={`${id}t`}><input id={`${id}t`} type="checkbox" checked={value.target === '_blank'} onChange={(e) => { const { target, ...rest } = value; set(e.currentTarget.checked ? { ...rest, target: '_blank' } : rest, 'target'); }} /></Row>
  </fieldset>;
}

function Image({ label, value, set }: { label: string; value: Fields; set: Set }) {
  const id = useId(), [open, setOpen] = useState(false);
  return <fieldset><legend>{label}</legend>
    {value.url?.startsWith('{{') ? <p>{t('Dynamic value')}: {data.fields[value.url.slice(2, -2)] ?? value.url}</p> : value.url ? <img class="preview" src={value.url} alt="" /> : null}
    <div class="buttons"><button onClick={() => setOpen(true)}>{t(value.url ? 'Replace image' : 'Choose image')}</button>
      {value.url ? <button onClick={() => set({}, '')}>{t('Remove')}</button> : null}<Dynamic kind="image" pick={(url) => set({ url, alt: '' }, '')} /></div>
    {value.url ? <Row label={t('Alternative text')} id={id}><input id={id} value={value.alt ?? ''} onInput={(e) => set({ ...value, alt: e.currentTarget.value }, 'alt')} /></Row> : null}
    {open ? <MediaPicker close={() => setOpen(false)} pick={(image) => { set(image, ''); setOpen(false); }} /> : null}
  </fieldset>;
}

function IconField({ label, value, set }: { label: string; value: string; set: Set }) {
  const [open, setOpen] = useState(false);
  return <div class="row"><span>{label}</span><div class="buttons"><button onClick={() => setOpen(true)} aria-label={`${label}: ${t('Choose icon')}`}><svg class="solid" viewBox="0 0 16 16" aria-hidden="true"><path d={value} /></svg>{t('Choose icon')}</button>
    {value ? <button onClick={() => set('', '')}>{t('Remove')}</button> : null}</div>
    {open ? <IconPicker close={() => setOpen(false)} pick={(d) => { set(d, ''); setOpen(false); }} /> : null}</div>;
}

const iconFile = new URL('icons.json', (document.currentScript as HTMLScriptElement).src);
let icons: Promise<Record<string, string>> | undefined;

function IconPicker({ pick, close }: { pick: (outline: string) => void; close: () => void }) {
  const dialog = useRef<HTMLDialogElement>(null), [all, setAll] = useState<[string, string][]>([]), [search, setSearch] = useState(''), [problem, setProblem] = useState('');
  useEffect(() => {
    dialog.current!.showModal();
    icons ??= fetch(iconFile).then((r) => r.json());
    icons.then((list) => setAll(Object.entries(list)), (e) => { icons = undefined; setProblem(e.message); });
  }, []);
  const wanted = search.toLowerCase().trim().split(/\s+/), found = all.filter(([name]) => wanted.every((word) => name.includes(word)));
  return <dialog ref={dialog} class="media icons" aria-label={t('Choose icon')} onClose={close}>
    <header><h2>{t('Choose icon')}</h2><input type="search" aria-label={t('Search')} placeholder={t('Search, in English')} value={search} onInput={(e) => setSearch(e.currentTarget.value)} />
      <button onClick={() => dialog.current!.close()}>{t('Close')}</button></header>
    {problem ? <p role="status">{problem}</p> : null}
    {all.length && !found.length ? <p>{t('No icons found.')}</p> : null}
    <div class="grid">{found.slice(0, 240).map(([name, d]) => <button key={name} title={name} aria-label={name} onClick={() => pick(d)}><svg class="solid" viewBox="0 0 16 16" aria-hidden="true"><path d={d} /></svg></button>)}</div>
    {found.length > 240 ? <p>{t('%s more. Search to narrow them down.', String(found.length - 240))}</p> : null}
  </dialog>;
}

function List({ label, rule, items, set }: { label: string; rule: Rule; items: Fields[]; set: Set }) {
  const swap = (a: number, b: number) => { const next = [...items]; [next[a], next[b]] = [next[b], next[a]]; set(next, ''); };
  return <fieldset><legend>{label}</legend>
    {items.map((item, i) => <details key={i}><summary>{String(Object.entries(item).find(([name, v]) => ['text', 'inline', 'rich'].includes(rule.props![name]?.kind) && v)?.[1] ?? t('Item %s', String(i + 1))).replace(/<[^>]*>/g, '')}</summary>
      {Object.entries(rule.props!).filter(([, sub]) => Object.entries(sub.when ?? {}).every(([other, values]) => values.includes(read(rule.props!, item, other)))).map(([name, sub]) => <Field key={name} name={name} rule={sub} value={(item as Values)[name]} set={(v, k) => { const next = { ...(item as Values) }; if (v === undefined) delete next[name]; else next[name] = v; set(items.with(i, next as Fields), `${i} ${name} ${k}`); }} />)}
      <div class="buttons"><button disabled={!i} onClick={() => swap(i, i - 1)}>{t('Up')}</button><button disabled={i === items.length - 1} onClick={() => swap(i, i + 1)}>{t('Down')}</button><button onClick={() => set(items.toSpliced(i, 1), '')}>{t('Remove')}</button></div>
    </details>)}
    <button onClick={() => set([...items, {}], '')}>{t('Add item')}</button></fieldset>;
}

interface Media { id: number; source_url: string; alt_text: string; title: { rendered: string }; media_details?: { width?: number; height?: number; sizes?: Record<string, { source_url: string; width: number; height: number }> } }

/** Smaller versions of the same picture, so that phones load less. Cropped ones are left out. */
function versions(m: Media): Fields {
  const { width = 0, height = 0, sizes = {} } = m.media_details ?? {};
  const same = new Map(Object.values(sizes).filter((s) => s.width < width && Math.abs(s.height - (s.width * height) / width) <= 1).map((s) => [s.width, s.source_url]));
  if (!width || !same.size) return {};
  const list = [...same, [width, m.source_url] as [number, string]].sort(([a], [b]) => a - b);
  return { srcset: list.map(([w, url]) => `${url} ${w}w`).join(', '), sizes: `(max-width: ${width}px) 100vw, ${width}px` };
}

function MediaPicker({ pick, close }: { pick: (image: Fields) => void; close: () => void }) {
  const dialog = useRef<HTMLDialogElement>(null), [items, setItems] = useState<Media[] | null>(null), [search, setSearch] = useState(''), [problem, setProblem] = useState('');
  const use = (m: Media) => pick({ id: String(m.id), url: m.source_url, alt: m.alt_text, ...(m.media_details?.width ? { width: String(m.media_details.width), height: String(m.media_details.height) } : {}), ...versions(m) });
  const address = (query: string) => `${data.media}${data.media.includes('?') ? '&' : '?'}${query}`;
  useEffect(() => dialog.current!.showModal(), []);
  useEffect(() => {
    let current = true;
    const wait = setTimeout(() => request<Media[]>(address(`media_type=image&per_page=60&search=${encodeURIComponent(search)}`)).then((list) => { if (current) setItems(list); }, (e) => { if (current) setProblem(e.message); }), search ? 300 : 0);
    return () => { current = false; clearTimeout(wait); };
  }, [search]);
  async function upload(file: File) {
    setProblem(t('Uploading…'));
    const form = new FormData();
    form.append('file', file);
    try {
      use(await request<Media>(data.media, 'POST', form));
    } catch (e) { setProblem((e as Error).message); }
  }
  return <dialog ref={dialog} class="media" aria-label={t('Choose image')} onClose={close}>
    <header><h2>{t('Choose image')}</h2><input type="search" aria-label={t('Search')} placeholder={t('Search')} value={search} onInput={(e) => setSearch(e.currentTarget.value)} />
      {data.upload ? <label class="button">{t('Upload')}<input type="file" accept="image/*" onChange={(e) => { const file = e.currentTarget.files?.[0]; if (file) upload(file); }} /></label> : null}
      <button onClick={() => dialog.current!.close()}>{t('Close')}</button></header>
    {problem ? <p role="status">{problem}</p> : null}
    {items && !items.length ? <p>{t('No images found.')}</p> : null}
    <div class="grid">{items?.map((m) => <button key={m.id} title={m.title.rendered} onClick={() => use(m)}><img src={m.media_details?.sizes?.thumbnail?.source_url ?? m.source_url} alt={m.alt_text || m.title.rendered} loading="lazy" /></button>)}</div>
  </dialog>;
}

/* ---------- design ---------- */

const sides = ['top', 'right', 'bottom', 'left'];
const titles: Record<string, string> = { slides: 'Slides', place: 'Position and size', layout: 'Arrangement', box: 'Background and border', text: 'Typography', entrance: 'Entrance animation' };
const larger: Record<Breakpoint, Breakpoint[]> = { base: [], md: ['base'], sm: ['md', 'base'] };

/** 12 becomes 12px where a length is expected, and 12s where a time is. */
export function styleValue(name: string, value: string): string | null {
  if (compiler.validStyle(name, value)) return value;
  const number = /^-?[0-9]+([.,][0-9]+)?$/.test(value) ? value.replace(',', '.') : '';
  return ['px', 's'].map((unit) => number + unit).find((v) => number && compiler.validStyle(name, v)) ?? null;
}

const isEntrance = (name: string) => data.definition.groups.entrance.includes(name);
/** What sits around an element is under Advanced, like in other builders. How it looks is under Design. */
const isAdvanced = (name: string) => data.definition.groups.place.includes(name) || isEntrance(name) || name.startsWith('padding-');

export function Design({ node, def, advanced, breakpoint, site, ofClass, set }: { node: Pick<Node, 'styles'>; def: Pick<Definition, 'styles' | 'base'>; advanced: boolean; breakpoint: Breakpoint; site: Site; ofClass: boolean; set: (key: string, changes: Record<string, string>) => void }) {
  const parts = advanced ? [''] : Object.keys(def.styles).filter((p) => p || def.styles[p].some((name) => !isAdvanced(name)));
  const [chosen, setPart] = useState(''), [state, setState] = useState('');
  const part = parts.includes(chosen) ? chosen : parts[0] ?? '';
  const allowed = (def.styles[part] ?? []).filter((name) => (part || isAdvanced(name) === advanced) && !(isEntrance(name) && (state || ofClass))), key = styleKey(part, breakpoint, state), own = node.styles[key] ?? {};
  const inherited = (name: string) => {
    for (const bp of state ? [breakpoint, ...larger[breakpoint]] : larger[breakpoint]) {
      const value = (state && bp !== breakpoint ? node.styles[styleKey(part, bp, state)]?.[name] : undefined) ?? node.styles[styleKey(part, bp, '')]?.[name];
      if (value) return value;
    }
    const base = def.base[part] ?? {}, side = /^(margin|padding)-(top|right|bottom|left)$/.exec(name);
    if (base[name] || !side || !base[side[1]]) return base[name] ?? '';
    const all = base[side[1]].split(' '), at = sides.indexOf(side[2]);
    return all[at] ?? all[at - 2] ?? all[0];
  };
  const used = new Set<string>();
  const groups = Object.entries(data.definition.groups).map(([name, all]) => [titles[name] ?? words(name), all.filter((p) => allowed.includes(p) && !used.has(p) && used.add(p))] as const);
  const rest = allowed.filter((p) => !used.has(p));
  if (rest.length) groups.find(([title]) => title === titles.layout)![1].push(...rest);
  // Texts start with their typography, everything that holds elements with its arrangement.
  if (!allowed.some((name) => name === 'flex-direction' || name === 'grid-template-columns')) groups.sort(([a], [b]) => Number(b === titles.text) - Number(a === titles.text));
  const shown = groups.filter(([, list]) => list.length);
  const put = (changes: Record<string, string>) => set(key, changes);
  return <>
    <datalist id="sizes">{site.sizes.map((s) => <option value={tokenValue('sizes', s.id)}>{t(s.name)}</option>)}</datalist>
    <Fonts site={site} />
    {parts.length > 1 ? <div class="buttons" role="group" aria-label={t('Part')}>{parts.map((p) => <button aria-pressed={p === part} onClick={() => setPart(p)}>{p ? words(p) : t('Whole element')}</button>)}</div> : null}
    <div class="buttons halves" role="group" aria-label={t('State')}><button aria-pressed={!state} onClick={() => setState('')}>{t('Normal')}</button><button aria-pressed={state === 'hover'} onClick={() => setState('hover')}>{t('On hover')}</button></div>
    {shown.map(([title, list], i) => <Group key={title} title={title} first={!i} changed={list.some((name) => own[name])}><summary>{t(advanced && title === titles.box ? 'Inner spacing' : title)}</summary>
      {list.map((name) => {
        const side = /^(margin|padding|border)-(top|right|bottom|left)(-width)?$/.exec(name);
        if (side) return side[2] === 'top' ? <Sides key={name + key} kind={side[1]} end={side[3] ?? ''} own={own} inherited={inherited} put={put} /> : null;
        return <Style key={name + key} name={name} value={own[name] ?? ''} inherited={inherited(name)} site={site} set={(v) => put({ [name]: v })} />;
      })}</Group>)}
  </>;
}

/** Groups somebody opened or closed stay like that for the next element. */
const opened = new Map<string, boolean>();
function Group({ title, first, changed, children }: { title: string; first: boolean; changed: boolean; children: ComponentChildren }) {
  const [open, setOpen] = useState(opened.get(title) ?? first);
  return <details class={changed ? 'changed' : ''} open={open} onToggle={(e) => { const now = e.currentTarget.open; if (now !== open) { opened.set(title, now); setOpen(now); } }}>{children}</details>;
}

/** Fonts to choose from: those of the website, installed ones and what every device has. */
export function Fonts({ site, own = true }: { site: Site; own?: boolean }) {
  return <datalist id={own ? 'fonts' : 'families'}>{own ? site.fonts.map((f) => <option value={tokenValue('fonts', f.id)}>{t(f.name)}</option>) : null}
    {data.fonts.map((f) => <option value={`"${f}", sans-serif`}>{f}</option>)}
    {['system-ui, sans-serif', 'Georgia, serif', 'ui-monospace, monospace'].map((f) => <option value={f} />)}</datalist>;
}

const groupOf: Record<string, 'colors' | 'fonts' | 'sizes'> = { color: 'colors', font: 'fonts', length: 'sizes', lengthauto: 'sizes', lengthnone: 'sizes', radius: 'sizes', spacing: 'sizes' };

export function Color({ value, label, set }: { value: string; label: string; set: (v: string) => void }) {
  const hex = /^#[0-9a-f]{6}/i.test(value) ? value.slice(0, 7) : /^#[0-9a-f]{3,4}$/i.test(value) ? `#${[...value.slice(1, 4)].map((c) => c + c).join('')}` : '#000000';
  return <input type="color" aria-label={label} class={value ? '' : 'unset'} value={hex} onInput={(e) => set(e.currentTarget.value)} />;
}

function Style({ name, value, inherited, site, set }: { name: string; value: string; inherited: string; site: Site; set: (v: string) => void }) {
  const id = useId(), rule = data.definition.rules[name], kind = data.definition.kinds[name], label = words(name);
  if (name === 'text-align') return <Row label={label} id={id} screen><span class="choice" id={id} role="group" aria-label={label}>{alignments().map(([v, title]) => <Tool icon={v} label={title} class={!value && inherited === v ? 'from' : ''} aria-pressed={value === v} onClick={() => set(value === v ? '' : v)} />)}</span></Row>;
  if (Array.isArray(rule)) return <Row label={label} id={id} screen><select id={id} value={value} onChange={(e) => set(e.currentTarget.value)}><option value="">{inherited ? `(${inherited})` : '–'}</option>{rule.map((v) => <option value={v}>{v.startsWith('gwb-') ? words(v) : v}</option>)}</select></Row>;
  const group = groupOf[kind], list = group ? site[group] : [];
  const find = (v: string): Token | undefined => list.find((token) => tokenValue(group, token.id) === v);
  const token = find(value), shown = value || find(inherited)?.value || inherited;
  // A value of the website is shown by its name. It follows when the website changes.
  return <Row label={label} id={id} screen><span class="value">
    {token ? <button id={id} class="token" title={t('Remove')} onClick={() => set('')}>{group === 'colors' ? <i style={{ background: token.value }} /> : null}<span>{t(token.name)}</span> ×</button> : <>
      {kind === 'color' ? <Color value={shown} label={t('Pick a color')} set={set} /> : null}
      <Checked id={id} value={value} list={group === 'fonts' ? 'fonts' : group === 'sizes' ? 'sizes' : undefined} placeholder={find(inherited) ? t(find(inherited)!.name) : inherited} check={(v) => styleValue(name, v)} set={set} /></>}
    {list.length && (group !== 'sizes' || name === 'font-size') ? <Global label={label} group={group} list={list} value={value} set={set} /> : null}</span></Row>;
}

const alignments = () => [['start', t('Left')], ['center', t('Centered')], ['end', t('Right')], ['justify', t('Justified')]];

/** The globe: a value of the whole website instead of an own one. */
function Global({ label, group, list, value, set }: { label: string; group: keyof typeof tokens; list: Token[]; value: string; set: (v: string) => void }) {
  const [at, setAt] = useState<HTMLElement | null>(null), used = list.some((token) => tokenValue(group, token.id) === value);
  return <><Tool icon="globe" class="global" label={`${label}: ${t('Value of the website')}`} aria-pressed={used} onClick={(e) => setAt(at ? null : e.currentTarget)} />
    {at ? <Menu at={at} label={t('Value of the website')} close={() => setAt(null)}>{list.map((token) => { const v = tokenValue(group, token.id); return <button aria-pressed={v === value} onClick={() => { setAt(null); set(v); }}>
      {group === 'colors' ? <i style={{ background: token.value }} /> : null}<span style={group === 'fonts' ? { fontFamily: token.value } : {}}>{t(token.name)}</span>{group === 'sizes' ? <small>{token.value}</small> : null}</button>; })}</Menu> : null}</>;
}

function Sides({ kind, end, own, inherited, put }: { kind: string; end: string; own: Record<string, string>; inherited: (name: string) => string; put: (changes: Record<string, string>) => void }) {
  const names = sides.map((side) => `${kind}-${side}${end}`), values = names.map((n) => own[n] ?? '');
  const [linked, setLinked] = useState(values.every((v) => v === values[0]));
  const label = words(`${kind}${end}`);
  return <div class="sides" role="group" aria-label={label}><span class="name">{label}<Screen label={label} /></span>
    <button class="link" aria-pressed={linked} title={t('Same on all sides')} aria-label={t('Same on all sides')} onClick={() => setLinked(!linked)}><svg viewBox="0 0 16 16" aria-hidden="true"><path d="M7 9l2-2M6 5l1.5-1.5a2.5 2.5 0 013.5 3.5L9.500 8.500M10 11l-1.500 1.500A2.500 2.500 0 015 9l1.500-1.500" /></svg></button>
    {names.map((name, i) => <Checked key={name} label={`${label}: ${words(sides[i])}`} value={values[i]} list="sizes" placeholder={inherited(name) || words(sides[i])} check={(v) => styleValue(name, v)} set={(v) => put(linked ? Object.fromEntries(names.map((n) => [n, v])) : { [name]: v })} />)}
  </div>;
}

