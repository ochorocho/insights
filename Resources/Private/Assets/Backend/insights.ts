import { DiagramViewer } from './diagram-viewer.ts';
import { highlightExamples } from './highlight.ts';
import './insights.css';
import type { ClearableInput, CopyToClipboardModule, SearchIndex, SearchSection } from './types.ts';

const PAGES_HIDDEN = 'boombox-insights-pages-hidden';

/**
 * Insights: Mermaid blocks become diagrams (Mermaid is loaded only for a
 * document that has one), which open large on a click; the contents list
 * marks the section in view; the docheader's button hides the pages.
 */
async function drawDiagrams(article: HTMLElement): Promise<void> {
  const blocks = [...article.querySelectorAll<HTMLElement>('pre > code.language-mermaid')];
  if (!blocks.length) {
    return;
  }
  const { default: mermaid } = await import('mermaid');
  const dark = matchMedia('(prefers-color-scheme: dark)').matches
    || document.documentElement.dataset.colorScheme === 'dark';
  mermaid.initialize({ startOnLoad: false, theme: dark ? 'dark' : 'neutral', securityLevel: 'strict' });
  let viewer: DiagramViewer | null = null;
  for (const [index, code] of blocks.entries()) {
    const figure = document.createElement('figure');
    figure.className = 'boombox-insights__diagram';
    try {
      const { svg } = await mermaid.render(`boombox-diagram-${index}`, code.textContent as string);
      figure.innerHTML = svg;
      // The figure itself opens it: a button around an SVG of links would nest them.
      figure.tabIndex = 0;
      figure.setAttribute('role', 'button');
      figure.setAttribute('aria-label', 'Diagram: open it large to zoom');
      figure.title = 'Open the diagram large';
      const open = () => {
        viewer ??= new DiagramViewer();
        viewer.open(figure);
      };
      figure.addEventListener('click', open);
      figure.addEventListener('keydown', (event) => {
        if (event.key === 'Enter' || event.key === ' ') {
          event.preventDefault();
          open();
        }
      });
      (code.parentElement as HTMLElement).replaceWith(figure);
    } catch (error) {
      console.warn('Insights: a diagram could not be drawn', error);
    }
  }
}

function remembered(): boolean {
  try {
    return localStorage.getItem(PAGES_HIDDEN) === '1';
  } catch {
    return false;
  }
}

function remember(hidden: boolean): void {
  try {
    localStorage.setItem(PAGES_HIDDEN, hidden ? '1' : '0');
  } catch {
    // Without storage the choice lasts for this page.
  }
}

/** The docheader's "Hide pages": more room for the text, kept for the next page. */
function togglePages(layout: HTMLElement): void {
  const button = document.querySelector<HTMLElement>('[data-boombox-pages-toggle]');
  if (!button) {
    return;
  }
  // The label is the text after the icon.
  const label = [...button.childNodes].reverse().find((node) => node.nodeType === Node.TEXT_NODE && node.textContent?.trim());
  const apply = (hidden: boolean) => {
    layout.classList.toggle('is-pages-hidden', hidden);
    button.setAttribute('aria-expanded', hidden ? 'false' : 'true');
    button.title = hidden ? 'Show pages' : 'Hide pages';
    if (label) {
      label.textContent = button.title;
    }
  };
  apply(remembered());
  button.addEventListener('click', () => {
    const hidden = !layout.classList.contains('is-pages-hidden');
    apply(hidden);
    remember(hidden);
  });
}

function followSections(article: HTMLElement, toc: HTMLElement): void {
  const links = new Map([...toc.querySelectorAll<HTMLAnchorElement>('a[href^="#"]')].map((link) => [decodeURIComponent(link.hash.slice(1)), link]));
  const observer = new IntersectionObserver((entries) => {
    const visible = entries.filter((entry) => entry.isIntersecting).sort((a, b) => a.boundingClientRect.top - b.boundingClientRect.top)[0];
    if (!visible) {
      return;
    }
    for (const link of links.values()) {
      link.removeAttribute('aria-current');
    }
    links.get(visible.target.id)?.setAttribute('aria-current', 'location');
  }, { rootMargin: '0px 0px -70% 0px' });
  for (const id of links.keys()) {
    const heading = document.getElementById(id);
    if (heading) {
      observer.observe(heading);
    }
  }
}

/** The documents fold away on a phone and stay open on wider screens. */
function foldMenu(): void {
  const menu = document.querySelector<HTMLDetailsElement>('.boombox-insights__menu');
  if (!menu) {
    return;
  }
  const narrow = matchMedia('(max-width: 767px)');
  const apply = () => {
    menu.open = !narrow.matches;
  };
  apply();
  narrow.addEventListener('change', apply);
}

const RESULTS = 20;

/** Where the words are in a text, lower-cased; [index, length] pairs in order. */
function hits(text: string, words: string[]): [number, number][] {
  const lower = text.toLowerCase();
  const found: [number, number][] = [];
  for (const word of words) {
    for (let at = lower.indexOf(word); at !== -1; at = lower.indexOf(word, at + word.length)) {
      found.push([at, word.length]);
    }
  }
  return found.sort((a, b) => a[0] - b[0]);
}

/** A text with the words marked, as nodes: nothing of it is read as HTML. */
function marked(text: string, words: string[]): Node[] {
  const nodes: Node[] = [];
  let from = 0;
  for (const [at, length] of hits(text, words)) {
    if (at < from) {
      continue;
    }
    nodes.push(document.createTextNode(text.slice(from, at)));
    const mark = document.createElement('mark');
    mark.textContent = text.slice(at, at + length);
    nodes.push(mark);
    from = at + length;
  }
  nodes.push(document.createTextNode(text.slice(from)));
  return nodes;
}

/** Some words around the first hit in the section's text. */
function snippet(text: string, words: string[]): string {
  const first = hits(text, words)[0]?.[0] ?? 0;
  const start = Math.max(0, text.lastIndexOf(' ', Math.max(0, first - 60)));
  const end = text.indexOf(' ', Math.min(text.length, first + 140));
  return `${start > 0 ? '… ' : ''}${text.slice(start, end === -1 ? text.length : end).trim()}${end === -1 ? '' : ' …'}`;
}

/**
 * The search: every section of every document, fetched the first time the
 * field is used. Every word has to be in the section (its document's title,
 * its heading or its text); a word in a heading counts most. The hits
 * replace the pages while there is something to look for.
 */
interface IndexedSection extends SearchSection {
  where: string;
  all: string;
}

function search(container: HTMLElement): void {
  // The template has every part.
  const field = container.querySelector('[data-docs-search]') as ClearableInput;
  const results = container.querySelector('[data-docs-results]') as HTMLElement;
  const list = container.querySelector('[data-docs-list]') as HTMLElement;
  const count = container.querySelector('[data-docs-count]') as HTMLElement;
  const pages = document.querySelector('.boombox-insights__nav') as HTMLElement;
  let index: Promise<IndexedSection[]> | null = null;

  const load = () => {
    index ??= fetch(container.dataset.searchUrl as string, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
      .then((response): Promise<SearchIndex> => response.json())
      .then(({ sections }) => sections.map((section) => ({
        ...section,
        where: `${section.document} ${section.heading}`.toLowerCase(),
        all: `${section.document} ${section.heading} ${section.text}`.toLowerCase(),
      })))
      // A failed read is tried again with the next search, not kept.
      .catch((error) => {
        index = null;
        throw error;
      });
    return index;
  };

  const show = async () => {
    const words = field.value.toLowerCase().split(/\s+/).filter((word) => word.length > 1);
    results.hidden = words.length === 0;
    pages.hidden = words.length > 0;
    if (!words.length) {
      return;
    }
    let sections: IndexedSection[];
    try {
      sections = await load();
    } catch {
      count.textContent = 'The search is not available right now.';
      list.replaceChildren();
      return;
    }
    if (field.value.toLowerCase().split(/\s+/).filter((word) => word.length > 1).join(' ') !== words.join(' ')) {
      return;
    }
    const found = sections
      .filter((section) => words.every((word) => section.all.includes(word)))
      .map((section) => ({ section, score: words.reduce((sum, word) => sum + (section.where.includes(word) ? 10 : 0) + Math.min(5, hits(section.text, [word]).length), 0) }))
      .sort((a, b) => b.score - a.score);
    count.textContent = found.length
      ? `${found.length} ${found.length === 1 ? 'section' : 'sections'}${found.length > RESULTS ? `, the first ${RESULTS}` : ''}`
      : 'Nothing found.';
    list.replaceChildren(...found.slice(0, RESULTS).map(({ section }) => {
      const link = document.createElement('a');
      link.className = 'list-group-item list-group-item-action';
      link.href = section.url;
      const title = document.createElement('span');
      title.className = 'boombox-insights__result-title';
      title.append(...marked(section.heading ? `${section.document} › ${section.heading}` : section.document, words));
      const text = document.createElement('span');
      text.className = 'boombox-insights__result-text';
      text.append(...marked(snippet(section.text, words), words));
      link.append(title, text);
      return link;
    }));
  };

  field.addEventListener('focus', load, { once: true });
  field.addEventListener('input', show);
  field.addEventListener('keydown', (event) => {
    const first = list.querySelector('a');
    if (event.key === 'Enter' && first && !results.hidden) {
      event.preventDefault();
      first.click();
    }
  });
  // The core's clearable input, from the backend's import map (a name Rollup leaves alone).
  const clearable = '@typo3/backend/input/clearable.js';
  import(/* @vite-ignore */ clearable)
    .then(() => field.clearable({ onClear: () => show() }))
    .catch(() => {});
}

/**
 * A Copy button on every example block (not on the diagrams): the core's
 * copy-to-clipboard, which also works without the clipboard API (the
 * speaker serves plain HTTP) and says "Copied to clipboard" as the backend
 * does.
 */
type CopyButton = HTMLButtonElement & { reset?: ReturnType<typeof setTimeout> };

function copyButtons(article: HTMLElement): void {
  const blocks = [...article.querySelectorAll<HTMLElement>('pre > code:not(.language-mermaid)')];
  if (!blocks.length) {
    return;
  }
  const module = '@typo3/backend/copy-to-clipboard.js';
  const icons = '@typo3/backend/element/icon-element.js';
  import(/* @vite-ignore */ icons).catch(() => {});
  for (const code of blocks) {
    const button: CopyButton = document.createElement('button');
    button.type = 'button';
    button.className = 'btn btn-sm btn-default boombox-insights__copy';
    button.title = 'Copy to the clipboard';
    button.setAttribute('aria-label', 'Copy the example');
    const icon = document.createElement('typo3-backend-icon');
    icon.setAttribute('identifier', 'actions-clipboard');
    icon.setAttribute('size', 'small');
    const label = document.createElement('span');
    label.textContent = 'Copy';
    button.append(icon, label);
    button.addEventListener('click', async () => {
      const { copyToClipboard }: CopyToClipboardModule = await import(/* @vite-ignore */ module);
      copyToClipboard((code.textContent as string).replace(/\n$/, ''));
      label.textContent = 'Copied';
      clearTimeout(button.reset);
      button.reset = setTimeout(() => { label.textContent = 'Copy'; }, 2000);
    });
    // Beside the block, not in it: a long line scrolls the block sideways.
    const example = document.createElement('div');
    example.className = 'boombox-insights__example';
    (code.parentElement as HTMLElement).replaceWith(example);
    example.append(code.parentElement as HTMLElement, button);
  }
}

function start(): void {
  foldMenu();
  const layout = document.querySelector<HTMLElement>('.boombox-insights');
  if (layout) {
    togglePages(layout);
  }
  const finder = document.querySelector<HTMLElement>('.boombox-insights__search');
  if (finder) {
    search(finder);
  }
  const article = document.querySelector<HTMLElement>('.boombox-insights__document');
  if (!article) {
    return;
  }
  copyButtons(article);
  highlightExamples(article);
  drawDiagrams(article);
  const toc = document.querySelector<HTMLElement>('.boombox-insights__toc');
  if (toc && 'IntersectionObserver' in window) {
    followSections(article, toc);
  }
  if (location.hash) {
    document.getElementById(decodeURIComponent(location.hash.slice(1)))?.scrollIntoView();
  }
}

if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', start);
} else {
  start();
}
