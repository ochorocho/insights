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
 * example - are downloads the documents link, images are shown in them.
 */
final class DocumentationTree
{
    private const DEFAULT_FOLDER = 'Documentation';

    private const INDEX = 'README.md';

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

    /** As configured: relative to the project, or absolute */
    public readonly string $folder;

    /** The folder's real path, null when it is missing or refused */
    private readonly ?string $root;

    /** @var list<array{path: string, title: string, section: string}>|null */
    private ?array $documents = null;

    public function __construct(string $folder)
    {
        $this->folder = rtrim(trim($folder), '/') ?: self::DEFAULT_FOLDER;
        $project = Environment::getProjectPath();
        $root = realpath(PathUtility::isAbsolutePath($this->folder) ? $this->folder : $project . '/' . $this->folder);
        // Never the project itself or a folder above it: its configuration would be up for download.
        $this->root = $root === false || self::isWithin(realpath($project) ?: $project, $root) ? null : $root;
    }

    /** How the container makes it, see Services.yaml */
    public static function fromConfiguration(ExtensionConfiguration $configuration): self
    {
        return new self((string)$configuration->get('insights', 'documentationPath'));
    }

    /** @return list<array{path: string, title: string, section: string}> */
    public function documents(): array
    {
        if ($this->documents !== null) {
            return $this->documents;
        }
        $paths = $this->files();
        $order = array_flip($this->linkedFrom(self::INDEX, $paths));
        usort($paths, static fn (string $a, string $b): int => [$a !== self::INDEX, $order[$a] ?? PHP_INT_MAX, $a] <=> [$b !== self::INDEX, $order[$b] ?? PHP_INT_MAX, $b]);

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
     * A document's text and the title its front matter gives. Two rules
     * around anything but YAML keys are no front matter and stay.
     *
     * @return array{text: string, title: string}
     */
    private function split(string $path): array
    {
        $file = $this->file($path);
        $text = $file === null ? '' : (string)@file_get_contents($file);
        if (preg_match('/\A---\h*\R(.*?)^---\h*(?:\R|\z)/ms', $text, $match) !== 1) {
            return ['text' => $text, 'title' => ''];
        }
        try {
            $matter = Yaml::parse($match[1]);
        } catch (ParseException) {
            $matter = null;
        }
        if (!is_array($matter)) {
            return ['text' => $text, 'title' => ''];
        }
        $title = $matter['title'] ?? '';

        return ['text' => substr($text, strlen($match[0])), 'title' => is_scalar($title) ? trim((string)$title) : ''];
    }

    /**
     * A relative link from one document resolved to the document it names.
     *
     * @return array{path: string, fragment: string}|null Null for anything but another document here
     */
    public function resolveLink(string $from, string $href): ?array
    {
        [$target, $fragment] = array_pad(explode('#', $href, 2), 2, '');
        $path = $this->find($this->relative($from, $target));

        return $path === null ? null : ['path' => $path, 'fragment' => $fragment];
    }

    /** A relative link from one document resolved to a file here it offers for download, else null. */
    public function resolveDownload(string $from, string $href): ?string
    {
        $path = $this->relative($from, explode('#', $href, 2)[0]);

        return $path !== null && $this->download($path) !== null ? $path : null;
    }

    /** A relative address from one document resolved to an image here, else null. */
    public function resolveImage(string $from, string $src): ?string
    {
        $path = $this->relative($from, explode('#', $src, 2)[0]);

        return $path !== null && $this->image($path) !== null ? $path : null;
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
        $file = $this->visibleFile($path);
        $type = $file === null ? null : self::IMAGES[self::extension($file)] ?? null;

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

    /** The real path of a file here, else null: a symlink must not lead outside the folder. */
    private function file(string $path): ?string
    {
        if ($this->root === null || str_contains($path, "\0")) {
            return null;
        }
        $file = realpath($this->root . '/' . $path);

        return $file !== false && is_file($file) && self::isWithin($file, $this->root) ? $file : null;
    }

    private static function isWithin(string $path, string $folder): bool
    {
        return $path === $folder || str_starts_with($path, rtrim($folder, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR);
    }

    /** A link's target as a path below the folder, or null when it leads elsewhere. */
    private function relative(string $from, string $target): ?string
    {
        if ($target === '' || $target[0] === '/' || preg_match('/^[a-z][a-z0-9+.-]*:/i', $target) === 1) {
            return null;
        }
        $parts = [];
        $base = dirname($from);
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
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->root, \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if (!$file instanceof \SplFileInfo || strtolower($file->getExtension()) !== 'md') {
                continue;
            }
            $path = str_replace(DIRECTORY_SEPARATOR, '/', substr($file->getPathname(), strlen($this->root) + 1));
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
        if (!in_array($index, $paths, true)) {
            return [];
        }
        preg_match_all('/\]\(([^)\s#]+\.md)(?:#[^)]*)?\)/', (string)file_get_contents($this->root . '/' . $index), $matches);

        return array_values(array_unique(array_filter($matches[1], static fn (string $path): bool => in_array($path, $paths, true))));
    }
}
