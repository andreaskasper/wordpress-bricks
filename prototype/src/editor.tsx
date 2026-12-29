import { render } from 'preact';
import { useEffect, useRef, useState } from 'preact/hooks';
import { css, elements, html, prop, rules, valid, type Bp, type Node } from './compiler';
import './editor.css';

const data = JSON.parse(document.getElementById('data')!.textContent!) as { canvas: string; save: string; nonce: string; view: string; title: string; root: Node[] };
const widths: Record<Bp, string> = { base: '100%', md: '900px', sm: '390px' };
const newId = () => Array.from(crypto.getRandomValues(new Uint8Array(6)), (n) => 'abcdefghijklmnopqrstuvwxyz234567'[n % 32]).join('');

type Path = { list: Node[]; index: number; parent: Node | null };
function find(list: Node[], id: string, parent: Node | null = null): Path | null {
  for (let index = 0; index < list.length; index++) {
    if (list[index].id === id) return { list, index, parent };
    const hit = find(list[index].children ?? [], id, list[index]);
    if (hit) return hit;
  }
  return null;
}

function App() {
  const [root, setRoot] = useState(data.root);
  const [past, setPast] = useState<Node[][]>([]);
  const [future, setFuture] = useState<Node[][]>([]);
  const [selected, setSelected] = useState('');
  const [bp, setBp] = useState<Bp>('base');
  const [status, setStatus] = useState('');
  const [ready, setReady] = useState(0);
  const [box, setBox] = useState<DOMRect | null>(null);
  const frame = useRef<HTMLIFrameElement>(null);
  const typing = useRef('');
  const lastEdit = useRef({ key: '', at: 0 });
  const live = useRef({ root, change, setSelected });
  live.current = { root, change, setSelected };

  function change(edit: (copy: Node[]) => void, key = '') {
    const copy = structuredClone(live.current.root);
    edit(copy);
    // Keystrokes in the same field within a second form one undo step.
    const now = Date.now();
    if (!key || lastEdit.current.key !== key || now - lastEdit.current.at > 1000) setPast((p) => [...p.slice(-99), live.current.root]);
    lastEdit.current = { key, at: now };
    setFuture([]);
    setRoot(copy);
    setStatus('Unsaved');
  }
  function step(from: Node[][], setFrom: typeof setPast, setTo: typeof setPast) {
    if (!from.length) return;
    setTo((t) => [...t, root]);
    setFrom(from.slice(0, -1));
    lastEdit.current = { key: '', at: 0 };
    setRoot(from[from.length - 1]);
    setStatus('Unsaved');
  }
  const undo = () => step(past, setPast, setFuture);
  const redo = () => step(future, setFuture, setPast);

  // The compiled HTML goes between two comment markers, so the DOM equals the published page.
  useEffect(() => {
    const doc = frame.current?.contentDocument;
    if (!ready || !doc) return;
    let style = doc.getElementById('gwb-live');
    if (!style) { style = doc.createElement('style'); style.id = 'gwb-live'; doc.head.append(style); }
    style.textContent = css(root);
    if (typing.current) return;
    const walker = doc.createTreeWalker(doc.body, NodeFilter.SHOW_COMMENT);
    let start: Comment | null = null, end: Comment | null = null;
    while (walker.nextNode()) {
      const c = walker.currentNode as Comment;
      if (c.data === 'gwb:start') start = c;
      if (c.data === 'gwb:end') end = c;
    }
    if (!start || !end) { setStatus('This theme does not output the page content.'); return; }
    const range = doc.createRange();
    range.setStartAfter(start); range.setEndBefore(end); range.deleteContents();
    range.insertNode(range.createContextualFragment(html(root)));
    // Elements without styles have no class, so ids are attached by walking both trees.
    const mark = (nodes: Node[], els: Element[]) => nodes.forEach((n, i) => { (els[i] as any).gwb = n.id; if (n.children) mark(n.children, [...els[i].children]); });
    const top: Element[] = [];
    for (let n = start.nextSibling; n && n !== end; n = n.nextSibling) if (n.nodeType === 1) top.push(n as Element);
    mark(root, top);
  }, [root, ready]);

  const domOf = (id: string) => {
    const doc = frame.current?.contentDocument;
    return doc && id ? [...doc.body.querySelectorAll<HTMLElement>('*')].find((el) => (el as any).gwb === id) ?? null : null;
  };
  useEffect(() => {
    const measure = () => setBox(domOf(selected)?.getBoundingClientRect() ?? null);
    const t = requestAnimationFrame(measure);
    const win = frame.current?.contentWindow;
    win?.addEventListener('scroll', measure); win?.addEventListener('resize', measure);
    return () => { cancelAnimationFrame(t); win?.removeEventListener('scroll', measure); win?.removeEventListener('resize', measure); };
  }, [root, selected, ready, bp]);

  function onLoad() {
    const doc = frame.current!.contentDocument!;
    const idAt = (t: EventTarget | null) => { let el = t as any; while (el && !el.gwb) el = el.parentElement; return el; };
    doc.addEventListener('click', (e) => { e.preventDefault(); live.current.setSelected(idAt(e.target)?.gwb ?? ''); }, true);
    doc.addEventListener('submit', (e) => e.preventDefault(), true);
    doc.addEventListener('dblclick', (e) => {
      const el = idAt(e.target);
      const node = el && find(live.current.root, el.gwb);
      if (!node || node.list[node.index].type !== 'heading') return;
      typing.current = el.gwb;
      el.contentEditable = 'true'; el.focus();
      const input = () => live.current.change((c) => { const p = find(c, typing.current)!; p.list[p.index].props.text = el.innerHTML.replace(/<br>$/, ''); }, 'text' + el.gwb);
      el.addEventListener('input', input);
      el.addEventListener('blur', () => { typing.current = ''; el.removeEventListener('input', input); setReady((r) => r + 1); }, { once: true });
    });
    setReady((r) => r + 1);
  }

  function add(type: string) {
    const id = newId();
    change((c) => {
      const node: Node = { id, type, props: {}, styles: {}, ...(type === 'container' ? { children: [] } : {}) };
      const at = selected ? find(c, selected) : null;
      if (!at) c.push(node);
      else if (at.list[at.index].children) at.list[at.index].children!.push(node);
      else at.list.splice(at.index + 1, 0, node);
    });
    setSelected(id);
  }
  function move(by: number) {
    change((c) => { const p = find(c, selected)!; const to = p.index + by; if (to < 0 || to >= p.list.length) return; const [n] = p.list.splice(p.index, 1); p.list.splice(to, 0, n); });
  }
  async function save() {
    setStatus('Saving');
    const response = await fetch(data.save, { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': data.nonce }, body: JSON.stringify({ root }) }).catch(() => null);
    if (!response?.ok) { setStatus('Saving failed'); return; }
    const result = await response.json();
    setStatus(result.html === html(result.root) && result.css === css(result.root) ? 'Saved' : 'Saved, but server output differs');
    setRoot(result.root);
  }

  const hit = selected ? find(root, selected) : null;
  const node = hit?.list[hit.index];
  const def = node && elements[node.type];
  const Tree = ({ nodes }: { nodes: Node[] }) => <ul>{nodes.map((n) => <li key={n.id}>
    <button class={n.id === selected ? 'on' : ''} onClick={() => setSelected(n.id)}>{elements[n.type].label}{n.type === 'heading' ? <small>{prop(elements.heading, n, 'text').replace(/<[^>]*>/g, '')}</small> : null}</button>
    {n.children?.length ? <Tree nodes={n.children} /> : null}</li>)}</ul>;

  return <>
    <header>
      <strong>{data.title}</strong>
      <span class="group">{(['base', 'md', 'sm'] as Bp[]).map((b) => <button class={b === bp ? 'on' : ''} onClick={() => setBp(b)}>{{ base: 'Desktop', md: 'Tablet', sm: 'Phone' }[b]}</button>)}</span>
      <span class="group"><button onClick={undo} disabled={!past.length}>Undo</button><button onClick={redo} disabled={!future.length}>Redo</button></span>
      <output>{status}</output>
      <a href={data.view} target="_blank">View page</a>
      <button class="primary" onClick={save}>Save</button>
    </header>
    <nav><h2>Add</h2><div class="add">{Object.values(elements).map((d) => <button onClick={() => add(d.type)}>{d.label}</button>)}</div><h2>Structure</h2><Tree nodes={root} /></nav>
    <main><div style={{ width: widths[bp] }}><iframe ref={frame} src={data.canvas} onLoad={onLoad} title="Page" />{box ? <i style={{ left: box.x, top: box.y, width: box.width, height: box.height }} /> : null}</div></main>
    <aside>{node && def ? <>
      <h2>{def.label}</h2>
      <div class="group"><button onClick={() => move(-1)}>Up</button><button onClick={() => move(1)}>Down</button><button onClick={() => { change((c) => { const p = find(c, selected)!; p.list.splice(p.index, 1); }); setSelected(''); }}>Delete</button></div>
      {Object.entries(def.props).map(([name, rule]) => <label>{name}{rule.values
        ? <select value={prop(def, node, name)} onChange={(e) => { const v = e.currentTarget.value; change((c) => { const p = find(c, selected)!; p.list[p.index].props[name] = v; }); }}>{rule.values.map((v) => <option>{v}</option>)}</select>
        : <input value={prop(def, node, name)} onInput={(e) => { const v = e.currentTarget.value; change((c) => { const p = find(c, selected)!; p.list[p.index].props[name] = v; }, name + selected); }} />}</label>)}
      <h2>Style</h2>
      {def.styles.map((name) => <Style key={selected + bp + name} name={name} value={node.styles[bp]?.[name] ?? ''} set={(v) => change((c) => {
        const p = find(c, selected)!; const n = p.list[p.index]; const s = (n.styles[bp] ??= {});
        if (v) s[name] = v; else delete s[name];
      }, name + selected + bp)} />)}
    </> : <p>Select an element on the page. Double-click a heading to edit its text.</p>}</aside>
  </>;
}

function Style({ name, value, set }: { name: string; value: string; set: (v: string) => void }) {
  const [draft, setDraft] = useState(value);
  useEffect(() => setDraft(value), [value]);
  const rule = rules[name];
  const bad = draft !== '' && !valid(name, draft);
  if (rule.values) return <label>{name}<select value={value} onChange={(e) => set(e.currentTarget.value)}><option value="" />{rule.values.map((v) => <option>{v}</option>)}</select></label>;
  return <label>{name}<input value={draft} aria-invalid={bad} onInput={(e) => { const v = e.currentTarget.value.trim(); setDraft(v); if (v === '' || valid(name, v)) set(v); }} /></label>;
}

render(<App />, document.getElementById('app')!);
