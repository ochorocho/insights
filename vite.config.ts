import { defineConfig } from 'vite';
import typo3 from 'vite-plugin-typo3';

// Builds the extension's entry points into the TYPO3 installation in Build/.
export default defineConfig({
  root: `${import.meta.dirname}/Build`,
  plugins: [typo3({ aliases: 'EXT' })],
});
