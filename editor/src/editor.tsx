import { render } from 'preact';
import { useEffect, useLayoutEffect, useRef, useState } from 'preact/hooks';
import { Canvas, type Box } from './canvas';
import { cleanPaste, holdsChildren } from './clean';
import { read, type Breakpoint, type Node, type Value } from './compiler';
import { onBlock, refresh } from './dynamic';
import { startDrag, type Drop } from './drag';
import { compiler, data, partsCss, request, siteCss, t, type Part, type Site } from './env';
import { Content, Design, Screens, sizes } from './fields';
import { useHistory } from './history';
import { Icon, Tool } from './icons';
import { Edge, Logo, PageSwitcher, Remembered, groupTitle } from './panels';
import { SitePanel } from './site';
import { edit, find, insert, move, newId, placeFor, placeOf, remove, withNewIds, listOf, pathTo, type Place } from './tree';
import './editor.css';

interface Saved { root: Node[]; version: string; html: string; css: string; status: string }
const typesInto = (target: EventTarget | null) => !!(target as Element | null)?.closest?.('input:not([type=checkbox]):not([type=color]),textarea,select,dialog,[popover],[contenteditable]');
/** Preact leaves numbers as they are. */
const px = (values: Record<string, number>) => Object.fromEntries(Object.entries(values).map(([name, value]) => [name, `${value}px`]));
const label = (node: Node, parts: Part[]) => {
  if (node.type === 'part') return parts.find((p) => p.id === Number(node.props.ref))?.title ?? t('Section');
  const def = compiler.elements.get(node.type);
  if (node.name) return node.name;
  const text = Object.entries(def?.props ?? {}).map(([name, rule]) => (['text', 'inline', 'rich'].includes(rule.kind) && !rule.translate && !node.children ? node.props[name] ?? rule.default : '')).find((v) => typeof v === 'string' && v) as string | undefined;
  return (text && new DOMParser().parseFromString(text, 'text/html').body.textContent!.replace(/\{\{([\w.-]+)\}\}/g, (all, name) => data.fields[name] ?? all).slice(0, 60)) || t(def?.label ?? node.type);
};

function App() {
  const history = useHistory({ root: data.page.root, site: data.design.design });
  const tree = { latest: () => history.latest().root };
  const { root, site } = history.now;
  const [siteOpen, setSiteOpen] = useState(data.panel === 'site' && data.full), [target, setTarget] = useState(''), [parts, setParts] = useState(data.parts), [naming, setNaming] = useState(false);
  const siteVersion = useRef(data.design.version), siteSaved = useRef(data.design.design);
  const [selected, setSelected] = useState(''), [hovered, setHovered] = useState('');
  const [breakpoint, setBreakpoint] = useState<Breakpoint>('base');
  const [tab, setTab] = useState<'content' | 'design' | 'advanced'>('content');
  // Elements to add, or the settings of the selected one, share the panel on the left.
  const [adding, setAdding] = useState(false), [query, setQuery] = useState('');
  /** Where the next element goes when somebody has clicked a plus on the page. */
  const [aim, setAim] = useState<Place | null>(null);
  const [folded, setFolded] = useState(false);
  const [structure, setStructure] = useState(() => (localStorage.getItem('gwb-structure') ?? String(innerWidth >= 1600)) === 'true');
  const showStructure = (open: boolean) => { setStructure(open); localStorage.setItem('gwb-structure', String(open)); };
  const [title, setTitle] = useState(data.title), [status, setStatus] = useState(data.status);
  const [message, setMessage] = useState(''), [problem, setProblem] = useState<'' | 'conflict' | 'theme'>('');
  const [dirty, setDirty] = useState(false), [saving, setSaving] = useState(false);
  const [draft, setDraft] = useState(data.page.draft || data.designDraft ? { root: data.page.draft?.root ?? data.page.root, time: data.page.draft?.time ?? '', site: data.designDraft ?? data.design.design } : null), [locked, setLocked] = useState(data.lockedBy), [replaces, setReplaces] = useState(data.replaces);
  const [drop, setDrop] = useState<Drop | null>(null), [typing, setTyping] = useState('');
  const [canvas, setCanvas] = useState<Canvas | null>(null), [layout, setLayout] = useState(0);
  const [space, setSpace] = useState({ width: 1280, height: 800 });
  const frame = useRef<HTMLIFrameElement>(null), stage = useRef<HTMLDivElement>(null);
  const version = useRef(data.page.version), stored = useRef(history.now);

  const node = find(root, selected), def = node && compiler.elements.get(node.type);

  function update(next: typeof history.now, key = '') { history.change(next, key); setDirty(true); setMessage(''); }
  function change(next: Node[], key = '') { if (next !== tree.latest()) update({ ...history.latest(), root: next }, key); }
  const changeSite = (next: Site, key = '') => update({ ...history.latest(), site: next }, key);
  const setProp = (name: string, value: Value | undefined, key: string) => change(edit(tree.latest(), selected, (n) => {
    const props = { ...n.props };
    if (value === undefined) delete props[name]; else props[name] = value;
    return { ...n, props };
  }), key.endsWith(' ') ? '' : `${selected} ${key}`);
  const withStyle = (before: Node['styles'], key: string, changes: Record<string, string>) => {
    const set = { ...before[key] }, styles = { ...before };
    for (const [name, value] of Object.entries(changes)) if (value) set[name] = value; else delete set[name];
    if (Object.keys(set).length) styles[key] = set; else delete styles[key];
    return styles;
  };
  /** The class whose design is being changed, or nothing for the element itself. */
  const styled = target && node?.classes?.includes(target) ? target : '';
  function setStyle(key: string, changes: Record<string, string>) {
    const step = `${styled || selected} ${key} ${Object.keys(changes)[0]}`;
    if (!styled) { change(edit(tree.latest(), selected, (n) => ({ ...n, styles: withStyle(n.styles, key, changes) })), step); return; }
    const { classes, ...rest } = history.latest().site, known = classes.some((c) => c.name === styled) ? classes : [...classes, { name: styled, styles: {} }];
    changeSite({ ...rest, classes: known.map((c) => (c.name === styled ? { ...c, styles: withStyle(c.styles, key, changes) } : c)) }, step);
  }
  const setClasses = (classes: string[]) => change(edit(tree.latest(), selected, (n) => ({ ...n, classes: classes.length ? classes : undefined })));

  /* ---------- actions ---------- */

  function addPart(part: Part, place = aim ?? placeFor(tree.latest(), selected)) {
    const added = { ...create('part'), props: { ref: String(part.id) } };
    change(insert(tree.latest(), [added], place));
    select(added.id);
  }
  // Sections are edited in another tab. Show their new state when somebody comes back.
  useEffect(() => {
    const back = () => {
      if (document.visibilityState !== 'visible') return;
      refresh();
      if (!compiler.parts.size) return;
      request<Part[]>(`${data.site}/parts`).then((list) => {
        compiler.parts = new Map(list.map((part) => [part.id, part.root]));
        setParts(list);
      }, () => {});
    };
    document.addEventListener('visibilitychange', back);
    return () => document.removeEventListener('visibilitychange', back);
  }, []);
  /** Turns the selected element into a section and leaves a reference to it. */
  async function saveAsPart(title: string) {
    const now = tree.latest(), source = find(now, selected), id = selected;
    setNaming(false);
    if (!title || !source) return;
    try {
      // New ids, because undo brings the original back next to the section.
      const part = await request<Part>(`${data.site}/parts`, 'POST', { title, root: withNewIds([source]) });
      compiler.parts.set(part.id, part.root);
      setParts((list) => [...list, part].sort((a, b) => a.title.localeCompare(b.title)));
      const added = { ...create('part'), props: { ref: String(part.id) } };
      change(edit(tree.latest(), id, () => added));
      setSelected(added.id);
      setMessage(t('Saved as section'));
    } catch (e) { setMessage((e as Error).message); }
  }
  /** Replaces a section with a copy that belongs to this page only. */
  function detach() {
    const now = tree.latest(), at = placeOf(now, selected)!, copy = withNewIds(compiler.parts.get(Number(node!.props.ref)) ?? []);
    change(insert(remove(now, selected), copy, at));
    setSelected(copy[0]?.id ?? '');
  }
  /** Texts a visitor sees come in the language of the user. */
  const translated = (value: Value): Value => (typeof value === 'string' ? t(value) : Array.isArray(value) ? value.map((item) => Object.fromEntries(Object.entries(item).map(([name, v]) => [name, data.strings[v] ?? v]))) : value);
  const anchored = (word: string) => `${word}-${newId().slice(0, 4)}`;
  const create = (type: string): Node => ({ id: newId(), type, props: Object.fromEntries(Object.entries(compiler.elements.get(type)!.props).filter(([, rule]) => rule.translate).map(([name, rule]) => [name, translated(rule.default!)])), styles: compiler.elements.get(type)!.start ?? {}, ...(compiler.elements.get(type)!.anchor ? { anchor: anchored(compiler.elements.get(type)!.anchor) } : {}), ...(holdsChildren(compiler.elements.get(type)!.view) ? { children: withNewIds((compiler.elements.get(type)!.fill ?? []) as Node[]) } : {}) });
  function add(type: string, place = aim ?? placeFor(tree.latest(), selected)) {
    const added = create(type);
    change(insert(tree.latest(), [added], place));
    select(added.id);
  }
  /** Opens the elements for this place on the page. */
  function choose(place: Place) { setAim(place); setSiteOpen(false); setAdding(true); setFolded(false); }
  function select(id: string) { setSelected(id); setAim(null); setSiteOpen(false); setAdding(false); if (id) requestAnimationFrame(() => canvas?.reveal(id)); }
  function drag(event: PointerEvent, id: string, type = '', part?: Part) {
    if (!data.full) return;
    startDrag(event, {
      dragged: () => (id ? find(tree.latest(), id) : null), root: tree.latest, canvas: () => canvas, frame: () => frame.current, show: setDrop,
      drop: (place: Place) => { if (part) addPart(part, place); else if (type) add(type, place); else { change(move(tree.latest(), id, place)); setSelected(id); setAdding(false); } },
    });
  }
  function erase(id = selected) {
    const now = tree.latest(), at = placeOf(now, id);
    if (!at) return;
    const list = listOf(now, at.parent)!;
    change(remove(now, id));
    setAim(null);
    if (id !== selected && !pathTo(now, selected).includes(id)) return;
    setSelected(list[at.index + 1]?.id ?? list[at.index - 1]?.id ?? at.parent);
  }
  function duplicate() {
    const now = tree.latest(), source = find(now, selected), at = placeOf(now, selected);
    if (!source || !at) return;
    const [same] = withNewIds([source]), word = compiler.elements.get(same.type)?.anchor;
    const copy = word ? { ...same, anchor: anchored(word) } : same;
    change(insert(now, [copy], { parent: at.parent, index: at.index + 1 }));
    select(copy.id);
  }
  function shift(by: number) {
    const now = tree.latest(), at = placeOf(now, selected);
    if (!at || at.index + by < 0 || at.index + by >= listOf(now, at.parent)!.length) return;
    change(move(now, selected, { parent: at.parent, index: at.index + (by > 0 ? 2 : -1) }));
  }
  function step(way: 'undo' | 'redo') { history[way](); setDirty(true); setMessage(''); }

  async function save(options: { publish?: boolean; overwrite?: boolean } = {}) {
    if (saving) return;
    const sent = history.latest();
    setSaving(true); setProblem(''); setMessage(t('Saving…'));
    try {
      if (options.overwrite) version.current = (await request<{ version: string }>(data.api)).version;
      let shown = sent.site;
      if (data.full && sent.site !== siteSaved.current) {
        if (options.overwrite) siteVersion.current = (await request<{ version: string }>(`${data.site}/design`)).version;
        const saved = await request<{ design: Site; version: string }>(`${data.site}/design`, 'POST', { design: sent.site, version: siteVersion.current });
        siteVersion.current = saved.version;
        if (siteCss(saved.design) !== siteCss(sent.site)) shown = saved.design;
        siteSaved.current = shown;
      }
      const result = await request<Saved>(data.api, 'POST', { root: sent.root, version: version.current, title, ...(options.publish ? { publish: true } : {}) });
      version.current = result.version;
      stored.current = sent;
      setStatus(result.status); setDraft(null); setReplaces(false);
      const same = result.html === compiler.html(sent.root) && result.css === compiler.css(sent.root) && shown === sent.site;
      if (history.latest() === sent) {
        // The server may have removed something. What it stored counts.
        if (!same) { stored.current = { root: result.root, site: shown }; history.replace(stored.current); }
        setDirty(false);
      }
      setMessage(t(same ? (options.publish ? 'Published' : 'Saved') : 'Saved. Content that is not allowed was removed.'));
    } catch (e) {
      const error = e as Error & { status?: number };
      if (error.status === 409) setProblem('conflict');
      setMessage(error.status === 409 ? '' : error.status ? error.message : t('Saving failed. Your changes are still here.'));
    }
    setSaving(false);
  }

  /* ---------- page in the frame ---------- */

  // The handles lie above the frame, so the pointer leaves the page on its way to them.
  const leaving = useRef(0);
  function hover(id: string) { clearTimeout(leaving.current); if (id) setHovered(id); else leaving.current = setTimeout(() => setHovered(''), 150) as unknown as number; }
  const live = useRef<any>({});
  live.current = { select: (id: string) => { setSelected(id); setAim(null); setAdding(false); if (id) setSiteOpen(false); }, choose: (id: string) => { const list = tree.latest(); setSelected(id); choose({ parent: id, index: id ? 0 : list.length }); }, hover, drag, type, shortcut, clipboard, selected, typing };

  function open() {
    const doc = frame.current!.contentDocument!, now = () => live.current;
    const opened = Canvas.open(doc, compiler, data.full);
    if (!opened) { setProblem('theme'); setMessage(t('This theme does not show the page content.')); return; }
    const busy = (e: Event) => !!(e.target as Element).closest?.('[contenteditable]');
    doc.addEventListener('pointerdown', (e) => {
      if (busy(e) || !e.isPrimary) return;
      const id = opened.idAt(e.target);
      if ((e.target as Element).closest('gwb-add')) { now().choose(id); return; }
      now().select(id);
      if (id) now().drag(e, id);
    });
    doc.addEventListener('click', (e) => { if (!busy(e) || (e.target as Element).closest('a')) e.preventDefault(); }, true);
    doc.addEventListener('dragstart', (e) => e.preventDefault());
    doc.addEventListener('submit', (e) => e.preventDefault(), true);
    doc.addEventListener('dblclick', (e) => { if (!busy(e)) now().type(opened.idAt(e.target), e.target); });
    doc.addEventListener('pointermove', (e) => now().hover(opened.idAt(e.target)));
    doc.documentElement.addEventListener('pointerleave', () => now().hover(''));
    doc.addEventListener('keydown', (e) => now().shortcut(e));
    for (const kind of ['copy', 'cut', 'paste'] as const) doc.addEventListener(kind, (e) => now().clipboard(e));
    const measure = () => setLayout((n) => n + 1);
    doc.addEventListener('scroll', measure, { passive: true, capture: true });
    new ResizeObserver(measure).observe(doc.body);
    doc.addEventListener('load', measure, true);
    doc.addEventListener('animationend', measure);
    setCanvas(opened);
  }

  const [loaded, setLoaded] = useState(0);
  useEffect(() => onBlock(() => setLoaded((n) => n + 1)), []);
  useLayoutEffect(() => {
    if (!canvas) return;
    const css = siteCss(site) + partsCss(root) + compiler.css(root);
    if (typing) canvas.styles(css); else canvas.render(root, css);
    setLayout((n) => n + 1);
  }, [canvas, history.now, typing, parts, loaded]);

  /** Types right on the page. */
  function type(id: string, at?: EventTarget | null) {
    const text = canvas?.textOf(id, at), target = find(tree.latest(), id);
    if (!text || !target) return;
    const { element, prop } = text, rule = compiler.elements.get(target.type)!.props[prop], plain = rule.kind === 'text';
    const doc = element.ownerDocument, input = () => {
      const value = plain ? element.textContent! : element.innerHTML.replace(/<br>$/, '');
      change(edit(tree.latest(), id, (n) => ({ ...n, props: { ...n.props, [prop]: value } })), `${id} typing`);
    };
    const keydown = (e: KeyboardEvent) => {
      e.stopPropagation();
      if (e.key === 'Escape') { e.preventDefault(); element.blur(); }
      if (e.key === 'Enter' && rule.kind !== 'rich') { e.preventDefault(); if (e.shiftKey && !plain) doc.execCommand('insertLineBreak'); else element.blur(); }
      if ((e.metaKey || e.ctrlKey) && e.key.toLowerCase() === 's') { e.preventDefault(); element.blur(); save(); }
    };
    // Formatting from other programs would bring foreign styles along.
    const paste = (e: ClipboardEvent) => { e.preventDefault(); e.stopPropagation(); doc.execCommand('insertText', false, e.clipboardData!.getData('text/plain')); };
    // The page shows the values, but the names are what is being written.
    const raw = read(compiler.elements.get(target.type)!.props, target.props, prop);
    if (raw.includes('{{')) { if (plain) element.textContent = raw; else element.innerHTML = raw; }
    setSelected(id); setTyping(rule.kind);
    element.contentEditable = plain ? 'plaintext-only' : 'true';
    doc.execCommand('defaultParagraphSeparator', false, 'p');
    element.addEventListener('input', input); element.addEventListener('keydown', keydown); element.addEventListener('paste', paste);
    element.focus();
    doc.getSelection()!.selectAllChildren(element);
    const blur = () => {
      // The dialog for a link takes the focus and gives it back.
      if (asking.current) return;
      element.removeEventListener('blur', blur);
      element.removeEventListener('input', input); element.removeEventListener('keydown', keydown); element.removeEventListener('paste', paste);
      element.removeAttribute('contenteditable');
      setTyping('');
    };
    element.addEventListener('blur', blur);
  }
  const format = (command: string) => {
    const doc = canvas!.doc;
    if (command !== 'createLink') { doc.execCommand(command); return; }
    if (doc.queryCommandState('unlink') || doc.getSelection()?.anchorNode?.parentElement?.closest('a')) { doc.execCommand('unlink'); return; }
    asking.current = doc.activeElement as HTMLElement;
    setLinking({ range: doc.getSelection()!.getRangeAt(0).cloneRange() });
  };
  const [linking, setLinking] = useState<{ range: Range } | null>(null), asking = useRef<HTMLElement | null>(null);
  function link(address: string) {
    const doc = canvas!.doc, selection = doc.getSelection()!, range = linking!.range;
    setLinking(null);
    asking.current!.focus();
    asking.current = null;
    selection.removeAllRanges(); selection.addRange(range);
    if (address) doc.execCommand('createLink', false, address);
  }

  /* ---------- keyboard and clipboard ---------- */

  function shortcut(e: KeyboardEvent) {
    const command = e.metaKey || e.ctrlKey, key = e.key.toLowerCase();
    if (command && key === 's') { e.preventDefault(); save(); return; }
    if (typesInto(e.target)) return;
    const run = (action: () => void) => { e.preventDefault(); action(); };
    if (command && key === 'z') run(() => step(e.shiftKey ? 'redo' : 'undo'));
    else if (command && key === 'y') run(() => step('redo'));
    else if (key === 'escape' && aim) run(() => setAim(null));
    else if (!node || drop) return;
    else if (key === 'escape') run(() => select(placeOf(root, selected)?.parent ?? ''));
    else if (key === 'enter' && !(e.target as Element).closest('button,a,summary')) run(() => type(selected));
    else if (!data.full) return;
    else if (command && key === 'd') run(duplicate);
    else if (key === 'delete' || key === 'backspace') run(() => erase());
    else if (e.altKey && key === 'arrowup') run(() => shift(-1));
    else if (e.altKey && key === 'arrowdown') run(() => shift(1));
  }
  function clipboard(e: ClipboardEvent) {
    if (typesInto(e.target) || !data.full) return;
    if (e.type === 'paste') {
      let given: any;
      try { given = JSON.parse(e.clipboardData!.getData('text/plain')); } catch { return; }
      const nodes = given?.gwb === 1 ? withNewIds(cleanPaste(compiler, given.nodes)) : [];
      if (!nodes.length) return;
      e.preventDefault();
      const now = tree.latest(), at = placeOf(now, selected);
      // A container that was just copied is pasted next to itself, not into itself.
      const beside = at && given.nodes.length === 1 && given.nodes[0].id === selected;
      change(insert(now, nodes, beside ? { parent: at.parent, index: at.index + 1 } : placeFor(now, selected)));
      select(nodes[0].id);
    } else if (node && !(e.target as Element).ownerDocument!.getSelection()?.toString()) {
      e.preventDefault();
      e.clipboardData!.setData('text/plain', JSON.stringify({ gwb: 1, nodes: [node] }));
      setMessage(t('Copied'));
      if (e.type === 'cut') erase();
    }
  }
  useEffect(() => {
    const key = (e: KeyboardEvent) => live.current.shortcut(e), clip = (e: ClipboardEvent) => live.current.clipboard(e);
    document.addEventListener('keydown', key);
    for (const kind of ['copy', 'cut', 'paste'] as const) document.addEventListener(kind, clip);
    const watch = new ResizeObserver(([entry]) => setSpace({ width: entry.contentRect.width, height: entry.contentRect.height }));
    watch.observe(stage.current!);
    // Tells WordPress that this page is being worked on.
    const lock = setInterval(() => request<{ user: string }>(`${data.api}/lock`, 'POST').then((r) => setLocked(r.user), () => {}), 60000);
    return () => { document.removeEventListener('keydown', key); watch.disconnect(); clearInterval(lock); };
  }, []);

  /* ---------- unsaved changes ---------- */

  useEffect(() => {
    if (!dirty) return;
    const warn = (e: BeforeUnloadEvent) => e.preventDefault();
    addEventListener('beforeunload', warn);
    return () => removeEventListener('beforeunload', warn);
  }, [dirty]);
  const lastDraft = useRef(Date.now());
  useEffect(() => {
    if (!dirty || saving || draft || history.now === stored.current) return;
    // Three seconds after the last change, but at least every thirty.
    const wait = setTimeout(() => {
      lastDraft.current = Date.now();
      stored.current = history.now;
      request(`${data.api}/draft`, 'POST', { root, ...(site === siteSaved.current ? {} : { design: site, design_version: siteVersion.current }) }).then(async () => {
        // The first draft creates the hidden post, which counts as a version.
        if (!version.current) version.current = (await request<{ version: string }>(data.api)).version;
        setMessage(t('Changes kept, not public yet'));
      }, () => setMessage(t('Not saved yet, no connection')));
    }, Date.now() - lastDraft.current > 30000 ? 0 : 3000);
    return () => clearTimeout(wait);
  }, [history.now, dirty, saving, draft]);

  /* ---------- view ---------- */

  const width = breakpoint === 'base' ? Math.max(1280, space.width) : sizes.find(([b]) => b === breakpoint)![2];
  const scale = Math.min(1, space.width / width);
  const outline = (box: Box | null | undefined) => (box ? { left: box.x * scale, top: box.y * scale, width: box.width * scale, height: box.height * scale } : null);
  void layout;
  const around = !drop && outline(canvas?.box(selected)), over = !drop && hovered !== selected && outline(canvas?.box(hovered));
  const line = outline(drop ? drop.line : aim && canvas?.lineFor(root, aim));
  // The part of the page the handles belong to: the one under the pointer, else the selected one.
  const path = drop || typing || !data.full ? [] : pathTo(root, hovered || selected), top = path[0], inner = path.slice(1).reverse().find((id) => find(root, id)!.children);
  const topBox = top ? outline(canvas?.box(top)) : null, innerBox = inner && inner !== selected ? outline(canvas?.box(inner)) : null;
  const held = { onPointerEnter: () => hover(hovered || selected), onPointerLeave: () => hover('') };
  const name = (id: string) => { const type = find(root, id)?.type ?? ''; return t(compiler.elements.get(type)?.label ?? type); };

  const Rows = ({ nodes, level }: { nodes: Node[]; level: number }) => <ul>{nodes.map((n) => <li key={n.id}>
    <button data-row={n.id} class={drop?.row?.id === n.id ? `row-${drop.row.where}` : ''} style={{ paddingLeft: `${8 + level * 14}px` }} aria-current={n.id === selected}
      onClick={() => select(n.id)} onPointerDown={(e) => drag(e, n.id)} onPointerEnter={() => setHovered(n.id)} onPointerLeave={() => setHovered('')}>
      <Icon type={n.type} /><span>{label(n, parts)}</span></button>
    {n.children?.length ? Rows({ nodes: n.children, level: level + 1 }) : null}</li>)}</ul>;

  const wanted = (name: string) => name.toLowerCase().includes(query.trim().toLowerCase());
  const Palette = () => {
    const elements = data.definition.elements.filter((d) => d.type !== 'part' && wanted(t(d.label))), sections = parts.filter((p) => p.id !== data.id && wanted(p.title));
    const titles = [...new Set(elements.map((d) => groupTitle(d.group)))], Tiles = (list: typeof elements) => <div class="add">{list.map((d) => <button key={d.type} title={t(d.label)} onClick={() => add(d.type)} onPointerDown={(e) => drag(e, '', d.type)}><Icon type={d.type} /><span>{t(d.label)}</span></button>)}</div>;
    return <><h2 class="head">{t('Elements')}</h2>
      {aim ? <p class="aim">{t('Choose what to put in the marked place.')} <button onClick={() => setAim(null)}>{t('Cancel')}</button></p> : root.length ? null : <p>{t('The page is empty. Click an element or drag it onto the page.')}</p>}
      <input class="search" type="search" aria-label={t('Search elements')} placeholder={t('Search elements')} value={query} onInput={(e) => setQuery(e.currentTarget.value)} />
      {query.trim() ? Tiles(elements) : titles.map((title) => <Remembered key={title} title={title}>{Tiles(elements.filter((d) => groupTitle(d.group) === title))}</Remembered>)}
      {sections.length ? <Remembered title={t('Sections')}><div class="sections">{sections.map((p) => <button key={p.id} onClick={() => addPart(p)} onPointerDown={(e) => drag(e, '', 'part', p)}><Icon type="part" /><span>{p.title}</span></button>)}</div></Remembered> : null}
      {elements.length || sections.length ? null : <p>{t('Nothing found.')}</p>}</>;
  };

  return <>
    <header>
      <div class="side"><a class="logo" href={data.back} title={t('Back')} aria-label={t('Back')}><Logo /></a>
        {data.full ? <Tool icon="plus" label={t('Elements')} aria-pressed={!siteOpen && !folded && (adding || !node)} onClick={() => { setSiteOpen(false); setAim(null); setAdding(true); setFolded(false); }} /> : null}
        <Tool icon="undo" label={t('Undo')} onClick={() => step('undo')} disabled={!history.canUndo} /><Tool icon="redo" label={t('Redo')} onClick={() => step('redo')} disabled={!history.canRedo} />
        {data.full ? <Tool icon="site" label={t('Design of the website')} aria-pressed={siteOpen} onClick={() => { setSiteOpen(!siteOpen); setFolded(false); }} /> : null}</div>
      <PageSwitcher title={title} set={(value) => { setTitle(value); setDirty(true); }} />
      <div class="screens" role="group" aria-label={t('Screen size')}>{sizes.map(([size, name, , icon]) => <Tool icon={icon} label={t(name)} aria-pressed={size === breakpoint} onClick={() => setBreakpoint(size)} />)}</div>
      <div class="side end"><output class={problem ? 'bad' : ''}>{message || (dirty ? t('Unsaved changes') : '')}</output>
        <Tool icon="layers" label={t('Structure')} aria-pressed={structure} onClick={() => showStructure(!structure)} />
        <a class="button tool" href={data.view} target="_blank" rel="noopener" title={t(status === 'publish' ? 'View page' : 'Preview')} aria-label={t(status === 'publish' ? 'View page' : 'Preview')}><Icon type="eye" /></a>
        <button class={status === 'publish' || !data.publish ? 'primary' : ''} disabled={saving} onClick={() => save()}>{t('Save')}</button>
        {status !== 'publish' && data.publish ? <button class="primary" disabled={saving} onClick={() => save({ publish: true })}>{t('Publish')}</button> : null}</div>
    </header>
    <div class="notes">
      {locked ? <p>{t('%s is working on this page right now.', locked)}</p> : null}
      {replaces ? <p>{t('This page has content from the WordPress editor. Saving here replaces it. You can get it back from the revisions.')}</p> : null}
      {draft ? <p>{draft.time === '' ? t('There are unsaved changes to the design of the website.') : t('There are unsaved changes from %s.', new Date(draft.time).toLocaleString(data.locale, { dateStyle: 'short', timeStyle: 'short' }))}
        <button onClick={() => { update({ root: draft.root, site: draft.site }); stored.current = history.latest(); setDraft(null); }}>{t('Restore')}</button>
        <button onClick={() => { setDraft(null); request(`${data.api}/draft`, 'DELETE').catch(() => {}); }}>{t('Discard')}</button></p> : null}
      {problem === 'conflict' ? <p class="bad">{t('Someone else has saved this page since you opened it.')}
        <button onClick={() => save({ overwrite: true })}>{t('Overwrite with my version')}</button>
        <button onClick={() => { setDirty(false); setTimeout(() => location.reload()); }}>{t('Load the other version')}</button></p> : null}
    </div>
    <aside aria-label={t('Settings')} hidden={folded}><Screens.Provider value={{ now: breakpoint, set: setBreakpoint }}>{siteOpen ? <SitePanel site={site} set={changeSite} /> : node && !adding ? <>
      <h2 class="head">{t('Edit: %s', t(def?.label ?? node.type))}</h2>
      {data.full ? <div class="tools"><Tool icon="up" label={t('Up')} onClick={() => shift(-1)} /><Tool icon="down" label={t('Down')} onClick={() => shift(1)} /><Tool icon="copy" label={t('Duplicate')} onClick={duplicate} />
        {node.type === 'part' ? null : <Tool icon="save" label={t('Save as section')} onClick={() => setNaming(true)} />}<Tool icon="trash" label={t('Delete')} onClick={() => erase()} /></div> : null}
      {node.type === 'part' ? <><p>{t('This section can be used on several pages. Changes to it show everywhere.')}</p>
        <div class="buttons"><a class="button" href={`${data.edit}${node.props.ref}`} target="_blank" rel="noopener">{t('Edit section')}</a>{data.full ? <button onClick={detach}>{t('Turn into a copy')}</button> : null}</div></>
      : def ? <>{data.full ? <div class="tabs" role="group" aria-label={t('Settings')}>{([['content', 'pencil', t('Content')], ['design', 'style', t('Style')], ['advanced', 'gear', t('Advanced')]] as const).map(([id, icon, name]) => <button aria-pressed={tab === id} onClick={() => setTab(id)}><Icon type={icon} />{name}</button>)}</div> : null}
        {def.anchor && node.anchor ? <p>{t('Links to %s open it.', `#${node.anchor}`)}</p> : null}
        {tab === 'content' ? <Content key={selected} node={node} def={def} set={(value, key) => setProp(key.split(' ')[0], value, key)} />
          : <><Classes list={node.classes ?? []} known={site.classes.map((c) => c.name)} target={styled} choose={setTarget} set={setClasses} />
            <Design key={`${selected} ${styled} ${tab}`} advanced={tab === 'advanced'} node={styled ? { styles: site.classes.find((c) => c.name === styled)?.styles ?? {} } : node} def={styled ? { styles: { '': def.styles[''] ?? [] }, base: {} } : def} breakpoint={breakpoint} site={site} ofClass={!!styled} set={setStyle} />
            {tab === 'advanced' ? <More key={`${selected} more`} node={node} set={(fields, key) => change(edit(tree.latest(), selected, (n) => ({ ...n, ...fields })), `${selected} ${key}`)} /> : null}</>}</>
        : <p>{t('The plugin this element belongs to is not active. Its data is kept.')}</p>}
    </> : data.full ? Palette() : <p>{t('Select an element on the page. Double-click a text to change it.')}</p>}</Screens.Provider></aside>
    <Edge folded={folded} fold={setFolded} />
    <main class={breakpoint === 'base' ? '' : 'small'}>
      <div class="stage" ref={stage}>
        <div class="page" style={px({ width: width * scale, height: space.height })}>
          <iframe ref={frame} src={data.canvas} title={t('Page')} onLoad={open} style={{ ...px({ width, height: space.height / scale }), transform: `scale(${scale})` }} />
          {over ? <i class="over" style={px(over)}>{typing || find(root, hovered)?.children ? null : <Tool icon="pencil" class="edit" label={t('Edit: %s', name(hovered))} {...held} onClick={() => { select(hovered); setFolded(false); }} />}</i> : null}
          {innerBox && inner ? <i class="inner" style={px(innerBox)}><Tool icon={find(root, inner)!.type} label={t('Select or drag: %s', name(inner))} {...held} onPointerDown={(e) => drag(e, inner)} onClick={() => { select(inner); setFolded(false); }} /></i> : null}
          {topBox && top && topBox.top + topBox.height > 0 ? <i class="top" style={px(topBox)}><span class={topBox.top < 28 ? 'below' : ''} style={px({ top: topBox.top < 28 ? Math.max(0, -topBox.top) : -26 })} {...held}>
            <Tool icon="plus" label={t('Add something above')} onClick={() => choose(placeOf(root, top)!)} /><Tool icon="grip" label={t('Drag to move')} onPointerDown={(e) => drag(e, top)} onClick={() => select(top)} /><Tool icon="close" label={t('Delete')} onClick={() => erase(top)} /></span></i> : null}
          {around && node ? <i class="around" style={px(around)}>
            {typing ? null : <span class={around.top < 24 ? 'below' : ''}><b onPointerDown={(e) => drag(e, selected)} title={t('Drag to move')}>{t(def?.label ?? node.type)}</b></span>}</i> : null}
          {typing && typing !== 'text' && around ? <div class="format" style={px({ left: Math.max(0, around.left), top: around.top < 44 ? around.top + around.height + 6 : around.top - 42 })} onPointerDown={(e) => { if (!(e.target as Element).closest('input')) e.preventDefault(); }}>
            <button title={t('Bold')} aria-label={t('Bold')} onMouseDown={(e) => e.preventDefault()} onClick={() => format('bold')}><b>B</b></button>
            <button title={t('Italic')} aria-label={t('Italic')} onMouseDown={(e) => e.preventDefault()} onClick={() => format('italic')}><em>I</em></button>
            <button onMouseDown={(e) => e.preventDefault()} onClick={() => format('createLink')}>{t('Link')}</button>
            {typing === 'rich' ? <button onMouseDown={(e) => e.preventDefault()} onClick={() => format('insertUnorderedList')}>{t('List')}</button> : null}</div> : null}
          {line ? <i class="line" style={px({ ...line, width: Math.max(3, line.width), height: Math.max(3, line.height) })} /> : null}
        </div>
      </div>
    </main>
    {structure ? <nav aria-label={t('Structure')}>
      <h2>{t('Structure')}</h2>
      {root.length ? Rows({ nodes: root, level: 0 }) : <p>{t('The page is empty.')}</p>}
    </nav> : null}
    {linking ? <LinkDialog done={link} /> : null}
    {naming ? <NameDialog done={saveAsPart} /> : null}
  </>;
}

/** Chooses whether the design of the element or of one of its classes is changed. */
function Classes({ list, known, target, choose, set }: { list: string[]; known: string[]; target: string; choose: (name: string) => void; set: (list: string[]) => void }) {
  const [name, setName] = useState('');
  const add = (e: Event) => {
    e.preventDefault();
    if (!list.includes(name)) set([...list, name]);
    choose(name); setName('');
  };
  return <><div class="buttons" role="group" aria-label={t('Change the design of')}>
    <button aria-pressed={!target} onClick={() => choose('')}>{t('This element')}</button>
    {list.map((c) => <span class="chip"><button aria-pressed={c === target} title={t('All elements with this class')} onClick={() => choose(c)}>.{c}</button><button aria-label={`${t('Remove')}: ${c}`} title={t('Remove')} onClick={() => { set(list.filter((x) => x !== c)); choose(''); }}>×</button></span>)}</div>
    <form class="add-class" onSubmit={add}><input aria-label={t('Class')} placeholder={t('Class')} list="classes" required pattern="-?[_a-zA-Z][_a-zA-Z0-9\-]*" value={name} onInput={(e) => setName(e.currentTarget.value)} /><button>{t('Add class')}</button>
      <datalist id="classes">{known.filter((c) => !list.includes(c)).map((c) => <option value={c} />)}</datalist></form>
    {target ? <p>{t('This changes all elements with the class .%s on the whole website.', target)}</p> : null}</>;
}

function NameDialog({ done }: { done: (name: string) => void }) {
  const dialog = useRef<HTMLDialogElement>(null), name = useRef('');
  useEffect(() => dialog.current!.showModal(), []);
  return <dialog ref={dialog} aria-label={t('Save as section')} onClose={() => done(dialog.current!.returnValue === 'ok' ? name.current.trim() : '')}>
    <form method="dialog"><p>{t('A section can be used on many pages. Changes to it show everywhere.')}</p>
      <div class="row"><label for="part-name">{t('Name')}</label><input id="part-name" required onInput={(e) => { name.current = e.currentTarget.value; }} /></div>
      <div class="buttons"><button value="ok" class="primary">{t('Save as section')}</button><button type="button" onClick={() => dialog.current!.close()}>{t('Cancel')}</button></div></form>
  </dialog>;
}

function More({ node, set }: { node: Node; set: (fields: Partial<Node>, key: string) => void }) {
  return <details open><summary>{t('Name and anchor')}</summary>
    <div class="row"><label for="more-name">{t('Name in the structure')}</label><input id="more-name" value={node.name ?? ''} onInput={(e) => set({ name: e.currentTarget.value || undefined }, 'name')} /></div>
    <div class="row"><label for="more-anchor">{t('Anchor')}</label><input id="more-anchor" value={node.anchor ?? ''} pattern="[a-zA-Z][a-zA-Z0-9_\-]*" onInput={(e) => { const v = e.currentTarget.value; if (/^([a-zA-Z][a-zA-Z0-9_-]{0,99})?$/.test(v)) set({ anchor: v || undefined }, 'anchor'); }} /></div>
  </details>;
}

function LinkDialog({ done }: { done: (address: string) => void }) {
  const dialog = useRef<HTMLDialogElement>(null), address = useRef('');
  useEffect(() => dialog.current!.showModal(), []);
  return <dialog ref={dialog} aria-label={t('Link')} onClose={() => done(dialog.current!.returnValue === 'ok' ? address.current : '')}>
    <form method="dialog"><div class="row"><label for="link-address">{t('Address')}</label><input id="link-address" placeholder="https://" required pattern="(https?://|mailto:|tel:|/|#).*" onInput={(e) => { address.current = e.currentTarget.value; }} /></div>
      <div class="buttons"><button value="ok" class="primary">{t('Add link')}</button><button type="button" onClick={() => dialog.current!.close()}>{t('Cancel')}</button></div></form>
  </dialog>;
}

render(<App />, document.getElementById('app')!);
