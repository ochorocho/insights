# Insights (EXT:insights)

A TYPO3 backend module that shows the project's documentation: every
Markdown file in the project's documentation folder, with a page list, a
table of contents, search as you type, Mermaid diagrams to zoom, and a Copy
button on example blocks.

The Markdown is GitHub Flavored Markdown, plus what GitHub and GitLab share
beyond it: alerts (`> [!NOTE]`, with GitLab's own titles), footnotes and front
matter, which is not shown but whose `title` names a document without a
heading. Images in the documentation folder are shown, images from the web are
blocked by the backend's Content Security Policy. Raw HTML is escaped.

Example blocks are coloured by the language after the fence: Bash, YAML, JSON,
HTML, Fluid, XML, PHP, CSS, JavaScript, TypeScript, SQL, TypoScript, INI, diff,
Dockerfile, nginx and Python.

It registers the module `boombox_insights` at `/module/boombox/insights`,
under the Boombox group of `EXT:boombox`.

## Configuration

The folder is `Documentation/` at the project root. Another one is set in
Settings → Extension Configuration → insights, or in `config/system/`:

```php
$GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['insights']['documentationPath'] = 'docs';
```

The path is relative to the project root, or absolute. Everyone with access to
the module can read the folder's Markdown files and open the images, JSON,
YAML, TXT and CSV files these link, so do not point it at a folder with configuration.

The project root and the folders above it are refused. Symlinks that lead
outside the folder are ignored, and hidden files are never served.

## Development

```bash
ddev start
```

installs TYPO3 v15 in `Build/` with the extension, sample documents and an
admin, and builds the assets. Then open
<https://insights.ddev.site/typo3/module/boombox/insights> (`admin` /
`Password.1`). `Build/` is generated and not in Git.

The documents are in `Tests/Playwright/Fixtures/Documentation/`: an edited one
shows on the next reload. `EXT:boombox` is a stand-in with only the module
group, in `Tests/Fixtures/Extensions/boombox/`.

## Tests

```bash
ddev exec Build/vendor/bin/phpunit
ddev playwright test
```

The specs (`Tests/Playwright/insights.spec.ts`) also run in the Boombox
project, against its own documents: `ddev playwright test
packages/insights/Tests/Playwright`. The backend account comes from
`TYPO3_BACKEND_USER` and `TYPO3_BACKEND_PASSWORD` (default: the admin above).
