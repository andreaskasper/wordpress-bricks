import { render } from 'preact';
import { useEffect, useLayoutEffect, useRef, useState } from 'preact/hooks';
import { Canvas, type Box } from './canvas';
import { cleanPaste, holdsChildren } from './clean';
import type { Breakpoint, Node, Value } from './compiler';
import { startDrag, type Drop } from './drag';
import { compiler, data, request, t, words } from './env';
import { Content, Design } from './fields';
import { useHistory } from './history';
import { edit, find, insert, move, newId, placeFor, placeOf, remove, withNewIds, listOf, type Place } from './tree';
import './editor.css';

interface Saved { root: Node[]; version: string; html: string; css: string; status: string }
const sizes: [Breakpoint, string, number][] = [['base', 'Desktop', 1280], ['md', 'Tablet', 820], ['sm', 'Phone', 390]];
const typesInto = (target: EventTarget | null) => !!(target as Element | null)?.closest?.('input:not([type=checkbox]):not([type=color]),textarea,select,dialog,[contenteditable]');
/** Preact leaves numbers as they are. */
const px = (values: Record<string, number>) => Object.fromEntries(Object.entries(values).map(([name, value]) => [name, `${value}px`]));
const label = (node: Node) => {
  const def = compiler.elements.get(node.type);
  if (node.name) return node.name;
  const text = Object.entries(def?.props ?? {}).map(([name, rule]) => (['text', 'inline', 'rich'].includes(rule.kind) && !node.children ? node.props[name] ?? rule.default : '')).find((v) => typeof v === 'string' && v) as string | undefined;
  return (text && new DOMParser().parseFromString(text, 'text/html').body.textContent!.slice(0, 60)) || t(def?.label ?? node.type);
};

function App() {
  const tree = useHistory(data.page.root);
  const root = tree.now;
  const [selected, setSelected] = useState(''), [hovered, setHovered] = useState('');
  const [breakpoint, setBreakpoint] = useState<Breakpoint>('base');
  const [tab, setTab] = useState<'content' | 'design'>('content');
  const [title, setTitle] = useState(data.title), [status, setStatus] = useState(data.status);
  const [message, setMessage] = useState(''), [problem, setProblem] = useState<'' | 'conflict' | 'theme'>('');
  const [dirty, setDirty] = useState(false), [saving, setSaving] = useState(false);
  const [draft, setDraft] = useState(data.page.draft), [locked, setLocked] = useState(data.lockedBy), [replaces, setReplaces] = useState(data.replaces);
  const [drop, setDrop] = useState<Drop | null>(null), [typing, setTyping] = useState('');
  const [canvas, setCanvas] = useState<Canvas | null>(null), [layout, setLayout] = useState(0);
  const [space, setSpace] = useState({ width: 1280, height: 800 });
  const frame = useRef<HTMLIFrameElement>(null), stage = useRef<HTMLDivElement>(null);
  const version = useRef(data.page.version), stored = useRef(data.page.root);

  const node = find(root, selected), def = node && compiler.elements.get(node.type);

  function change(next: Node[], key = '') { if (next !== tree.latest()) { tree.change(next, key); setDirty(true); setMessage(''); } }
  const setProp = (name: string, value: Value | undefined, key: string) => change(edit(tree.latest(), selected, (n) => {
    const props = { ...n.props };
    if (value === undefined) delete props[name]; else props[name] = value;
    return { ...n, props };
  }), key.endsWith(' ') ? '' : `${selected} ${key}`);
  const setStyle = (key: string, changes: Record<string, string>) => change(edit(tree.latest(), selected, (n) => {
    const set = { ...n.styles[key] }, styles = { ...n.styles };
    for (const [name, value] of Object.entries(changes)) if (value) set[name] = value; else delete set[name];
    if (Object.keys(set).length) styles[key] = set; else delete styles[key];
    return { ...n, styles };
  }), `${selected} ${key} ${Object.keys(changes)[0]}`);

  /* ---------- actions ---------- */

  const create = (type: string): Node => ({ id: newId(), type, props: {}, styles: compiler.elements.get(type)!.start ?? {}, ...(holdsChildren(compiler.elements.get(type)!.view) ? { children: [] } : {}) });
  function add(type: string, place = placeFor(tree.latest(), selected)) {
    const added = create(type);
    change(insert(tree.latest(), [added], place));
    select(added.id);
  }
  function select(id: string) { setSelected(id); if (id) requestAnimationFrame(() => canvas?.reveal(id)); }
  function drag(event: PointerEvent, id: string, type = '') {
    startDrag(event, {
      dragged: () => (id ? find(tree.latest(), id) : null), root: tree.latest, canvas: () => canvas, frame: () => frame.current, show: setDrop,
      drop: (place: Place) => { if (type) add(type, place); else { change(move(tree.latest(), id, place)); setSelected(id); } },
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
    const [copy] = withNewIds([source]);
    change(insert(now, [copy], { parent: at.parent, index: at.index + 1 }));
    select(copy.id);
  }
  function shift(by: number) {
    const now = tree.latest(), at = placeOf(now, selected);
    if (!at || at.index + by < 0 || at.index + by >= listOf(now, at.parent)!.length) return;
    change(move(now, selected, { parent: at.parent, index: at.index + (by > 0 ? 2 : -1) }));
  }
  function step(way: 'undo' | 'redo') { tree[way](); setDirty(true); setMessage(''); }

  async function save(options: { publish?: boolean; overwrite?: boolean } = {}) {
    if (saving) return;
    const sent = tree.latest();
    setSaving(true); setProblem(''); setMessage(t('Saving…'));
    try {
      if (options.overwrite) version.current = (await request<{ version: string }>(data.api)).version;
      const result = await request<Saved>(data.api, 'POST', { root: sent, version: version.current, title, ...(options.publish ? { publish: true } : {}) });
      version.current = result.version;
      stored.current = sent;
      setStatus(result.status); setDraft(null); setReplaces(false);
      const same = result.html === compiler.html(sent) && result.css === compiler.css(sent);
      if (tree.latest() === sent) {
        // The server may have removed something. What it stored counts.
        if (!same) { tree.replace(result.root); stored.current = result.root; }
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
  live.current = { select: setSelected, drag, type, shortcut, clipboard, selected, typing };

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
    doc.defaultView!.addEventListener('scroll', measure, { passive: true });
    new ResizeObserver(measure).observe(doc.body);
    doc.addEventListener('load', measure, true);
    setCanvas(opened);
  }

  useLayoutEffect(() => {
    if (!canvas) return;
    if (typing) canvas.styles(root); else canvas.render(root);
    setLayout((n) => n + 1);
  }, [canvas, root, typing]);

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
    else if (command && key === 'd') run(duplicate);
    else if (key === 'delete' || key === 'backspace') run(erase);
    else if (e.altKey && key === 'arrowup') run(() => shift(-1));
    else if (e.altKey && key === 'arrowdown') run(() => shift(1));
    else if (key === 'escape') run(() => select(placeOf(root, selected)?.parent ?? ''));
    else if (key === 'enter' && !(e.target as Element).closest('button,a,summary')) run(() => type(selected));
  }
  function clipboard(e: ClipboardEvent) {
    if (typesInto(e.target)) return;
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
    if (!dirty || saving || draft || root === stored.current) return;
    // Three seconds after the last change, but at least every thirty.
    const wait = setTimeout(() => {
      lastDraft.current = Date.now();
      stored.current = root;
      request(`${data.api}/draft`, 'POST', { root }).then(async () => {
        // The first draft creates the hidden post, which counts as a version.
        if (!version.current) version.current = (await request<{ version: string }>(data.api)).version;
        setMessage(t('Changes kept, not public yet'));
      }, () => setMessage(t('Not saved yet, no connection')));
    }, Date.now() - lastDraft.current > 30000 ? 0 : 3000);
    return () => clearTimeout(wait);
  }, [root, dirty, saving, draft]);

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
      <Icon type={n.type} /><span>{label(n)}</span></button>
    {n.children?.length ? Rows({ nodes: n.children, level: level + 1 }) : null}</li>)}</ul>;

  return <>
    <header>
      <a class="button" href={data.back}>{t('Back')}</a>
      <input class="title" aria-label={t('Page title')} value={title} onInput={(e) => { setTitle(e.currentTarget.value); setDirty(true); }} />
      <div class="buttons" role="group" aria-label={t('Screen size')}>{sizes.map(([size, name]) => <button aria-pressed={size === breakpoint} onClick={() => setBreakpoint(size)}>{t(name)}</button>)}</div>
      <div class="buttons"><button onClick={() => step('undo')} disabled={!tree.canUndo}>{t('Undo')}</button><button onClick={() => step('redo')} disabled={!tree.canRedo}>{t('Redo')}</button></div>
      <output class={problem ? 'bad' : ''}>{message || (dirty ? t('Unsaved changes') : '')}</output>
      <a class="button" href={data.view} target="_blank" rel="noopener">{t(status === 'publish' ? 'View page' : 'Preview')}</a>
      <button class={status === 'publish' || !data.publish ? 'primary' : ''} disabled={saving} onClick={() => save()}>{t('Save')}</button>
      {status !== 'publish' && data.publish ? <button class="primary" disabled={saving} onClick={() => save({ publish: true })}>{t('Publish')}</button> : null}
    </header>
    <div class="notes">
      {locked ? <p>{t('%s is working on this page right now.', locked)}</p> : null}
      {replaces ? <p>{t('This page has content from the WordPress editor. Saving here replaces it. You can get it back from the revisions.')}</p> : null}
      {draft ? <p>{t('There are unsaved changes from %s.', new Date(draft.time).toLocaleString(data.locale, { dateStyle: 'short', timeStyle: 'short' }))}
        <button onClick={() => { change(draft.root); stored.current = draft.root; setDraft(null); }}>{t('Restore')}</button>
        <button onClick={() => { setDraft(null); request(`${data.api}/draft`, 'DELETE').catch(() => {}); }}>{t('Discard')}</button></p> : null}
      {problem === 'conflict' ? <p class="bad">{t('Someone else has saved this page since you opened it.')}
        <button onClick={() => save({ overwrite: true })}>{t('Overwrite with my version')}</button>
        <button onClick={() => { setDirty(false); setTimeout(() => location.reload()); }}>{t('Load the other version')}</button></p> : null}
    </div>
    <nav aria-label={t('Elements')}>
      <h2>{t('Add')}</h2>
      <div class="add">{data.definition.elements.map((d) => <button onClick={() => add(d.type)} onPointerDown={(e) => drag(e, '', d.type)}><Icon type={d.type} />{t(d.label)}</button>)}</div>
      <h2>{t('Structure')}</h2>
      {root.length ? Rows({ nodes: root, level: 0 }) : <p>{t('The page is empty. Click an element above or drag it onto the page.')}</p>}
    </nav>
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
    <aside aria-label={t('Settings')}>{node ? <>
      <h2>{t(def?.label ?? node.type)}</h2>
      <div class="buttons"><button onClick={() => shift(-1)}>{t('Up')}</button><button onClick={() => shift(1)}>{t('Down')}</button><button onClick={duplicate}>{t('Duplicate')}</button><button onClick={erase}>{t('Delete')}</button></div>
      {def ? <><div class="tabs" role="group" aria-label={t('Settings')}><button aria-pressed={tab === 'content'} onClick={() => setTab('content')}>{t('Content')}</button><button aria-pressed={tab === 'design'} onClick={() => setTab('design')}>{t('Design')}</button></div>
        {tab === 'content' ? <><Content key={selected} node={node} def={def} set={(value, key) => setProp(key.split(' ')[0], value, key)} /><More key={`${selected} more`} node={node} set={(fields, key) => change(edit(tree.latest(), selected, (n) => ({ ...n, ...fields })), `${selected} ${key}`)} /></>
          : <Design key={selected} node={node} def={def} breakpoint={breakpoint} set={setStyle} />}</>
        : <p>{t('The plugin this element belongs to is not active. Its data is kept.')}</p>}
    </> : <p>{t('Select an element on the page. Double-click a text to change it.')}</p>}</aside>
    {linking ? <LinkDialog done={link} /> : null}
  </>;
}

function More({ node, set }: { node: Node; set: (fields: Partial<Node>, key: string) => void }) {
  return <details><summary>{t('Name, anchor and classes')}</summary>
    <div class="row"><label for="more-name">{t('Name in the structure')}</label><input id="more-name" value={node.name ?? ''} onInput={(e) => set({ name: e.currentTarget.value || undefined }, 'name')} /></div>
    <div class="row"><label for="more-anchor">{t('Anchor')}</label><input id="more-anchor" value={node.anchor ?? ''} pattern="[a-zA-Z][a-zA-Z0-9_\-]*" onInput={(e) => { const v = e.currentTarget.value; if (/^([a-zA-Z][a-zA-Z0-9_-]{0,99})?$/.test(v)) set({ anchor: v || undefined }, 'anchor'); }} /></div>
    <div class="row"><label for="more-classes">{t('CSS classes')}</label><input id="more-classes" defaultValue={(node.classes ?? []).join(' ')} onChange={(e) => { const list = e.currentTarget.value.split(/\s+/).filter((c) => /^-?[_a-zA-Z][_a-zA-Z0-9-]{0,99}$/.test(c)); set({ classes: list.length ? list : undefined }, 'classes'); }} /></div>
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
  container: 'M2.500 3.500h11v9h-11zM5 6h6v4H5z', heading: 'M4 3v10M12 3v10M4 8h8', text: 'M2.500 4h11M2.500 8h11M2.500 12h7',
  grid: 'M2.500 3.500h11v9h-11zM6.200 3.500v9M9.800 3.500v9', divider: 'M2 8h12M5 5h6M5 11h6', spacer: 'M3 3h10M3 13h10M8 5v6M6.500 6.500L8 5l1.500 1.500M6.500 9.500L8 11l1.500-1.500',
  video: 'M2.500 3.500h11v9h-11zM7 6l3 2-3 2z', icon: 'M8 2.500l1.700 3.500 3.800.5-2.800 2.700.7 3.800L8 11.200 4.600 13l.7-3.800L2.500 6.500 6.300 6z',
  iconlist: 'M2.500 4l1 1 1.500-2M2.500 8.500l1 1 1.500-2M2.500 13l1 1 1.500-2M7.500 4h6M7.500 8.500h6M7.500 13h6', iconbox: 'M8 2l2.500 2.500L8 7 5.500 4.500zM3 10h10M5 13h6',
  imagebox: 'M3.500 2.500h9v5h-9zM3 10.500h10M5 13.500h6', social: 'M5.500 8a2 2 0 11-4 0 2 2 0 014 0M14.500 4a2 2 0 11-4 0 2 2 0 014 0M14.500 12a2 2 0 11-4 0 2 2 0 014 0M5.300 7l5.400-2.200M5.300 9l5.400 2.200',
  shortcode: 'M5 3H3v10h2M11 3h2v10h-2M9 5l-2 6', html: 'M5 4.500L1.500 8 5 11.500M11 4.500L14.500 8 11 11.500M9 3.500l-2 9',
  image: 'M2.500 3.500h11v9h-11zM3 11.500l3.500-4 2.500 3 2-2 2.500 3', button: 'M2.500 5h11v6h-11zM5.500 8h5',
};
const Icon = ({ type }: { type: string }) => <svg viewBox="0 0 16 16" aria-hidden="true"><path d={icons[type] ?? 'M8 2.500l5 2.750v5.500L8 13.500l-5-2.750v-5.500z'} /></svg>;

render(<App />, document.getElementById('app')!);
