/** One section of a document, as ?format=search lists it (InsightsController::searchIndex()). */
export interface SearchSection {
  /** The document's title. */
  document: string;
  /** '' for the part before the first heading. */
  heading: string;
  url: string;
  text: string;
}

/** ?format=search */
export interface SearchIndex {
  sections: SearchSection[];
}

/** The search field, once the core's @typo3/backend/input/clearable.js has extended it. */
export interface ClearableInput extends HTMLInputElement {
  clearable(options: { onClear?: () => void }): void;
}

/** @typo3/backend/copy-to-clipboard.js, as far as used here. */
export interface CopyToClipboardModule {
  copyToClipboard(text: string): void;
}

/** A CodeMirror language, as far as used here: text in, syntax tree out. */
export interface CodeLanguage {
  parser: { parse(text: string): unknown };
}

/** @codemirror/lang-*, each with a factory of its own name. */
export type LanguageFactoryModule = Record<string, (options?: object) => { language: CodeLanguage }>;

/** @codemirror/language, as far as used here. */
export interface CodeMirrorLanguageModule {
  StreamLanguage: { define(parser: unknown): CodeLanguage };
}

/** @typo3/backend/code-editor/stream-parser/typoscript.js */
export interface TypoScriptStreamParserModule {
  TypoScriptStreamParserFactory: new () => { create(): unknown };
}

/** @lezer/highlight, as far as used here. */
export interface LezerHighlightModule {
  classHighlighter: unknown;
  highlightCode(text: string, tree: unknown, highlighter: unknown, putText: (text: string, classes: string) => void, putBreak: () => void): void;
}
