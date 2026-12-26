import { defineConfig, type Plugin } from 'vite';

const ENTRY = 'insights.js';

/**
 * The import map loads insights.js with a cache-busting query; a chunk that
 * imports "../insights.js" gets a second copy, which runs again.
 */
function noChunkImportsTheEntry(): Plugin {
  return {
    name: 'insights:no-chunk-imports-the-entry',
    generateBundle(_options, bundle) {
      for (const chunk of Object.values(bundle)) {
        if (chunk.type === 'chunk' && !chunk.isEntry && [...chunk.imports, ...chunk.dynamicImports].includes(ENTRY)) {
          this.error(`${chunk.fileName} imports ${ENTRY}: move what it needs into a chunk (manualChunks).`);
        }
      }
    },
  };
}

// Builds the backend module's assets into the extension, committed and shipped
// with the package. The core's import map serves them as @ochorocho/insights/.
export default defineConfig({
  base: './',
  plugins: [noChunkImportsTheEntry()],
  build: {
    outDir: 'Resources/Public/Dist',
    emptyOutDir: true,
    target: 'es2022',
    modulePreload: { polyfill: false },
    // Mermaid's diagram types, loaded only when a document has one
    chunkSizeWarningLimit: 2000,
    rollupOptions: {
      input: 'Resources/Private/Assets/Backend/insights.ts',
      output: {
        entryFileNames: ENTRY,
        chunkFileNames: 'chunks/[name]-[hash].js',
        assetFileNames: '[name][extname]',
        // Helpers the entry and the chunks share, kept out of the entry
        manualChunks: (id) => (id.includes('vite/preload-helper') || id.includes('commonjsHelpers') ? 'helpers' : undefined),
      },
    },
  },
});
