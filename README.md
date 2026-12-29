# Insights (EXT:insights)

A TYPO3 backend module that shows the project's documentation: every
Markdown file in the project's documentation folder, with a page list, a
table of contents, search as you type, Mermaid diagrams to zoom, and a Copy
button on example blocks.

The Markdown is GitHub Flavored Markdown, plus what GitHub and GitLab share
beyond it: alerts (`> [!NOTE]`, with GitLab's own titles), footnotes and front
matter, which is not shown but whose `title` names a document without a
heading. Images in the documentation folder are shown, and an image whose
address ends in `.webm` or `.mp4` is a video player
(`![Recording](/videos/recording.webm)`), with the JPEG of the same name beside
it as its still picture. Images from the web are
blocked by the backend's Content Security Policy. Raw HTML is escaped.
`[[toc]]` and GitLab's `[[_TOC_]]` are left out: the module shows the contents
beside the text.

A VitePress site's pages show as VitePress shows them:

- `::: tip`, `::: info`, `::: warning` and `::: danger`, with an optional
  title after the name, are callouts like the alerts. `::: details` folds its
  text (`{open}` after the title unfolds it). Other containers, such as
  `::: code-group`, show their content. A longer fence (`::::`) holds another
  container.
- An address from the root takes images, videos and downloads from `public/`
  (`/wiring.svg` is `public/wiring.svg`), and documents from the documentation
  folder. Links without `.md` (`/guide/setup`, `setup.html`) and to a folder
  (`/guide/`, its `index.md`) lead to the document.
- `index.md` comes first when there is no `README.md`.
- After a fence's language, line highlights, `:line-numbers` and a code group
  tab's `[name]` are ignored. Code group tabs show as one block after another.

Folders whose name begins with a dot, such as `.vitepress`, are not shown.

Example blocks are coloured by the language after the fence: Bash, YAML, JSON,
HTML, Fluid, XML, PHP, CSS, JavaScript, TypeScript, SQL, TypoScript, INI, diff,
Dockerfile, nginx and Python.

It registers the module `ochorocho_insights` at `/module/content/insights`, as
the last entry of the Content group, without the page tree.

## Installation

```bash
composer require ochorocho/insights
```

TYPO3 v15 and PHP 8.5 or later. The JavaScript and CSS ship built: the site
needs no Node.js or Vite.

## Configuration

The folder is `Documentation/` at the project root. Another one is set in
Settings → Extension Configuration → insights, or in `config/system/`:

```php
$GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['insights']['documentationPath'] = 'docs';
```

The path is relative to the project root, or absolute. Everyone with access to
the module can read the folder's Markdown files and open the images, videos, JSON,
YAML, TXT and CSV files these link, so do not point it at a folder with configuration.

The project root and the folders above it are refused. Symlinks that lead
outside the folder are ignored, and hidden files are never served.

Folders in the documentation folder are left out with `excludeFolders`, a
comma-separated list; by default `node_modules`. A name leaves out every folder
of that name, at any depth; a path, such as `Archive/2019`, only that folder:

```php
$GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['insights']['excludeFolders'] = 'node_modules, Archive/2019';
```

Their Markdown files are not listed or searched, and nothing in them is served.

The module opens on `README.md`, else `index.md`, and lists the documents in the
order that document links them; the rest follow by name. Another first document
is set with `entryDocument`, relative to the documentation folder:

```php
$GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['insights']['entryDocument'] = 'guide/start.md';
```

If it is not a document there, the default applies.

## Links from other modules

A document can be the help for a backend module: name the module in its front
matter, and the module gets a *Documentation* button at the top right.

```yaml
---
modules:
  - web_layout
  - records#filter
---
```

- The value is one module identifier or a list. System → Configuration lists
  the identifiers under *Backend Modules*.
- `#filter` opens the document at that section. It is the section's anchor, as
  in its own link (`#` beside the heading).
- If several documents name a module, the button lists them.
- The button shows only to users who may open Insights and have it in their
  menu, and only in modules that show TYPO3's header with the buttons
  (DocHeader): one that turns it off has no place for it.

## Module position

The module's place comes from its `parent` and `position`. To move it, change
them with a listener to `BeforeModuleCreationEvent` in your site package, for
example to the top of the Help group:

```php
<?php

namespace MyVendor\MySite\EventListener;

use TYPO3\CMS\Backend\Module\BeforeModuleCreationEvent;
use TYPO3\CMS\Core\Attribute\AsEventListener;

#[AsEventListener]
final class MoveInsightsModule
{
    public function __invoke(BeforeModuleCreationEvent $event): void
    {
        if ($event->getIdentifier() !== 'ochorocho_insights') {
            return;
        }
        $event->setConfigurationValue('parent', 'help');
        $event->setConfigurationValue('position', ['top']);
    }
}
```

- `parent`: the identifier of a group, such as `content`, `media`, `site`,
  `admin`, `system`, `user` or `help`, or one of your own. `''` makes Insights
  a group of its own in the main menu.
- `position`: `['top']`, `['bottom']`, `['before' => 'web_list']` or
  `['after' => 'web_list']`, with the identifier of a module in the same group.

Flush the caches afterwards. The URL stays `/module/content/insights`.

To hide the module from some editors, leave it out of their backend group's
module access, or hide it in User TSconfig:

```typoscript
options.hideModules := addToList(ochorocho_insights)
```

## Development

```bash
ddev start
```

installs TYPO3 v15 in `Build/` with the extension, sample documents and an
admin, and builds the assets into `Resources/Public/Dist/`. That build is
committed, because the package ships it: commit it with every change to
`Resources/Private/Assets/`. CI fails if it is out of date. Then open
<https://insights.ddev.site/typo3/module/content/insights> (`admin` /
`Password.1`). `Build/` is generated and not in Git.

The documents are in `Tests/Playwright/Fixtures/Documentation/`: an edited one
shows on the next reload.

## Tests

```bash
ddev exec Build/vendor/bin/phpunit
ddev playwright test
```

The specs (`Tests/Playwright/insights.spec.ts`) also run in the Boombox
project, against its own documents: `ddev playwright test
packages/insights/Tests/Playwright`. The backend account comes from
`TYPO3_BACKEND_USER` and `TYPO3_BACKEND_PASSWORD` (default: the admin above).
