import { render } from 'preact';
import { useEffect, useLayoutEffect, useRef, useState } from 'preact/hooks';
import { Canvas, type Box } from './canvas';
import { cleanPaste, holdsChildren } from './clean';
import { read, type Breakpoint, type Node, type Value } from './compiler';
import { onBlock, refresh } from './dynamic';
import { startDrag, type Drop } from './drag';
import { compiler, data, partsCss, request, siteCss, t, type Part, type Site } from './env';
import { Content, Design } from './fields';
import { useHistory } from './history';
import { SitePanel } from './site';
import { edit, find, insert, move, newId, placeFor, placeOf, remove, withNewIds, listOf, type Place } from './tree';
import './editor.css';

interface Saved { root: Node[]; version: string; html: string; css: string; status: string }
const sizes: [Breakpoint, string, number][] = [['base', 'Desktop', 1280], ['md', 'Tablet', 820], ['sm', 'Phone', 390]];
const typesInto = (target: EventTarget | null) => !!(target as Element | null)?.closest?.('input:not([type=checkbox]):not([type=color]),textarea,select,dialog,[contenteditable]');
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
  const [siteOpen, setSiteOpen] = useState(false), [target, setTarget] = useState(''), [parts, setParts] = useState(data.parts), [naming, setNaming] = useState(false);
  const siteVersion = useRef(data.design.version), siteSaved = useRef(data.design.design);
  const [selected, setSelected] = useState(''), [hovered, setHovered] = useState('');
  const [breakpoint, setBreakpoint] = useState<Breakpoint>('base');
  const [tab, setTab] = useState<'content' | 'design' | 'advanced'>('content');
  // Elements to add, or the settings of the selected one, share the panel on the left.
  const [adding, setAdding] = useState(false), [query, setQuery] = useState('');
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

  function addPart(part: Part, place = placeFor(tree.latest(), selected)) {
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
  function add(type: string, place = placeFor(tree.latest(), selected)) {
    const added = create(type);
    change(insert(tree.latest(), [added], place));
    select(added.id);
  }
  function select(id: string) { setSelected(id); setSiteOpen(false); setAdding(false); if (id) requestAnimationFrame(() => canvas?.reveal(id)); }
  function drag(event: PointerEvent, id: string, type = '', part?: Part) {
    if (!data.full) return;
    startDrag(event, {
      dragged: () => (id ? find(tree.latest(), id) : null), root: tree.latest, canvas: () => canvas, frame: () => frame.current, show: setDrop,
      drop: (place: Place) => { if (part) addPart(part, place); else if (type) add(type, place); else { change(move(tree.latest(), id, place)); setSelected(id); setAdding(false); } },
    });
  }
  function erase() {
    const now = tree.latest(), at = placeOf(now, selected);
    if (!at) return;
    const list = listOf(now, at.parent)!;
    change(remove(now, selected));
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

  const live = useRef<any>({});
  live.current = { select: (id: string) => { setSelected(id); setAdding(false); if (id) setSiteOpen(false); }, drag, type, shortcut, clipboard, selected, typing };

  function open() {
    const doc = frame.current!.contentDocument!, now = () => live.current;
    const opened = Canvas.open(doc, compiler);
    if (!opened) { setProblem('theme'); setMessage(t('This theme does not show the page content.')); return; }
    const busy = (e: Event) => !!(e.target as Element).closest?.('[contenteditable]');
    doc.addEventListener('pointerdown', (e) => {
      if (busy(e) || !e.isPrimary) return;
      const id = opened.idAt(e.target);
      now().select(id);
      if (id) now().drag(e, id);
    });
    doc.addEventListener('click', (e) => { if (!busy(e) || (e.target as Element).closest('a')) e.preventDefault(); }, true);
    doc.addEventListener('dragstart', (e) => e.preventDefault());
    doc.addEventListener('submit', (e) => e.preventDefault(), true);
    doc.addEventListener('dblclick', (e) => { if (!busy(e)) now().type(opened.idAt(e.target), e.target); });
    doc.addEventListener('pointermove', (e) => setHovered(opened.idAt(e.target)));
    doc.documentElement.addEventListener('pointerleave', () => setHovered(''));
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
    else if (!node || drop) return;
    else if (key === 'escape') run(() => select(placeOf(root, selected)?.parent ?? ''));
    else if (key === 'enter' && !(e.target as Element).closest('button,a,summary')) run(() => type(selected));
    else if (!data.full) return;
    else if (command && key === 'd') run(duplicate);
    else if (key === 'delete' || key === 'backspace') run(erase);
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
  const line = outline(drop?.line);

  const Rows = ({ nodes, level }: { nodes: Node[]; level: number }) => <ul>{nodes.map((n) => <li key={n.id}>
    <button data-row={n.id} class={drop?.row?.id === n.id ? `row-${drop.row.where}` : ''} style={{ paddingLeft: `${8 + level * 14}px` }} aria-current={n.id === selected}
      onClick={() => select(n.id)} onPointerDown={(e) => drag(e, n.id)} onPointerEnter={() => setHovered(n.id)} onPointerLeave={() => setHovered('')}>
      <Icon type={n.type} /><span>{label(n, parts)}</span></button>
    {n.children?.length ? Rows({ nodes: n.children, level: level + 1 }) : null}</li>)}</ul>;

  const wanted = (name: string) => name.toLowerCase().includes(query.trim().toLowerCase());
  const Palette = () => {
    const elements = data.definition.elements.filter((d) => d.type !== 'part' && wanted(t(d.label))), sections = parts.filter((p) => p.id !== data.id && wanted(p.title));
    return <><h2>{t('Elements')}</h2>
      {root.length ? null : <p>{t('The page is empty. Click an element or drag it onto the page.')}</p>}
      <input class="search" type="search" aria-label={t('Search elements')} placeholder={t('Search elements')} value={query} onInput={(e) => setQuery(e.currentTarget.value)} />
      <div class="add">{elements.map((d) => <button key={d.type} onClick={() => add(d.type)} onPointerDown={(e) => drag(e, '', d.type)}><Icon type={d.type} /><span>{t(d.label)}</span></button>)}</div>
      {sections.length ? <><h2>{t('Sections')}</h2><div class="sections">{sections.map((p) => <button key={p.id} onClick={() => addPart(p)} onPointerDown={(e) => drag(e, '', 'part', p)}><Icon type="part" /><span>{p.title}</span></button>)}</div></> : null}
      {elements.length || sections.length ? null : <p>{t('Nothing found.')}</p>}</>;
  };

  return <>
    <header>
      <a class="button" href={data.back}>{t('Back')}</a>
      {data.full ? <button aria-pressed={!siteOpen && (adding || !node)} onClick={() => { setSiteOpen(false); setAdding(true); }}>+ {t('Elements')}</button> : null}
      <input class="title" aria-label={t('Page title')} value={title} onInput={(e) => { setTitle(e.currentTarget.value); setDirty(true); }} />
      <div class="buttons" role="group" aria-label={t('Screen size')}>{sizes.map(([size, name]) => <button aria-pressed={size === breakpoint} onClick={() => setBreakpoint(size)}>{t(name)}</button>)}</div>
      <div class="buttons"><button onClick={() => step('undo')} disabled={!history.canUndo}>{t('Undo')}</button><button onClick={() => step('redo')} disabled={!history.canRedo}>{t('Redo')}</button></div>
      {data.full ? <button aria-pressed={siteOpen} onClick={() => setSiteOpen(!siteOpen)}>{t('Design of the website')}</button> : null}
      <button aria-pressed={structure} onClick={() => showStructure(!structure)}>{t('Structure')}</button>
      <output class={problem ? 'bad' : ''}>{message || (dirty ? t('Unsaved changes') : '')}</output>
      <a class="button" href={data.view} target="_blank" rel="noopener">{t(status === 'publish' ? 'View page' : 'Preview')}</a>
      <button class={status === 'publish' || !data.publish ? 'primary' : ''} disabled={saving} onClick={() => save()}>{t('Save')}</button>
      {status !== 'publish' && data.publish ? <button class="primary" disabled={saving} onClick={() => save({ publish: true })}>{t('Publish')}</button> : null}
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
    <aside aria-label={t('Settings')}>{siteOpen ? <SitePanel site={site} set={changeSite} /> : node && !adding ? <>
      <h2>{t(def?.label ?? node.type)}</h2>
      {data.full ? <div class="buttons"><button onClick={() => shift(-1)}>{t('Up')}</button><button onClick={() => shift(1)}>{t('Down')}</button><button onClick={duplicate}>{t('Duplicate')}</button><button onClick={erase}>{t('Delete')}</button>
        {node.type === 'part' ? null : <button onClick={() => setNaming(true)}>{t('Save as section')}</button>}</div> : null}
      {node.type === 'part' ? <><p>{t('This section can be used on several pages. Changes to it show everywhere.')}</p>
        <div class="buttons"><a class="button" href={`${data.edit}${node.props.ref}`} target="_blank" rel="noopener">{t('Edit section')}</a>{data.full ? <button onClick={detach}>{t('Turn into a copy')}</button> : null}</div></>
      : def ? <>{data.full ? <div class="tabs" role="group" aria-label={t('Settings')}><button aria-pressed={tab === 'content'} onClick={() => setTab('content')}>{t('Content')}</button><button aria-pressed={tab === 'design'} onClick={() => setTab('design')}>{t('Design')}</button><button aria-pressed={tab === 'advanced'} onClick={() => setTab('advanced')}>{t('Advanced')}</button></div> : null}
        {def.anchor && node.anchor ? <p>{t('Links to %s open it.', `#${node.anchor}`)}</p> : null}
        {tab === 'content' ? <Content key={selected} node={node} def={def} set={(value, key) => setProp(key.split(' ')[0], value, key)} />
          : <><Classes list={node.classes ?? []} known={site.classes.map((c) => c.name)} target={styled} choose={setTarget} set={setClasses} />
            <Design key={`${selected} ${styled} ${tab}`} advanced={tab === 'advanced'} node={styled ? { styles: site.classes.find((c) => c.name === styled)?.styles ?? {} } : node} def={styled ? { styles: { '': def.styles[''] ?? [] }, base: {} } : def} breakpoint={breakpoint} site={site} ofClass={!!styled} set={setStyle} />
            {tab === 'advanced' ? <More key={`${selected} more`} node={node} set={(fields, key) => change(edit(tree.latest(), selected, (n) => ({ ...n, ...fields })), `${selected} ${key}`)} /> : null}</>}</>
        : <p>{t('The plugin this element belongs to is not active. Its data is kept.')}</p>}
    </> : data.full ? Palette() : <p>{t('Select an element on the page. Double-click a text to change it.')}</p>}</aside>
    <main>
      <div class="stage" ref={stage}>
        <div class="page" style={px({ width: width * scale, height: space.height })}>
          <iframe ref={frame} src={data.canvas} title={t('Page')} onLoad={open} style={{ ...px({ width, height: space.height / scale }), transform: `scale(${scale})` }} />
          {over ? <i class="over" style={px(over)} /> : null}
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

const icons: Record<string, string> = {
  price: 'M8 2.500h5.500V8L8 13.500 2.500 8zM11 5v.1',
  addtocart: 'M2 3h1.700l1.800 7h6.500l1.500-5H4.200M6.500 13.200v.1M11.200 13.200v.1M8.700 6v3M7.200 7.500h3',
  cart: 'M2 3h1.700l1.800 7h6.500l1.500-5H4.200M6.500 13.200v.1M11.200 13.200v.1',
  gallery: 'M2.500 2.500h11v7h-11zM2.500 11.500h3v2h-3zM6.500 11.500h3v2h-3zM10.500 11.500h3v2h-3z',
  details: 'M2.500 6h11v7.500h-11zM2.500 6V3h4v3M6.500 3.500h3.500V6',
  rating: 'M8 2.500l1.700 3.500 3.800.5-2.800 2.700.7 3.800L8 11.200 4.600 13l.7-3.800L2.500 6.500 6.300 6z',
  sale: 'M4 12L12 4M5 6a1 1 0 100-2 1 1 0 000 2M11 12a1 1 0 100-2 1 1 0 000 2',
  filter: 'M2 3h12l-4.500 5.500V13l-3-1.500V8.500Z',
  sorting: 'M5 3v10M2.500 10.500L5 13l2.500-2.500M9 4h5M9 8h3.500M9 12h2',
  breadcrumb: 'M2 8h2M6 5.500L8.500 8 6 10.500M10.500 8H14',
  shop: 'M2.500 6l1-3.500h9l1 3.500zM3.500 6v7.500h9V6M6.500 13.500V9.500h3v4',
  products: 'M2.500 2.500h4.500v5h-4.500zM9 2.500h4.500v5H9zM2.500 10h4.500M9 10h4.500M2.500 12.500h2.500M9 12.500h2.500',
  container: 'M2.500 3.500h11v9h-11zM5 6h6v4H5z', heading: 'M4 3v10M12 3v10M4 8h8', text: 'M2.500 4h11M2.500 8h11M2.500 12h7',
  part: 'M2.500 5.500L8 2.500l5.500 3L8 8.500zM2.500 8L8 11l5.500-3M2.500 10.500l5.500 3 5.500-3',
  menu: 'M2.500 4h11M2.500 8h11M2.500 12h11', posts: 'M2.500 3h4v4h-4zM9 4h4.500M9 6h3M2.500 9.500h4v4h-4zM9 10.500h4.500M9 12.500h3',
  pages: 'M2 6h3v4H2zM6.500 6h3v4h-3zM11 6h3v4h-3z', content: 'M3.500 2.500h9v11h-9zM5.500 5.500h5M5.500 8h5M5.500 10.500h3', comments: 'M2.500 3.500h11v7H7l-3 2.500v-2.500H2.500z', search: 'M10.500 7a3.500 3.500 0 11-7 0 3.500 3.500 0 017 0M9.500 9.500l4 4',
  grid: 'M2.500 3.500h11v9h-11zM6.200 3.500v9M9.800 3.500v9', divider: 'M2 8h12M5 5h6M5 11h6', spacer: 'M3 3h10M3 13h10M8 5v6M6.500 6.500L8 5l1.500 1.500M6.500 9.500L8 11l1.500-1.500',
  video: 'M2.500 3.500h11v9h-11zM7 6l3 2-3 2z', icon: 'M8 2.500l1.700 3.500 3.800.5-2.800 2.700.7 3.800L8 11.200 4.600 13l.7-3.800L2.500 6.500 6.300 6z',
  iconlist: 'M2.500 4l1 1 1.500-2M2.500 8.500l1 1 1.500-2M2.500 13l1 1 1.500-2M7.500 4h6M7.500 8.500h6M7.500 13h6', iconbox: 'M8 2l2.500 2.500L8 7 5.500 4.500zM3 10h10M5 13h6',
  imagebox: 'M3.500 2.500h9v5h-9zM3 10.500h10M5 13.500h6', social: 'M5.500 8a2 2 0 11-4 0 2 2 0 014 0M14.500 4a2 2 0 11-4 0 2 2 0 014 0M14.500 12a2 2 0 11-4 0 2 2 0 014 0M5.300 7l5.400-2.200M5.300 9l5.400 2.200',
  shortcode: 'M5 3H3v10h2M11 3h2v10h-2M9 5l-2 6', html: 'M5 4.500L1.500 8 5 11.500M11 4.500L14.500 8 11 11.500M9 3.500l-2 9',
  form: 'M2.500 2.500h11v3h-11zM2.500 7.500h11v3h-11zM2.500 13.500h5', accordion: 'M2.500 3h11v3h-11zM2.500 8.500h11M2.500 12.500h11', popup: 'M2.500 4.500h8v8h-8zM12 2.500h1.500V4M9.500 6.500l4-4', carousel: 'M5 3.500h6v9H5zM3 6L1.500 8 3 10M13 6l1.500 2-1.500 2',
  slideshow: 'M4.500 2.500h9v7h-9zM2.500 5v7.500h9M5 9l2.500-3 2 2 1.500-1.500 2.500 2.500',
  image: 'M2.500 3.500h11v9h-11zM3 11.500l3.500-4 2.500 3 2-2 2.500 3', button: 'M2.500 5h11v6h-11zM5.500 8h5',
};
const Icon = ({ type }: { type: string }) => <svg viewBox="0 0 16 16" aria-hidden="true"><path d={icons[type] ?? 'M8 2.500l5 2.750v5.500L8 13.500l-5-2.750v-5.500z'} /></svg>;

render(<App />, document.getElementById('app')!);
