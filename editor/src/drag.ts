import type { Box, Canvas } from './canvas';
import type { Node } from './compiler';
import { contains, find, placeOf, type Place } from './tree';

export interface Drop { place: Place; line: Box | null; row: { id: string; where: 'before' | 'after' | 'inside' } | null }
interface Options {
  /** The moved element, or null for a new one. */
  dragged: () => Node | null;
  root: () => Node[];
  canvas: () => Canvas | null;
  frame: () => HTMLIFrameElement | null;
  show: (drop: Drop | null) => void;
  drop: (place: Place) => void;
}

/**
 * Drags with the pointer from a button, a row of the structure or an element on the page.
 * It starts after a few pixels, so a plain click stays a click.
 */
export function startDrag(event: PointerEvent, options: Options) {
  if (event.button !== 0 || !event.isPrimary) return;
  const source = event.target as Element, view = source.ownerDocument.defaultView!, inside = view !== window;
  const frame = options.frame(), id = event.pointerId;
  if (!frame) return;
  let active = false, current: Drop | null = null, pointer = { x: 0, y: 0 }, loop = 0;

  const zoom = () => frame.getBoundingClientRect().width / frame.clientWidth;
  /** The pointer in the coordinates of the page inside the frame. */
  const toFrame = (e: PointerEvent) => {
    if (inside) return { x: e.clientX, y: e.clientY };
    const rect = frame.getBoundingClientRect();
    return { x: (e.clientX - rect.x) / zoom(), y: (e.clientY - rect.y) / zoom() };
  };
  function search(e?: PointerEvent) {
    const canvas = options.canvas(), root = options.root(), dragged = options.dragged();
    current = null;
    if (canvas && pointer.x >= 0 && pointer.y >= 0 && pointer.x <= frame!.clientWidth && pointer.y <= frame!.clientHeight) {
      const hit = canvas.dropAt(root, pointer.x, pointer.y, dragged);
      if (hit) current = { ...hit, row: null };
    } else if (e && !inside) {
      const row = document.elementFromPoint(e.clientX, e.clientY)?.closest<HTMLElement>('[data-row]'), target = row && find(root, row.dataset.row!);
      if (row && target && !(dragged && contains(dragged, target.id))) {
        const rect = row.getBoundingClientRect(), part = (e.clientY - rect.y) / rect.height, at = placeOf(root, target.id)!;
        const where = target.children && part > 0.25 && part < 0.75 ? 'inside' : part < 0.5 ? 'before' : 'after';
        current = { line: null, row: { id: target.id, where }, place: where === 'inside' ? { parent: target.id, index: target.children!.length } : { parent: at.parent, index: at.index + (where === 'after' ? 1 : 0) } };
      }
    }
    options.show(current);
  }
  function scroll() {
    const zone = 60, height = frame!.clientHeight;
    const over = pointer.x >= 0 && pointer.x <= frame!.clientWidth ? (pointer.y < zone ? pointer.y - zone : pointer.y > height - zone ? pointer.y - height + zone : 0) : 0;
    if (over && Math.abs(over) < 200) { options.canvas()?.doc.scrollingElement?.scrollBy(0, over / 4); search(); }
    loop = requestAnimationFrame(scroll);
  }
  function move(e: PointerEvent) {
    if (e.pointerId !== id) return;
    if (!active) {
      if (Math.hypot(e.clientX - event.clientX, e.clientY - event.clientY) < 5) return;
      active = true;
      source.setPointerCapture?.(id);
      document.body.classList.add('dragging');
      options.canvas()?.doc.body.classList.add('gwb-dragging');
      loop = requestAnimationFrame(scroll);
    }
    e.preventDefault();
    pointer = toFrame(e);
    search(e);
  }
  function end(drop: boolean) {
    view.removeEventListener('pointermove', move);
    view.removeEventListener('pointerup', up);
    view.removeEventListener('pointercancel', cancel);
    for (const w of [window, options.canvas()?.doc.defaultView]) w?.removeEventListener('keydown', key, true);
    cancelAnimationFrame(loop);
    if (!active) return;
    document.body.classList.remove('dragging');
    options.canvas()?.doc.body.classList.remove('gwb-dragging');
    options.show(null);
    // The click that follows would select or add something.
    const stop = (e: Event) => { e.stopPropagation(); e.preventDefault(); };
    view.addEventListener('click', stop, { capture: true, once: true });
    setTimeout(() => view.removeEventListener('click', stop, true));
    if (drop && current) options.drop(current.place);
  }
  const up = (e: PointerEvent) => { if (e.pointerId === id) end(true); };
  const cancel = (e: PointerEvent) => { if (e.pointerId === id) end(false); };
  const key = (e: KeyboardEvent) => { if (active && e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); end(false); } };
  view.addEventListener('pointermove', move);
  view.addEventListener('pointerup', up);
  view.addEventListener('pointercancel', cancel);
  for (const w of [window, options.canvas()?.doc.defaultView]) w?.addEventListener('keydown', key, true);
}
