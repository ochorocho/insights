/**
 * A diagram, large: a dialog over the whole module frame with the diagram
 * to zoom and move. Buttons zoom in and out around the middle and fit it
 * back in; the wheel (or a pinch) zooms around the pointer; dragging
 * moves it. Keys: + and - zoom, 0 fits, Escape closes.
 *
 * The dialog borrows the diagram's own SVG and gives it back on closing:
 * Mermaid's styles are scoped to the SVG's id, which a copy would repeat.
 */
const MIN = 0.1;
const MAX = 12;
const STEP = 1.25;

interface Point {
  x: number;
  y: number;
}

export class DiagramViewer {
  dialog: HTMLDialogElement;
  stage: HTMLElement;
  canvas: HTMLElement;
  level: HTMLOutputElement;
  pointers: Map<number, Point>;
  view: { scale: number; x: number; y: number };
  resizer: ResizeObserver;
  figure: HTMLElement | undefined;
  opener: HTMLElement | undefined;
  svg: SVGSVGElement | null | undefined;
  svgStyle: string | null | undefined;
  svgSize: [string | null, string | null] | undefined;
  size: { width: number; height: number } | undefined;

  constructor() {
    this.dialog = document.createElement('dialog');
    this.dialog.className = 'boombox-diagram-viewer';
    this.dialog.setAttribute('aria-label', 'Diagram');
    this.dialog.innerHTML = `
      <div class="boombox-diagram-viewer__bar">
        <div class="btn-group" role="group" aria-label="Zoom">
          <button type="button" class="btn btn-default" data-zoom="out" aria-label="Zoom out" title="Zoom out (−)">−</button>
          <output class="btn btn-default boombox-diagram-viewer__level" aria-live="polite" aria-label="Zoom level">100 %</output>
          <button type="button" class="btn btn-default" data-zoom="in" aria-label="Zoom in" title="Zoom in (+)">+</button>
        </div>
        <button type="button" class="btn btn-default" data-zoom="fit" title="Fit (0)">Fit</button>
        <span class="boombox-diagram-viewer__hint">Scroll to zoom, drag to move</span>
        <button type="button" class="btn btn-default boombox-diagram-viewer__close" data-close>Close</button>
      </div>
      <div class="boombox-diagram-viewer__stage">
        <div class="boombox-diagram-viewer__canvas"></div>
      </div>`;
    document.body.append(this.dialog);

    // The markup above has every part.
    this.stage = this.dialog.querySelector('.boombox-diagram-viewer__stage') as HTMLElement;
    this.canvas = this.dialog.querySelector('.boombox-diagram-viewer__canvas') as HTMLElement;
    this.level = this.dialog.querySelector('.boombox-diagram-viewer__level') as HTMLOutputElement;
    this.pointers = new Map();
    this.view = { scale: 1, x: 0, y: 0 };

    (this.dialog.querySelector('[data-zoom="in"]') as HTMLElement).addEventListener('click', () => this.zoomAtCenter(STEP));
    (this.dialog.querySelector('[data-zoom="out"]') as HTMLElement).addEventListener('click', () => this.zoomAtCenter(1 / STEP));
    (this.dialog.querySelector('[data-zoom="fit"]') as HTMLElement).addEventListener('click', () => this.fit());
    (this.dialog.querySelector('[data-close]') as HTMLElement).addEventListener('click', () => this.dialog.close());
    this.dialog.addEventListener('close', () => this.giveBack());
    this.dialog.addEventListener('keydown', (event) => this.key(event));
    this.stage.addEventListener('wheel', (event) => this.wheel(event), { passive: false });
    this.stage.addEventListener('pointerdown', (event) => this.press(event));
    this.stage.addEventListener('pointermove', (event) => this.move(event));
    for (const type of ['pointerup', 'pointercancel']) {
      this.stage.addEventListener(type, (event) => this.release(event as PointerEvent));
    }
    this.resizer = new ResizeObserver(() => this.dialog.open && this.fit());
    this.resizer.observe(this.stage);
  }

  /** Shows the figure's SVG large; `opener` gets the focus back. */
  open(figure: HTMLElement, opener: HTMLElement = figure): void {
    const svg = figure.querySelector('svg');
    if (!svg) {
      return;
    }
    this.figure = figure;
    this.opener = opener;
    this.svg = svg;
    this.svgStyle = svg.getAttribute('style');
    this.svgSize = [svg.getAttribute('width'), svg.getAttribute('height')];
    // Its natural size, from the viewBox: Mermaid sets width 100% and a max-width.
    const box = svg.viewBox.baseVal;
    this.size = box && box.width ? { width: box.width, height: box.height } : svg.getBBox();
    svg.removeAttribute('style');
    svg.setAttribute('width', String(this.size.width));
    svg.setAttribute('height', String(this.size.height));
    this.canvas.append(svg);
    this.dialog.showModal();
    this.fit();
  }

  giveBack(): void {
    // open() sets the SVG, its size and its figure together.
    if (!this.svg || !this.svgSize || !this.figure) {
      return;
    }
    if (this.svgStyle === null || this.svgStyle === undefined) {
      this.svg.removeAttribute('style');
    } else {
      this.svg.setAttribute('style', this.svgStyle);
    }
    for (const [index, name] of ['width', 'height'].entries()) {
      if (this.svgSize[index] === null) {
        this.svg.removeAttribute(name);
      } else {
        this.svg.setAttribute(name, this.svgSize[index] as string);
      }
    }
    this.figure.append(this.svg);
    this.svg = null;
    this.pointers.clear();
    this.opener?.focus();
  }

  fit(): void {
    const { width, height } = this.stage.getBoundingClientRect();
    if (!this.size || !width || !height) {
      return;
    }
    const scale = Math.min(width / this.size.width, height / this.size.height) * 0.95;
    this.set(scale, (width - this.size.width * scale) / 2, (height - this.size.height * scale) / 2);
  }

  /** Zooms by a factor, keeping the point (x, y) of the stage where it is. */
  zoomAt(factor: number, x: number, y: number): void {
    const scale = Math.min(MAX, Math.max(MIN, this.view.scale * factor));
    const ratio = scale / this.view.scale;
    this.set(scale, x - (x - this.view.x) * ratio, y - (y - this.view.y) * ratio);
  }

  zoomAtCenter(factor: number): void {
    const { width, height } = this.stage.getBoundingClientRect();
    this.zoomAt(factor, width / 2, height / 2);
  }

  set(scale: number, x: number, y: number): void {
    this.view = { scale, x, y };
    this.canvas.style.transform = `translate(${x}px, ${y}px) scale(${scale})`;
    this.level.textContent = `${Math.round(scale * 100)} %`;
  }

  local(event: MouseEvent): Point {
    const rect = this.stage.getBoundingClientRect();
    return { x: event.clientX - rect.left, y: event.clientY - rect.top };
  }

  wheel(event: WheelEvent): void {
    event.preventDefault();
    // A trackpad pinch arrives as a wheel with ctrlKey and small steps.
    const delta = event.deltaMode === 1 ? event.deltaY * 16 : event.deltaY;
    const { x, y } = this.local(event);
    this.zoomAt(Math.exp(-delta * (event.ctrlKey ? 0.01 : 0.0015)), x, y);
  }

  press(event: PointerEvent): void {
    this.stage.setPointerCapture(event.pointerId);
    this.pointers.set(event.pointerId, this.local(event));
    this.stage.classList.add('is-dragging');
  }

  move(event: PointerEvent): void {
    const before = this.pointers.get(event.pointerId);
    if (!before) {
      return;
    }
    const now = this.local(event);
    if (this.pointers.size === 1) {
      this.set(this.view.scale, this.view.x + now.x - before.x, this.view.y + now.y - before.y);
    } else if (this.pointers.size === 2) {
      // Two fingers: zoom by how far apart they moved, around their middle.
      const other = ([...this.pointers.entries()].find(([id]) => id !== event.pointerId) as [number, Point])[1];
      const apart = (a: Point): number => Math.hypot(a.x - other.x, a.y - other.y) || 1;
      this.zoomAt(apart(now) / apart(before), (now.x + other.x) / 2, (now.y + other.y) / 2);
    }
    this.pointers.set(event.pointerId, now);
  }

  release(event: PointerEvent): void {
    this.pointers.delete(event.pointerId);
    if (!this.pointers.size) {
      this.stage.classList.remove('is-dragging');
    }
  }

  key(event: KeyboardEvent): void {
    if (event.target instanceof HTMLButtonElement && (event.key === 'Enter' || event.key === ' ')) {
      return;
    }
    const actions: Record<string, () => void> = { '+': () => this.zoomAtCenter(STEP), '=': () => this.zoomAtCenter(STEP), '-': () => this.zoomAtCenter(1 / STEP), 0: () => this.fit() };
    if (actions[event.key]) {
      event.preventDefault();
      actions[event.key]();
    }
  }
}
