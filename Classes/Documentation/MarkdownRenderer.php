<?php

declare(strict_types=1);

namespace Ochorocho\Insights\Documentation;

use League\CommonMark\Environment\Environment;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\CommonMark\Node\Block\FencedCode;
use League\CommonMark\Extension\CommonMark\Node\Block\Heading;
use League\CommonMark\Extension\CommonMark\Node\Block\HtmlBlock;
use League\CommonMark\Extension\CommonMark\Node\Inline\AbstractWebResource;
use League\CommonMark\Extension\CommonMark\Node\Inline\HtmlInline;
use League\CommonMark\Extension\CommonMark\Node\Inline\Image;
use League\CommonMark\Extension\CommonMark\Node\Inline\Link;
use League\CommonMark\Extension\DefaultAttributes\DefaultAttributesExtension;
use League\CommonMark\Extension\ExternalLink\ExternalLinkExtension;
use League\CommonMark\Extension\Footnote\FootnoteExtension;
use League\CommonMark\Extension\GithubFlavoredMarkdownExtension;
use League\CommonMark\Extension\HeadingPermalink\HeadingPermalink;
use League\CommonMark\Extension\HeadingPermalink\HeadingPermalinkExtension;
use League\CommonMark\Extension\Table\Table;
use League\CommonMark\Node\Block\AbstractBlock;
use League\CommonMark\Node\Inline\Newline;
use League\CommonMark\Node\Node;
use League\CommonMark\Node\StringContainerHelper;
use League\CommonMark\Node\StringContainerInterface;
use League\CommonMark\Parser\MarkdownParser;
use League\CommonMark\Renderer\HtmlRenderer;

/**
 * A document as HTML for the Insights module: GitHub-flavoured Markdown
 * with alerts and footnotes,
 * headings with the anchors GitHub gives them (so "#no-sound" keeps
 * working), links to other documents turned into links inside the module,
 * links to files beside them into downloads, links to the web opening a
 * new tab, images and videos beside them served by the module, and the sections for a table of contents. Raw HTML in the
 * Markdown is escaped; a Mermaid block stays a code block the module's
 * script draws.
 */
final readonly class MarkdownRenderer
{
    public function __construct(private DocumentationTree $tree) {}

    /**
     * @param \Closure(string, string): string $link The module's address of a document and a fragment
     * @param \Closure(string): string $download The module's address of a file to download
     * @param \Closure(string): string $image The module's address of an image
     * @param (\Closure(string): string)|null $video The module's address of a video; without it they stay images
     * @return array{title: string, html: string, headings: list<array{level: int, text: string, id: string}>, diagrams: bool}
     */
    public function render(string $path, \Closure $link, \Closure $download, \Closure $image, ?\Closure $video = null): array
    {
        $environment = $this->environment();
        $document = (new MarkdownParser($environment))->parse($this->tree->read($path));

        $title = '';
        $headings = [];
        $diagrams = false;
        foreach ($document->iterator() as $node) {
            if ($node instanceof Link) {
                $target = $this->tree->resolveLink($path, $node->getUrl());
                $file = $target === null ? $this->tree->resolveDownload($path, $node->getUrl()) : null;
                if ($target !== null) {
                    $node->setUrl($link($target['path'], $target['fragment']));
                } elseif ($file !== null) {
                    $node->setUrl($download($file));
                } elseif (($picture = $this->tree->resolveImage($path, $node->getUrl())) !== null) {
                    $node->setUrl($image($picture));
                }
            } elseif ($node instanceof Image) {
                $picture = $this->tree->resolveImage($path, $node->getUrl());
                $film = $video === null ? null : $this->tree->resolveVideo($path, $node->getUrl());
                if ($picture !== null) {
                    $node->setUrl($image($picture));
                } elseif ($video !== null && $film !== null) {
                    $still = $this->tree->still($film);
                    $node->setUrl($video($film));
                    $node->data->set(VideoRenderer::POSTER, $still === null ? '' : $image($still));
                } elseif ($video !== null && $this->tree->namesVideo($path, $node->getUrl())) {
                    $node->data->set(VideoRenderer::MISSING, true);
                }
            } elseif ($node instanceof Heading) {
                $text = trim(StringContainerHelper::getChildText($node, [HeadingPermalink::class]));
                if ($node->getLevel() === 1 && $title === '') {
                    $title = $text;
                } elseif ($node->getLevel() <= 3) {
                    $headings[] = ['level' => $node->getLevel(), 'text' => $text, 'id' => self::slug($node)];
                }
            } elseif ($node instanceof FencedCode && $node->getInfoWords()[0] === 'mermaid') {
                $diagrams = true;
            }
        }

        return [
            'title' => $title !== '' ? $title : $this->tree->title($path),
            'html' => (new HtmlRenderer($environment))->renderDocument($document)->getContent(),
            'headings' => $headings,
            'diagrams' => $diagrams,
        ];
    }

    /** Whether a document links a file for download, or links or shows an image or a video, with its still picture. */
    public function offers(string $path, string $file): bool
    {
        if ($this->tree->find($path) === null) {
            return false;
        }
        foreach ((new MarkdownParser($this->environment()))->parse($this->tree->read($path))->iterator() as $node) {
            if (!$node instanceof AbstractWebResource) {
                continue;
            }
            $url = $node->getUrl();
            $video = $node instanceof Image ? $this->tree->resolveVideo($path, $url) : null;
            $offered = [$this->tree->resolveDownload($path, $url), $this->tree->resolveImage($path, $url), $video, $video === null ? null : $this->tree->still($video)];
            if (in_array($file, $offered, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The document's text for the search: one entry per section (the part
     * before the first section heading has no anchor), its heading and its
     * text without markup. Mermaid diagrams are left out.
     *
     * @return list<array{heading: string, id: string, text: string}>
     */
    public function sections(string $path): array
    {
        $document = (new MarkdownParser($this->environment()))->parse($this->tree->read($path));
        $sections = [['heading' => '', 'id' => '', 'text' => '']];
        foreach ($document->children() as $block) {
            if ($block instanceof Heading) {
                $text = trim(StringContainerHelper::getChildText($block, [HeadingPermalink::class]));
                if ($block->getLevel() === 1) {
                    $sections[0]['heading'] = $text;
                } elseif ($block->getLevel() <= 3) {
                    $sections[] = ['heading' => $text, 'id' => self::slug($block), 'text' => ''];
                } else {
                    $sections[array_key_last($sections)]['text'] .= ' ' . $text;
                }
                continue;
            }
            if (($block instanceof FencedCode && $block->getInfoWords()[0] === 'mermaid') || $block instanceof HtmlBlock) {
                continue;
            }
            $sections[array_key_last($sections)]['text'] .= ' ' . self::text($block);
        }

        return array_values(array_map(static fn (array $section): array => [
            ...$section,
            'text' => trim((string)preg_replace('/\s+/u', ' ', $section['text'])),
        ], array_filter($sections, static fn (array $section): bool => $section['heading'] !== '' || trim($section['text']) !== '')));
    }

    /** A block's text: its literals, a space between blocks and at line breaks; no raw HTML. */
    private static function text(Node $block): string
    {
        $text = '';
        foreach ($block->iterator() as $node) {
            if ($node instanceof HtmlBlock || $node instanceof HtmlInline) {
                continue;
            }
            if ($node instanceof StringContainerInterface) {
                $text .= $node->getLiteral();
            } elseif ($node instanceof AbstractBlock || $node instanceof Newline) {
                $text .= ' ';
            }
        }

        return $text;
    }

    private function environment(): Environment
    {
        $environment = new Environment([
            'html_input' => 'escape',
            'allow_unsafe_links' => false,
            'heading_permalink' => [
                // The page's title (h1) is no section to link to.
                'min_heading_level' => 2,
                'id_prefix' => '',
                'fragment_prefix' => '',
                'apply_id_to_heading' => true,
                'insert' => 'after',
                'symbol' => '#',
                'title' => 'Link to this section',
            ],
            // The backend's CSP blocks other sites in its frame.
            'external_link' => [
                'open_in_new_window' => true,
                'nofollow' => '',
            ],
            // "^[text]" is neither GitHub's nor GitLab's.
            'footnote' => ['enable_inline_footnotes' => false],
            'default_attributes' => [
                Table::class => ['class' => 'table table-striped table-hover'],
            ],
        ]);
        $environment->addExtension(new CommonMarkCoreExtension());
        $environment->addExtension(new GithubFlavoredMarkdownExtension());
        $environment->addExtension(new ExternalLinkExtension());
        $environment->addExtension(new FootnoteExtension());
        $environment->addExtension(new AlertExtension());
        $environment->addExtension(new VitePressExtension());
        $environment->addExtension(new HeadingPermalinkExtension());
        $environment->addExtension(new DefaultAttributesExtension());
        // Before CommonMark's own, which takes what this one leaves
        $environment->addRenderer(Image::class, new VideoRenderer(), 10);

        return $environment;
    }

    private static function slug(Heading $heading): string
    {
        foreach ($heading->children() as $child) {
            if ($child instanceof HeadingPermalink) {
                return $child->getSlug();
            }
        }

        return '';
    }
}
