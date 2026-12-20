import type { CodeLanguage, CodeMirrorLanguageModule, LanguageFactoryModule, LezerHighlightModule, TypoScriptStreamParserModule } from './types.ts';

/** A module of the core's CodeMirror, from the backend's import map (a name Rollup leaves alone). */
function core<T>(name: string): Promise<T> {
  return import(/* @vite-ignore */ name);
}

/** A language the core ships as a CodeMirror package. */
async function shipped(name: string, options?: object): Promise<CodeLanguage> {
  const module = await core<LanguageFactoryModule>(`@codemirror/lang-${name}`);
  return module[name](options).language;
}

/** A stream parser as a language, as the core does it for TypoScript. */
async function stream(parser: unknown): Promise<CodeLanguage> {
  const { StreamLanguage } = await core<CodeMirrorLanguageModule>('@codemirror/language');
  return StreamLanguage.define(parser);
}

const shell = async () => stream((await import('@codemirror/legacy-modes/mode/shell')).shell);
const yaml = async () => stream((await import('@codemirror/legacy-modes/mode/yaml')).yaml);
const ini = async () => stream((await import('@codemirror/legacy-modes/mode/properties')).properties);
const typoscript = async () => {
  const { TypoScriptStreamParserFactory } = await core<TypoScriptStreamParserModule>('@typo3/backend/code-editor/stream-parser/typoscript.js');
  return stream(new TypoScriptStreamParserFactory().create());
};

/** The languages by the name after the fence. What the core lacks comes from CodeMirror's legacy modes. */
const LANGUAGES = new Map<string, (code: string) => Promise<CodeLanguage>>([
  ['bash', shell],
  ['sh', shell],
  ['shell', shell],
  ['zsh', shell],
  ['yaml', yaml],
  ['yml', yaml],
  ['ini', ini],
  ['properties', ini],
  ['diff', async () => stream((await import('@codemirror/legacy-modes/mode/diff')).diff)],
  ['dockerfile', async () => stream((await import('@codemirror/legacy-modes/mode/dockerfile')).dockerFile)],
  ['nginx', async () => stream((await import('@codemirror/legacy-modes/mode/nginx')).nginx)],
  ['python', async () => stream((await import('@codemirror/legacy-modes/mode/python')).python)],
  ['typoscript', typoscript],
  ['tsconfig', typoscript],
  ['css', () => shipped('css')],
  ['html', () => shipped('html')],
  ['fluid', () => shipped('html')],
  ['xml', () => shipped('xml')],
  ['xlf', () => shipped('xml')],
  ['svg', () => shipped('xml')],
  ['json', () => shipped('json')],
  ['sql', () => shipped('sql')],
  ['javascript', () => shipped('javascript')],
  ['js', () => shipped('javascript')],
  ['typescript', () => shipped('javascript', { typescript: true })],
  ['ts', () => shipped('javascript', { typescript: true })],
  // An example without "<?php" is code all the same.
  ['php', (code) => shipped('php', { plain: !code.includes('<?') })],
]);

function languageOf(code: HTMLElement): string {
  return [...code.classList].find((name) => name.startsWith('language-'))?.slice('language-'.length).toLowerCase() ?? '';
}

async function highlight(code: HTMLElement, load: (code: string) => Promise<CodeLanguage>): Promise<void> {
  const text = code.textContent as string;
  const [{ highlightCode, classHighlighter }, language] = await Promise.all([
    core<LezerHighlightModule>('@lezer/highlight'),
    load(text),
  ]);
  const nodes: Node[] = [];
  highlightCode(text, language.parser.parse(text), classHighlighter, (part, classes) => {
    if (!classes) {
      nodes.push(document.createTextNode(part));
      return;
    }
    const token = document.createElement('span');
    token.className = classes;
    token.textContent = part;
    nodes.push(token);
  }, () => nodes.push(document.createTextNode('\n')));
  code.replaceChildren(...nodes);
}

/**
 * Colours the example blocks with the core's CodeMirror, without an editor:
 * only its parsers and highlighter are used. A block in no known language
 * stays as it is.
 */
export function highlightExamples(article: HTMLElement): void {
  for (const code of article.querySelectorAll<HTMLElement>('pre > code')) {
    const load = LANGUAGES.get(languageOf(code));
    if (load) {
      highlight(code, load).catch((error) => console.warn('Insights: an example could not be highlighted', error));
    }
  }
}
