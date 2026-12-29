<?php

declare(strict_types=1);

namespace Ochorocho\Insights\Controller;

use Ochorocho\Insights\Documentation\DocumentationTree;
use Ochorocho\Insights\Documentation\MarkdownRenderer;
use Ochorocho\Insights\Http\ByteRange;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Backend\Attribute\AsController;
use TYPO3\CMS\Backend\Routing\UriBuilder;
use TYPO3\CMS\Backend\Template\Components\ButtonBar;
use TYPO3\CMS\Backend\Template\Components\ComponentFactory;
use TYPO3\CMS\Backend\Template\Enum\ModuleLayout;
use TYPO3\CMS\Backend\Template\ModuleTemplate;
use TYPO3\CMS\Backend\Template\ModuleTemplateFactory;
use TYPO3\CMS\Core\Http\JsonResponse;
use TYPO3\CMS\Core\Http\Response;
use TYPO3\CMS\Core\Http\Stream;
use TYPO3\CMS\Core\Imaging\IconFactory;
use TYPO3\CMS\Core\Imaging\IconSize;

/**
 * Insights: the project's documentation, one document at a time, with all
 * of them in a navigation beside it and its sections in a contents list.
 */
#[AsController]
final readonly class InsightsController
{
    private const ROUTE = 'ochorocho_insights';

    public function __construct(
        private ModuleTemplateFactory $moduleTemplateFactory,
        private DocumentationTree $tree,
        private MarkdownRenderer $renderer,
        private UriBuilder $uriBuilder,
        private ComponentFactory $componentFactory,
        private IconFactory $iconFactory,
    ) {}

    public function handleRequest(ServerRequestInterface $request): ResponseInterface
    {
        if (($request->getQueryParams()['format'] ?? '') === 'search') {
            return new JsonResponse(['sections' => $this->searchIndex()]);
        }
        $requested = $request->getQueryParams()['doc'] ?? null;
        $download = $request->getQueryParams()['download'] ?? null;
        if (is_string($download)) {
            return $this->download(is_string($requested) ? $requested : '', $download);
        }
        $image = $request->getQueryParams()['image'] ?? null;
        if (is_string($image)) {
            return $this->image(is_string($requested) ? $requested : '', $image);
        }
        $video = $request->getQueryParams()['video'] ?? null;
        if (is_string($video)) {
            return $this->video(is_string($requested) ? $requested : '', $video, $request->getHeaderLine('Range'));
        }
        $view = $this->moduleTemplateFactory->create($request);
        $view->setLayout(ModuleLayout::WIDE);

        $path = $this->tree->find(is_string($requested) ? $requested : null) ?? $this->tree->first();
        if ($path === null) {
            $view->setTitle('Insights');
            $view->assign('folder', $this->tree->folder);

            return $view->renderResponse('Insights/Empty');
        }

        $document = $this->renderer->render(
            $path,
            fn (string $doc, string $fragment): string => $this->url($doc, $fragment),
            fn (string $file): string => (string)$this->uriBuilder->buildUriFromRoute(self::ROUTE, ['doc' => $path, 'download' => $file]),
            fn (string $file): string => (string)$this->uriBuilder->buildUriFromRoute(self::ROUTE, ['doc' => $path, 'image' => $file]),
            fn (string $file): string => (string)$this->uriBuilder->buildUriFromRoute(self::ROUTE, ['doc' => $path, 'video' => $file]),
        );
        $view->setTitle($document['title'], 'Insights');
        $view->assign('searchUrl', (string)$this->uriBuilder->buildUriFromRoute(self::ROUTE, ['format' => 'search']));
        $this->addPagesToggle($view);
        $view->assignMultiple([
            'document' => $document,
            'path' => $path,
            'sections' => array_map(fn (array $section): array => [
                'title' => $section['title'],
                'documents' => array_map(fn (array $entry): array => [
                    ...$entry,
                    'url' => $this->url($entry['path']),
                    'active' => $entry['path'] === $path,
                ], $section['documents']),
            ], $this->tree->sections()),
        ]);

        return $view->renderResponse('Insights/Index');
    }

    /** Hides the documents' navigation, for more room; insights.ts does the toggling. */
    private function addPagesToggle(ModuleTemplate $view): void
    {
        $toggle = $this->componentFactory->createGenericButton()
            ->setTag('button')
            ->setLabel('Hide pages')
            ->setTitle('Hide pages')
            ->setShowLabelText(true)
            ->setIcon($this->iconFactory->getIcon('actions-panel-collapse-start', IconSize::SMALL))
            ->setAttributes([
                'type' => 'button',
                'data-boombox-pages-toggle' => 'pages',
                'aria-controls' => 'boombox-insights-pages',
                'aria-expanded' => 'true',
            ]);
        $view->getDocHeaderComponent()->getButtonBar()->addButton($toggle, ButtonBar::BUTTON_POSITION_LEFT, 1);
    }

    /**
     * Every document's sections for the search on the page: where it is,
     * the document's and the section's title and the plain text.
     *
     * @return list<array{document: string, heading: string, url: string, text: string}>
     */
    private function searchIndex(): array
    {
        $index = [];
        foreach ($this->tree->documents() as $document) {
            foreach ($this->renderer->sections($document['path']) as $section) {
                $index[] = [
                    'document' => $document['title'],
                    'heading' => $section['id'] === '' ? '' : $section['heading'],
                    'url' => $this->url($document['path'], $section['id']),
                    'text' => $section['text'],
                ];
            }
        }

        return $index;
    }

    /** A file the document links, saved rather than shown: the browser runs nothing in it. */
    private function download(string $doc, string $path): ResponseInterface
    {
        $file = $this->renderer->offers($doc, $path) ? $this->tree->download($path) : null;
        if ($file === null) {
            return new Response('php://temp', 404);
        }

        return new Response(new Stream($file, 'rb'), 200, [
            'Content-Type' => 'application/octet-stream',
            'Content-Disposition' => 'attachment; filename*=UTF-8\'\'' . rawurlencode(basename($file)),
            'Content-Length' => (string)filesize($file),
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** An image the document shows. The policy, in place of the backend's, keeps an SVG's scripts from running. */
    private function image(string $doc, string $path): ResponseInterface
    {
        $image = $this->renderer->offers($doc, $path) ? $this->tree->image($path) : null;
        if ($image === null) {
            return new Response('php://temp', 404);
        }

        return new Response(new Stream($image['file'], 'rb'), 200, [
            'Content-Type' => $image['type'],
            'Content-Length' => (string)filesize($image['file']),
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; img-src data:; sandbox",
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** A video the document shows, or the part of it the player asks for. */
    private function video(string $doc, string $path, string $range): ResponseInterface
    {
        $video = $this->renderer->offers($doc, $path) ? $this->tree->video($path) : null;
        if ($video === null) {
            return new Response('php://temp', 404);
        }
        $size = (int)filesize($video['file']);
        $headers = [
            'Content-Type' => $video['type'],
            'Accept-Ranges' => 'bytes',
            'X-Content-Type-Options' => 'nosniff',
        ];
        $part = ByteRange::fromHeader($range, $size);
        if ($part === null) {
            return new Response(new Stream($video['file'], 'rb'), 200, [...$headers, 'Content-Length' => (string)$size]);
        }
        if ($part === false) {
            return new Response('php://temp', 416, [...$headers, 'Content-Range' => 'bytes */' . $size]);
        }
        $body = new Stream('php://temp', 'r+b');
        $body->write((string)file_get_contents($video['file'], false, null, $part->start, $part->length));
        $body->rewind();

        return new Response($body, 206, [
            ...$headers,
            'Content-Range' => $part->header($size),
            'Content-Length' => (string)$part->length,
        ]);
    }

    private function url(string $doc, string $fragment = ''): string
    {
        return (string)$this->uriBuilder->buildUriFromRoute(self::ROUTE, ['doc' => $doc]) . ($fragment !== '' ? '#' . $fragment : '');
    }
}
