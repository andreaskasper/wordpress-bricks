import type { ComponentChildren } from 'preact';
import { useEffect, useRef, useState } from 'preact/hooks';
import { data, request, t } from './env';
import { Icon, Tool } from './icons';

export const Logo = () => <svg viewBox="0 0 840 840" aria-hidden="true"><path fill="#ff7a00" d="M60 20H602a200.500 200.500 0 010 401H60a38 38 0 01-38-38V58a38 38 0 0138-38z" /><path fill="#ec1c10" d="M60 447H396a38 38 0 0138 38V782a38 38 0 01-38 38H60a38 38 0 01-38-38V485a38 38 0 0138-38z" /><path fill="#f43000" d="M496 447H629.500a186.500 186.500 0 010 373H496a38 38 0 01-38-38V485a38 38 0 0138-38z" /></svg>;

/** Name of a group of elements. Other plugins write their own names. */
export const groupTitle = (group: string): string => ({ basic: t('Basic'), more: t('More elements'), site: t('Website'), shop: t('Shop') })[group] ?? (group || t('Other plugins'));

/** Something kept in this browser, like the width of the panel. */
const stored = (name: string) => localStorage.getItem(`gwb-${name}`), store = (name: string, value: string) => localStorage.setItem(`gwb-${name}`, value);

/** A group that stays open or closed as somebody left it. */
export function Remembered({ title, children }: { title: string; children: ComponentChildren }) {
  const [open, setOpen] = useState(() => stored(`closed ${title}`) !== '1');
  return <details open={open} onToggle={(e) => { const now = e.currentTarget.open; if (now === open) return; setOpen(now); store(`closed ${title}`, now ? '' : '1'); }}><summary>{title}</summary>{children}</details>;
}

/** The right edge of the panel: drag it to change the width, press the button to hide the panel. */
export function Edge({ folded, fold }: { folded: boolean; fold: (folded: boolean) => void }) {
  const [width, setWidth] = useState(() => Number(stored('panel')) || (innerWidth >= 1700 ? 420 : 320));
  const resize = (to: number) => { const next = Math.round(Math.min(Math.max(to, 280), Math.min(600, innerWidth / 2))); setWidth(next); store('panel', String(next)); };
  useEffect(() => document.documentElement.style.setProperty('--panel', folded ? '0px' : `${width}px`), [width, folded]);
  return <div class="edge">
    {folded ? null : <div class="resize" role="separator" tabIndex={0} aria-orientation="vertical" aria-label={t('Width of the panel')} aria-valuenow={width} aria-valuemin={280} aria-valuemax={600}
      onPointerDown={(e) => { e.preventDefault(); e.currentTarget.setPointerCapture(e.pointerId); }} onPointerMove={(e) => { if (e.currentTarget.hasPointerCapture(e.pointerId)) resize(e.clientX); }}
      onKeyDown={(e) => { const by = { ArrowLeft: -20, ArrowRight: 20 }[e.key]; if (by) { e.preventDefault(); e.stopPropagation(); resize(width + by); } }} />}
    <Tool icon={folded ? 'next' : 'back'} label={t(folded ? 'Show the panel' : 'Hide the panel')} aria-expanded={!folded} onClick={() => fold(!folded)} />
  </div>;
}

interface Entry { title: string; type: string; url: string }

/** The title of the page, and the way to other pages. */
export function PageSwitcher({ title, set }: { title: string; set: (title: string) => void }) {
  const [open, setOpen] = useState(false), [search, setSearch] = useState(''), [list, setList] = useState<Entry[] | null>(null), [problem, setProblem] = useState('');
  useEffect(() => {
    if (!open) return;
    let current = true;
    const query = `except=${data.id}&search=${encodeURIComponent(search.trim())}`;
    const wait = setTimeout(() => request<Entry[]>(`${data.site}/pages${data.site.includes('?') ? '&' : '?'}${query}`).then((found) => { if (current) { setList(found); setProblem(''); } }, (e) => { if (current) setProblem(e.message); }), search ? 300 : 0);
    return () => { current = false; clearTimeout(wait); };
  }, [open, search]);
  return <div class="switch">
    <button type="button" {...{ popovertarget: 'pages' }} title={t('Title and other pages')}><span>{title || t('No title')}</span><Icon type="open" /></button>
    <div id="pages" {...{ popover: 'auto' }} onToggle={(e) => setOpen((e as unknown as ToggleEvent).newState === 'open')}>
      <label for="page-title">{t('Page title')}</label><input id="page-title" class="title" value={title} onInput={(e) => set(e.currentTarget.value)} />
      <label for="page-search">{t(search.trim() ? 'Found' : 'Recently edited')}</label><input id="page-search" type="search" placeholder={t('Search pages')} value={search} onInput={(e) => setSearch(e.currentTarget.value)} />
      {problem ? <p role="status">{problem}</p> : null}
      {list ? <ul>{list.map((entry) => <li key={entry.url}><a href={entry.url}><span>{entry.title || t('No title')}</span><small>{entry.type}</small></a></li>)}</ul> : null}
      {list && !list.length ? <p>{t('Nothing found.')}</p> : null}
      {data.new ? <a class="fresh" href={data.new}><Icon type="plus" />{t('Add new page')}</a> : null}
    </div>
  </div>;
}

/** A small menu below a button. It closes by itself when somebody clicks elsewhere. */
export function Menu({ at, label, close, children }: { at: HTMLElement; label: string; close: () => void; children: ComponentChildren }) {
  const box = useRef<HTMLDivElement>(null);
  useEffect(() => {
    const menu = box.current!, from = at.getBoundingClientRect();
    menu.showPopover();
    menu.style.top = `${Math.max(8, Math.min(from.bottom + 4, innerHeight - menu.offsetHeight - 8))}px`;
    menu.style.left = `${Math.max(8, from.right - menu.offsetWidth)}px`;
    menu.querySelector('button')?.focus();
  }, []);
  return <div ref={box} class="menu" {...{ popover: 'auto' }} role="group" aria-label={label} onToggle={(e) => { if ((e as unknown as ToggleEvent).newState === 'closed') close(); }}>{children}</div>;
}
