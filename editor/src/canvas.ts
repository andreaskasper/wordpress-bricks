import type { Compiler, Node } from './compiler';
import { fill } from './dynamic';
import { contains, find, listOf, placeOf, type Place } from './tree';

export interface Box { x: number; y: number; width: number; height: number }

const own = `
[data-gwb-empty]{min-height:72px;outline:1px dashed #8d8d99;outline-offset:-1px;background:repeating-linear-gradient(45deg,#8d8d9914 0 8px,transparent 8px 16px)}
[data-gwb-page-empty]{min-height:60vh}
body.gwb-dragging *{cursor:grabbing!important;user-select:none!important}
hr.gwb-divider{position:relative;overflow:visible}
hr.gwb-divider::after{content:"";position:absolute;inset:-9px 0}
dialog.gwb-popup:not([open]){display:block;position:relative;inset:auto;margin:16px auto;max-height:none;outline:1px dashed #8d8d99}
.gwb-carousel>.gp-nav[hidden]{display:flex!important}
.gwb-form :is(input,select,textarea){pointer-events:none}
[class^="g-"]:not([data-gwb-play]){animation-name:none!important}
[contenteditable]{outline:none;cursor:text}
gwb-add{all:initial;display:grid;place-items:center;box-sizing:border-box;flex:1;align-self:stretch;grid-column:1/-1;min-height:44px;cursor:pointer;color:#62636c;font:300 28px/1 system-ui,sans-serif;user-select:none}
gwb-add::before{content:"+";display:grid;place-items:center;width:32px;height:32px;padding-bottom:4px;box-sizing:border-box;border-radius:50%}
gwb-add:hover::before{background:#1769ff;color:#fff}
gwb-add[data-end]{height:88px;margin:32px 16px;border:1px dashed #8d8d99}
[data-gwb-page-empty]>gwb-add[data-end]{height:40vh}`;

/**
 * The real page in the iframe. The compiled HTML goes between two comments the plugin prints
 * instead of the content, so the page has the same structure as for visitors.
 */
export class Canvas {
  private ids = new WeakMap<Element, string>();
  private elements = new Map<string, HTMLElement>();
  private texts = new Map<string, { element: HTMLElement; prop: string }[]>();
  /** How each element comes in. Only the one whose animation was just changed plays it. */
  private entrances = new Map<string, string>();
  private style: HTMLStyleElement;
  private range: Range;
  readonly body: Element;

  private constructor(readonly doc: Document, private compiler: Compiler, private adds: boolean, start: Comment, end: Comment) {
    this.style = doc.createElement('style');
    const helper = doc.createElement('style');
    helper.textContent = own;
    doc.head.append(this.style, helper);
    this.range = doc.createRange();
    this.range.setStartAfter(start);
    this.range.setEndBefore(end);
    this.body = start.parentElement!;
  }

  /** Null when the theme does not print the page content. */
  static open(doc: Document, compiler: Compiler, adds: boolean): Canvas | null {
    const walker = doc.createTreeWalker(doc.body, NodeFilter.SHOW_COMMENT);
    let start: Comment | null = null;
    while (walker.nextNode()) {
      const comment = walker.currentNode as Comment;
      if (comment.data === 'gwb:start') start = comment;
      if (comment.data === 'gwb:end' && start && start.parentNode === comment.parentNode) return new Canvas(doc, compiler, adds, start, comment);
    }
    return null;
  }

  styles(css: string) {
    this.style.textContent = css;
  }

  render(root: Node[], css: string) {
    this.styles(css);
    // Scripts parsed through a template never run.
    const template = this.doc.createElement('template');
    template.innerHTML = fill(this.compiler.preview(root));
    const content = this.doc.importNode(template.content, true);
    const scrolled = [...this.elements].flatMap(([id, element]) => { const at = element.querySelector(':scope > .gp-track')?.scrollLeft; return at ? [[id, at] as const] : []; });
    this.elements.clear();
    this.texts.clear();
    for (const element of content.querySelectorAll<HTMLElement>('[data-gwb-id],[data-gwb-text]')) {
      const id = element.dataset.gwbId, text = element.dataset.gwbText?.split(' ');
      const node = id ? find(root, id) : null;
      // A list of posts shows its template several times. The first one gets the frame.
      if (id && node) this.ids.set(element, id);
      if (id && node && !this.elements.has(id)) {
        this.elements.set(id, element);
        if (node.children ? !node.children.length : !element.childNodes.length && !element.className && element.tagName !== 'IMG') element.dataset.gwbEmpty = '';
        // A place to click for the first element inside.
        if (this.adds && node.children && !node.children.length) (element.querySelector('.gp-track') ?? element).append(this.doc.createElement('gwb-add'));
      }
      if (text) this.texts.set(text[0], [...(this.texts.get(text[0]) ?? []), { element, prop: text[1] }]);
      element.removeAttribute('data-gwb-id');
      element.removeAttribute('data-gwb-text');
    }
    if (this.adds) {
      const end = this.doc.createElement('gwb-add');
      end.dataset.end = '';
      content.append(end);
    }
    const before = this.entrances;
    this.entrances = new Map([...this.elements.keys()].map((id) => [id, JSON.stringify(Object.entries(find(root, id)!.styles).flatMap(([key, set]) => Object.entries(set).filter(([name]) => name.startsWith('animation-')).map((pair) => [key, ...pair])))]));
    for (const [id, now] of this.entrances) if (now !== (before.get(id) ?? now)) this.elements.get(id)!.dataset.gwbPlay = '';
    this.body.toggleAttribute('data-gwb-page-empty', !root.length);
    const scroller = this.doc.scrollingElement!, top = scroller.scrollTop;
    this.range.deleteContents();
    this.range.insertNode(content);
    scroller.scrollTop = top;
    for (const [id, left] of scrolled) this.elements.get(id)?.querySelector(':scope > .gp-track')?.scrollTo({ left, behavior: 'instant' });
  }

  /** The text of an element, at this place on the page if it has several. */
  textOf(id: string, at?: EventTarget | null) {
    const texts = this.texts.get(id);
    return (at && texts?.find((text) => text.element.contains(at as globalThis.Node))) || texts?.[0];
  }
  idAt(target: EventTarget | null): string {
    let element = target as Element | null;
    while (element && !this.ids.has(element)) element = element.parentElement;
    return element ? this.ids.get(element)! : '';
  }
  box(id: string): Box | null {
    const rect = this.elements.get(id)?.getBoundingClientRect();
    return rect ? { x: rect.x, y: rect.y, width: rect.width, height: rect.height } : null;
  }
  reveal(id: string) { this.elements.get(id)?.scrollIntoView({ block: 'nearest', inline: 'nearest' }); }

  private sideways(parent: string): boolean {
    const element = parent ? this.elements.get(parent) : this.body;
    if (!element) return false;
    // Slides lie one level deeper than their carousel.
    const style = this.doc.defaultView!.getComputedStyle(element.querySelector(':scope > .gp-track') ?? element);
    if (style.display.endsWith('flex')) return style.flexDirection.startsWith('row');
    return style.display.endsWith('grid') && (style.gridAutoFlow.startsWith('column') || style.gridTemplateColumns.split(' ').length > 1);
  }

  /** The line that shows a place between elements. */
  lineFor(root: Node[], { parent, index }: Place): Box {
    const list = listOf(root, parent) ?? [], sideways = this.sideways(parent);
    const before = list[index - 1] && this.box(list[index - 1].id), after = list[index] && this.box(list[index].id);
    const outer = parent ? this.box(parent)! : this.contentBox();
    if (sideways) {
      const near = after ?? before ?? outer;
      return { x: after ? after.x - 2 : before ? before.x + before.width : outer.x + 4, y: near.y, width: 3, height: near.height };
    }
    const near = after ?? before;
    return { x: near?.x ?? outer.x + 4, y: after ? (before ? (before.y + before.height + after.y) / 2 : after.y) - 1 : before ? before.y + before.height : outer.y + outer.height / 2, width: near?.width ?? outer.width - 8, height: 3 };
  }

  /** Where something dropped at this point goes, and the line that shows it. */
  dropAt(root: Node[], x: number, y: number, dragged: Node | null): { place: Place; line: Box } | null {
    let id = this.idAt(this.doc.elementFromPoint(x, y));
    if (id && dragged && contains(dragged, id)) return null;
    let parent = '';
    if (id) {
      const box = this.box(id)!, node = find(root, id)!, sideways = this.sideways(placeOf(root, id)!.parent);
      // Near its edge a container is a neighbour, further in it takes the element.
      const edge = Math.min(12, (sideways ? box.width : box.height) / 4);
      const near = sideways ? x < box.x + edge || x > box.x + box.width - edge : y < box.y + edge || y > box.y + box.height - edge;
      parent = node.children && !near ? id : placeOf(root, id)!.parent;
    }
    const list = listOf(root, parent)!, sideways = this.sideways(parent);
    const boxes = list.map((node) => this.box(node.id));
    let index = list.length;
    for (let i = 0; i < boxes.length; i++) {
      const box = boxes[i];
      if (!box) continue;
      const row = sideways && y < box.y + box.height;
      if (sideways ? (row && x < box.x + box.width / 2) || y < box.y : y < box.y + box.height / 2) { index = i; break; }
    }
    const place = { parent, index };
    return { place, line: this.lineFor(root, place) };
  }

  private contentBox(): Box {
    const { x, y, width, height } = this.body.getBoundingClientRect();
    return { x, y, width, height };
  }
}
