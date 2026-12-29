<?php

declare(strict_types=1);

namespace Ochorocho\Insights\Documentation;

use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Utility\PathUtility;

/**
 * The Markdown files below the configured folder, in the order README.md links
 * them: README first, then each folder as a section. Files the README does
 * not link come last, by name. Paths are relative to that folder, with
 * "/" between folder and file, and only those found here are ever read.
 *
 * Files of a few plain types beside them - a Grafana dashboard, a config
 * example - are downloads the documents link, images and videos are shown in them.
 */
final class DocumentationTree
{
    private const DEFAULT_FOLDER = 'Documentation';

    /** The first document unless one is configured, whose links give the order: GitHub's, else VitePress' */
    private const INDEXES = ['README.md', 'index.md'];

    /** Where VitePress takes files from that are addressed from the root ("/logo.svg") */
    private const PUBLIC = 'public';

    /** Folders left out unless configured otherwise: a name anywhere, or a path below the folder */
    public const DEFAULT_EXCLUDED = 'node_modules';

    /** What a document may offer for download: data, never pages or scripts a browser would run */
    private const DOWNLOADS = ['json', 'yaml', 'yml', 'txt', 'csv'];

    /** What a document may show, with its content type */
    private const IMAGES = [
        'png' => 'image/png',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'gif' => 'image/gif',
        'webp' => 'image/webp',
        'avif' => 'image/avif',
        'svg' => 'image/svg+xml',
    ];

    /** What a document may play, with its content type */
    private const VIDEOS = [
        'webm' => 'video/webm',
        'mp4' => 'video/mp4',
    ];

    /** As configured: relative to the project, or absolute */
    public readonly string $folder;

    /** The folder's real path, null when it is missing or refused */
    private readonly ?string $root;

    /** @var list<string> Folder names that are left out wherever they are */
    private readonly array $excludedNames;

    /** @var list<string> Folder paths below the root that are left out */
    private readonly array $excludedPaths;

    /** The configured first document, relative to the root; empty for the default */
    private readonly string $entry;

    /** @var list<array{path: string, title: string, section: string}>|null */
    private ?array $documents = null;

    /** @var array<string, list<array{path: string, title: string, fragment: string}>>|null By module identifier */
    private ?array $modules = null;

    /**
     * @param string $excluded Comma-separated: folder names, or paths below the folder
     * @param string $entry The first document, relative to the folder; empty for README.md, else index.md
     */
    public function __construct(string $folder, string $excluded = self::DEFAULT_EXCLUDED, string $entry = '')
    {
        $this->entry = trim($entry, " \t/");
        $entries = array_values(array_filter(array_map(static fn (string $entry): string => trim($entry, " \t/"), explode(',', $excluded))));
        $this->excludedNames = array_values(array_filter($entries, static fn (string $entry): bool => !str_contains($entry, '/')));
        $this->excludedPaths = array_values(array_filter($entries, static fn (string $entry): bool => str_contains($entry, '/')));
        $this->folder = rtrim(trim($folder), '/') ?: self::DEFAULT_FOLDER;
        $project = Environment::getProjectPath();
        $root = realpath(PathUtility::isAbsolutePath($this->folder) ? $this->folder : $project . '/' . $this->folder);
        // Never the project itself or a folder above it: its configuration would be up for download.
        $this->root = $root === false || self::isWithin(realpath($project) ?: $project, $root) ? null : $root;
    }

    /** How the container makes it, see Services.yaml */
    public static function fromConfiguration(ExtensionConfiguration $configuration): self
    {
        $settings = (array)$configuration->get('insights');
        $folder = $settings['documentationPath'] ?? '';
        $excluded = $settings['excludeFolders'] ?? self::DEFAULT_EXCLUDED;
        $entry = $settings['entryDocument'] ?? '';

        return new self(
            is_string($folder) ? $folder : '',
            is_string($excluded) ? $excluded : self::DEFAULT_EXCLUDED,
            is_string($entry) ? $entry : '',
        );
    }

    /** @return list<array{path: string, title: string, section: string}> */
    public function documents(): array
    {
        if ($this->documents !== null) {
            return $this->documents;
        }
        $paths = $this->files();
        $index = array_values(array_intersect([$this->entry, ...self::INDEXES], $paths))[0] ?? '';
        $order = array_flip($this->linkedFrom($index, $paths));
        usort($paths, static fn (string $a, string $b): int => [$a !== $index, $order[$a] ?? PHP_INT_MAX, $a] <=> [$b !== $index, $order[$b] ?? PHP_INT_MAX, $b]);

        return $this->documents = array_map(fn (string $path): array => [
            'path' => $path,
            'title' => $this->title($path),
            'section' => str_contains($path, '/') ? dirname($path) : '',
        ], $paths);
    }

    /**
     * The documents by section: the top-level ones first, then each folder.
     *
     * @return list<array{title: string, documents: list<array{path: string, title: string, section: string}>}>
     */
    public function sections(): array
    {
        $sections = [];
        foreach ($this->documents() as $document) {
            $sections[$document['section']][] = $document;
        }

        return array_map(static fn (string|int $title, array $documents): array => [
            'title' => (string)$title,
            'documents' => $documents,
        ], array_keys($sections), array_values($sections));
    }

    /** The path when it names a document here, else null. */
    public function find(?string $path): ?string
    {
        foreach ($this->documents() as $document) {
            if ($document['path'] === $path) {
                return $path;
            }
        }

        return null;
    }

    public function first(): ?string
    {
        return $this->documents()[0]['path'] ?? null;
    }

    /**
     * The documents whose front matter names a backend module under
     * "modules", in the documents' order: each once, at the section after
     * the "#" if one is given ("web_layout#columns").
     *
     * @return list<array{path: string, title: string, fragment: string}>
     */
    public function documentsForModule(string $identifier): array
    {
        if ($this->modules === null) {
            $this->modules = [];
            foreach ($this->documents() as ['path' => $path, 'title' => $title]) {
                foreach ($this->split($path)['modules'] as $module => $fragment) {
                    $this->modules[$module][] = ['path' => $path, 'title' => $title, 'fragment' => $fragment];
                }
            }
        }

        return $this->modules[$identifier] ?? [];
    }

    /** A document's Markdown, without its front matter. */
    public function read(string $path): string
    {
        if ($this->find($path) === null) {
            throw new \InvalidArgumentException(sprintf('"%s" is not a document in %s', $path, $this->folder), 1791370001);
        }

        return $this->split($path)['text'];
    }

    /** The first heading, else the front matter's title, else the file's name. */
    public function title(string $path): string
    {
        ['text' => $text, 'title' => $title] = $this->split($path);
        if (preg_match('/^# (.*)$/m', $text, $heading) === 1) {
            return trim($heading[1]);
        }

        return $title !== '' ? $title : basename($path, '.md');
    }

    /**
     * A document's text, and the title and the modules (identifier => section)
     * its front matter gives. Two rules around anything but YAML keys are no
     * front matter and stay.
     *
     * @return array{text: string, title: string, modules: array<string, string>}
     */
    private function split(string $path): array
    {
        $file = $this->file($path);
        $text = $file === null ? '' : (string)@file_get_contents($file);
        if (preg_match('/\A---\h*\R(.*?)^---\h*(?:\R|\z)/ms', $text, $match) !== 1) {
            return ['text' => $text, 'title' => '', 'modules' => []];
        }
        try {
            $matter = Yaml::parse($match[1]);
        } catch (ParseException) {
            $matter = null;
        }
        if (!is_array($matter)) {
            return ['text' => $text, 'title' => '', 'modules' => []];
        }
        $title = $matter['title'] ?? '';

        return [
            'text' => substr($text, strlen($match[0])),
            'title' => is_scalar($title) ? trim((string)$title) : '',
            'modules' => self::modules($matter['modules'] ?? []),
        ];
    }

    /**
     * One module or a list of them, each with an optional "#section". A
     * module named twice keeps its first section.
     *
     * @return array<string, string>
     */
    private static function modules(mixed $value): array
    {
        $modules = [];
        foreach (is_array($value) ? $value : [$value] as $module) {
            if (!is_string($module)) {
                continue;
            }
            [$identifier, $fragment] = array_pad(explode('#', trim($module), 2), 2, '');
            if ($identifier !== '') {
                $modules[$identifier] ??= $fragment;
            }
        }

        return $modules;
    }

    /**
     * A relative link from one document resolved to the document it names.
     *
     * @return array{path: string, fragment: string}|null Null for anything but another document here
     */
    public function resolveLink(string $from, string $href): ?array
    {
        [$target, $fragment] = array_pad(explode('#', $href, 2), 2, '');
        $path = $this->relative($from, $target);
        if ($path === null) {
            return null;
        }
        foreach (self::documentsNamedBy($path, str_ends_with($target, '/')) as $candidate) {
            if ($this->find($candidate) !== null) {
                return ['path' => $candidate, 'fragment' => $fragment];
            }
        }

        return null;
    }

    /**
     * The documents a link may mean: as written, VitePress' "setup" and
     * "setup.html" for "setup.md", a folder for its index.
     *
     * @return list<string>
     */
    private static function documentsNamedBy(string $path, bool $folder): array
    {
        if ($folder || $path === '') {
            $base = $path === '' ? '' : $path . '/';

            return array_map(static fn (string $index): string => $base . $index, self::INDEXES);
        }
        if (str_ends_with($path, '.html')) {
            return [substr($path, 0, -5) . '.md'];
        }

        return str_ends_with($path, '.md') ? [$path] : [$path . '.md', $path . '/index.md', $path . '/README.md'];
    }

    /** A relative link from one document resolved to a file here it offers for download, else null. */
    public function resolveDownload(string $from, string $href): ?string
    {
        $path = $this->relative($from, explode('#', $href, 2)[0], self::PUBLIC);

        return $path !== null && $this->download($path) !== null ? $path : null;
    }

    /** A relative address from one document resolved to an image here, else null. */
    public function resolveImage(string $from, string $src): ?string
    {
        $path = $this->relative($from, explode('#', $src, 2)[0], self::PUBLIC);

        return $path !== null && $this->image($path) !== null ? $path : null;
    }

    /** A relative address from one document resolved to a video here, else null. */
    public function resolveVideo(string $from, string $src): ?string
    {
        $path = $this->relative($from, explode('#', $src, 2)[0], self::PUBLIC);

        return $path !== null && $this->video($path) !== null ? $path : null;
    }

    /** Whether an address would be a video here, be it there or not. */
    public function namesVideo(string $from, string $src): bool
    {
        $path = $this->relative($from, explode('#', $src, 2)[0], self::PUBLIC);

        return $path !== null && isset(self::VIDEOS[self::extension($path)]);
    }

    /** A video's still picture: the JPEG of the same name beside it, else null. */
    public function still(string $video): ?string
    {
        $path = substr($video, 0, -strlen(pathinfo($video, PATHINFO_EXTENSION))) . 'jpg';

        return $this->image($path) !== null ? $path : null;
    }

    /** The file a download names, when it is one here and not hidden: its full path, else null. */
    public function download(string $path): ?string
    {
        $file = $this->visibleFile($path);

        return $file !== null && in_array(self::extension($file), self::DOWNLOADS, true) ? $file : null;
    }

    /**
     * An image here that is not hidden: its full path and content type, else null.
     *
     * @return array{file: string, type: string}|null
     */
    public function image(string $path): ?array
    {
        return $this->typedFile($path, self::IMAGES);
    }

    /**
     * A video here that is not hidden: its full path and content type, else null.
     *
     * @return array{file: string, type: string}|null
     */
    public function video(string $path): ?array
    {
        return $this->typedFile($path, self::VIDEOS);
    }

    /**
     * @param array<string, string> $types Content type by extension
     * @return array{file: string, type: string}|null
     */
    private function typedFile(string $path, array $types): ?array
    {
        $file = $this->visibleFile($path);
        $type = $file === null ? null : $types[self::extension($file)] ?? null;

        return $file === null || $type === null ? null : ['file' => $file, 'type' => $type];
    }

    private static function extension(string $file): string
    {
        return strtolower(pathinfo($file, PATHINFO_EXTENSION));
    }

    /** Like file(), but nothing whose name, or whose folder's, begins with a dot. */
    private function visibleFile(string $path): ?string
    {
        $file = $this->file($path);

        return $file === null || str_contains(substr($file, strlen((string)$this->root)), DIRECTORY_SEPARATOR . '.') ? null : $file;
    }

    /**
     * The real path of a file here, else null: a symlink must not lead outside
     * the folder, nor into an excluded one.
     */
    private function file(string $path): ?string
    {
        if ($this->root === null || str_contains($path, "\0") || $this->isExcluded(dirname($path))) {
            return null;
        }
        $file = realpath($this->root . '/' . $path);
        if ($file === false || !is_file($file) || !self::isWithin($file, $this->root)) {
            return null;
        }

        return $this->isExcluded(dirname($this->below($file))) ? null : $file;
    }

    /** Whether a folder below the root ("." for the root) is excluded, or lies in one */
    private function isExcluded(string $folder): bool
    {
        $folder = trim($folder, '/');
        if ($folder === '.' || $folder === '') {
            return false;
        }
        if (array_intersect(explode('/', $folder), $this->excludedNames) !== []) {
            return true;
        }
        foreach ($this->excludedPaths as $excluded) {
            if (str_starts_with($folder . '/', $excluded . '/')) {
                return true;
            }
        }

        return false;
    }

    /** A real path below the root, relative to it with "/" */
    private function below(string $file): string
    {
        return str_replace(DIRECTORY_SEPARATOR, '/', substr($file, strlen((string)$this->root) + 1));
    }

    private static function isWithin(string $path, string $folder): bool
    {
        return $path === $folder || str_starts_with($path, rtrim($folder, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR);
    }

    /**
     * A link's target as a path below the folder, or null when it leads
     * elsewhere. One from the root ("/guide/setup") starts at the folder, or
     * at $root below it, as VitePress' "/logo.svg" does at public/.
     */
    private function relative(string $from, string $target, string $root = ''): ?string
    {
        if ($target === '' || str_starts_with($target, '//') || preg_match('/^[a-z][a-z0-9+.-]*:/i', $target) === 1) {
            return null;
        }
        $parts = [];
        $base = $target[0] === '/' ? $root : dirname($from);
        foreach (explode('/', ($base === '.' ? '' : $base . '/') . rawurldecode($target)) as $part) {
            if ($part === '..') {
                if ($parts === []) {
                    return null;
                }
                array_pop($parts);
            } elseif ($part !== '' && $part !== '.') {
                $parts[] = $part;
            }
        }

        return implode('/', $parts);
    }

    /** @return list<string> */
    private function files(): array
    {
        if ($this->root === null || !is_dir($this->root)) {
            return [];
        }
        $paths = [];
        $directories = new \RecursiveCallbackFilterIterator(
            new \RecursiveDirectoryIterator($this->root, \FilesystemIterator::SKIP_DOTS),
            // Never descend into an excluded folder: node_modules is large
            // Nor into a hidden one, such as .vitepress or .github
            fn (\SplFileInfo $entry): bool => !$entry->isDir() || (!str_starts_with($entry->getFilename(), '.') && !$this->isExcluded($this->below($entry->getPathname()))),
        );
        $files = new \RecursiveIteratorIterator($directories);
        foreach ($files as $file) {
            if (!$file instanceof \SplFileInfo || strtolower($file->getExtension()) !== 'md') {
                continue;
            }
            $path = $this->below($file->getPathname());
            if ($this->file($path) !== null) {
                $paths[] = $path;
            }
        }
        sort($paths);

        return $paths;
    }

    /**
     * The documents a document links, in the order it links them.
     *
     * @param list<string> $paths
     * @return list<string>
     */
    private function linkedFrom(string $index, array $paths): array
    {
        if ($index === '' || !in_array($index, $paths, true)) {
            return [];
        }
        preg_match_all('/\]\(([^)\s#]+)(?:#[^)]*)?\)/', (string)file_get_contents($this->root . '/' . $index), $matches);
        $linked = [];
        foreach ($matches[1] as $href) {
            // As resolveLink() does, without asking for the documents being listed here
            $path = $this->relative($index, $href);
            $named = $path === null ? [] : array_intersect(self::documentsNamedBy($path, str_ends_with($href, '/')), $paths);
            if ($named !== []) {
                $linked[] = reset($named);
            }
        }

        return array_values(array_unique($linked));
    }
}
