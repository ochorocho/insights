<?php

declare(strict_types=1);

namespace Ochorocho\Insights\Tests\Unit\Documentation;

use Ochorocho\Insights\Documentation\DocumentationTree;
use Ochorocho\Insights\Documentation\MarkdownRenderer;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Core\ApplicationContext;
use TYPO3\CMS\Core\Core\Environment;

final class MarkdownRendererTest extends TestCase
{
    protected function setUp(): void
    {
        Environment::initialize(new ApplicationContext('Testing'), true, true, '/nowhere', '/nowhere/public', '/nowhere/var', '/nowhere/config', '/nowhere/typo3', 'UNIX');
    }

    /** @return array{title: string, html: string, headings: list<array{level: int, text: string, id: string}>, diagrams: bool} */
    private function render(string $path, string $folder = 'Documentation'): array
    {
        $renderer = new MarkdownRenderer(new DocumentationTree(__DIR__ . '/../Fixtures/' . $folder));

        return $renderer->render(
            $path,
            static fn (string $doc, string $fragment): string => '/module?doc=' . rawurlencode($doc) . ($fragment !== '' ? '#' . $fragment : ''),
            static fn (string $file): string => '/module?download=' . rawurlencode($file),
            static fn (string $file): string => '/module?image=' . rawurlencode($file),
            static fn (string $file): string => '/module?video=' . rawurlencode($file),
        );
    }

    #[Test]
    public function headingsGetTheAnchorsGithubGivesThem(): void
    {
        $html = $this->render('Hardware/Wiring.md')['html'];

        self::assertStringContainsString('id="pcm5102a--tpa2012-analog-audio"', $html);
        self::assertStringContainsString('href="#pcm5102a--tpa2012-analog-audio"', $html);
    }

    #[Test]
    public function linksToOtherDocumentsStayInTheModule(): void
    {
        $html = $this->render('Hardware/Wiring.md')['html'];

        self::assertStringContainsString('href="/module?doc=Software%2FUsage.md#no-sound"', $html);
        self::assertStringContainsString('href="https://example.org/Usage.md"', $html);
        self::assertStringContainsString('href="../../secret.md"', $html);
    }

    #[Test]
    public function linksToOtherFilesHereAreDownloads(): void
    {
        $html = $this->render('Hardware/Wiring.md')['html'];

        self::assertStringContainsString('href="/module?download=Hardware%2Fpinout.json"', $html);
        self::assertStringContainsString('href="../deploy/install.sh"', $html);
    }

    #[Test]
    public function onlyLinksToTheWebOpenANewTab(): void
    {
        $html = $this->render('Hardware/Wiring.md')['html'];

        self::assertStringContainsString('<a rel="noopener noreferrer" target="_blank" href="https://example.org/Usage.md">', $html);
        self::assertSame(1, substr_count($html, 'target="_blank"'));
    }

    #[Test]
    public function aDocumentOffersTheFilesItLinks(): void
    {
        $renderer = new MarkdownRenderer(new DocumentationTree(__DIR__ . '/../Fixtures/Documentation'));

        self::assertTrue($renderer->offers('Hardware/Wiring.md', 'Hardware/pinout.json'));
        self::assertFalse($renderer->offers('Software/Usage.md', 'Hardware/pinout.json'));
        self::assertFalse($renderer->offers('Hardware/Wiring.md', 'Hardware/unlinked.json'));
        self::assertFalse($renderer->offers('../secret.md', 'Hardware/pinout.json'));
    }

    #[Test]
    public function imagesHereAreServedByTheModule(): void
    {
        $html = $this->render('README.md', 'Flavors')['html'];

        self::assertStringContainsString('<img src="/module?image=img%2Fphoto.png" alt="A photo" />', $html);
        self::assertStringContainsString('<a href="/module?image=img%2Fphoto.png">large</a>', $html);
        self::assertStringContainsString('src="https://example.org/a.png"', $html);
        self::assertStringContainsString('src="img/gone.png"', $html);
    }

    #[Test]
    public function aDocumentOffersTheImagesItShows(): void
    {
        $renderer = new MarkdownRenderer(new DocumentationTree(__DIR__ . '/../Fixtures/Flavors'));

        self::assertTrue($renderer->offers('README.md', 'img/photo.png'));
        self::assertFalse($renderer->offers('README.md', 'img/unused.png'));
        self::assertFalse($renderer->offers('Alerts.md', 'img/photo.png'));
    }

    #[Test]
    public function alertsAreCallouts(): void
    {
        $html = $this->render('Alerts.md', 'Flavors')['html'];

        self::assertStringContainsString('<div class="callout callout-info"><div class="callout-content"><div class="callout-title">Note</div><div class="callout-body"><p>Mind the <strong>gap</strong>.</p>', $html);
        self::assertStringContainsString('<div class="callout callout-warning"><div class="callout-content"><div class="callout-title">Hot <code>iron</code></div><div class="callout-body"><p>Let it cool.</p>', $html);
        self::assertStringContainsString('<div class="callout-title">Caution</div>', $html);
        self::assertStringContainsString("<blockquote>\n<p>[!OTHER]", $html);
        self::assertStringContainsString("<blockquote>\n<p>Just a quote.", $html);
    }

    #[Test]
    public function footnotesAreLinkedBothWays(): void
    {
        $html = $this->render('README.md', 'Flavors')['html'];

        self::assertStringContainsString('href="#fn:pins"', $html);
        self::assertStringContainsString('id="fn:pins"', $html);
        self::assertStringContainsString('href="#fnref:pins"', $html);
        self::assertStringContainsString('Counted from the corner.', $html);
    }

    #[Test]
    public function frontMatterIsTheTitleButNotShown(): void
    {
        $document = $this->render('README.md', 'Flavors');

        self::assertSame('From the front matter', $document['title']);
        self::assertStringNotContainsString('front matter', $document['html']);
        self::assertSame(['last'], array_column($document['headings'], 'id'));
    }

    #[Test]
    public function alertsAndFootnotesAreFoundByTheSearch(): void
    {
        $renderer = new MarkdownRenderer(new DocumentationTree(__DIR__ . '/../Fixtures/Flavors'));

        self::assertStringContainsString('Note Mind the gap. Hot iron Let it cool.', $renderer->sections('Alerts.md')[0]['text']);
        self::assertStringContainsString('Counted from the corner.', implode(' ', array_column($renderer->sections('README.md'), 'text')));
    }

    #[Test]
    public function vitepressContainersAreCallouts(): void
    {
        $html = $this->render('index.md', 'VitePress')['html'];

        self::assertStringContainsString('<div class="callout callout-success"><div class="callout-content"><div class="callout-title">Tip</div><div class="callout-body"><p>Turn it up.</p>', $html);
        self::assertStringContainsString('<div class="callout-title">Mind the volume</div><div class="callout-body"><p>Your <strong>ears</strong>.</p>', $html);
        self::assertStringContainsString('<div class="callout callout-danger"><div class="callout-content"><div class="callout-title">Danger</div>', $html);
        self::assertStringContainsString('<div class="callout callout-info"><div class="callout-content"><div class="callout-title">Info</div>', $html);
        self::assertStringNotContainsString(':::', $html);
    }

    #[Test]
    public function vitepressDetailsFold(): void
    {
        $html = $this->render('index.md', 'VitePress')['html'];

        self::assertStringContainsString('<details open><summary>Click to see the pins</summary><p>Pin 12 is SCLK.</p></details>', $html);
        self::assertStringContainsString('<details><summary>Details</summary><p>Folded away.</p></details>', $html);
    }

    #[Test]
    public function vitepressContainersNestWithLongerFences(): void
    {
        $html = $this->render('index.md', 'VitePress')['html'];
        $outer = strpos($html, '<div class="callout-title">Outer</div>');
        $inner = strpos($html, '<p>Inner warning.</p>');
        $after = strpos($html, '<p>Still outer.</p>');

        self::assertNotFalse($outer);
        self::assertGreaterThan($outer, $inner);
        self::assertGreaterThan($inner, $after);
    }

    #[Test]
    public function otherVitepressContainersShowTheirContent(): void
    {
        $html = $this->render('index.md', 'VitePress')['html'];

        self::assertStringContainsString('<code class="language-sh">sudo apt install boombox', $html);
        self::assertStringContainsString('<code class="language-ts">const a = 1;', $html);
        self::assertStringContainsString('<code class="language-js">console.log(1);', $html);
        self::assertStringContainsString('<p>Kept text.</p>', $html);
        self::assertStringNotContainsString('code-group', $html);
        self::assertStringNotContainsString('unknown-thing', $html);
        self::assertStringNotContainsString('[[toc]]', $html);
    }

    #[Test]
    public function vitepressLinksStayInTheModule(): void
    {
        $html = $this->render('index.md', 'VitePress')['html'];

        self::assertSame(3, substr_count($html, 'href="/module?doc=guide%2Fsetup.md"'));
        self::assertStringContainsString('href="/module?doc=guide%2Fsetup.md#first-start"', $html);
        self::assertStringContainsString('href="/module?doc=guide%2Findex.md"', $html);
        self::assertStringContainsString('href="/module?download=public%2Fdashboard.json"', $html);
        self::assertStringContainsString('href="//example.org/page"', $html);
    }

    #[Test]
    public function videosArePlayersThatLoadNothingBeforeAClick(): void
    {
        $html = $this->render('index.md', 'Videos')['html'];

        self::assertStringContainsString('<video src="/module?video=public%2Fvideos%2Fsetup.webm" poster="/module?image=public%2Fvideos%2Fsetup.jpg" controls playsinline preload="none" aria-label="Set &quot;it&quot; up"></video>', $html);
        self::assertStringContainsString('<video src="/module?video=public%2Fvideos%2Fplain.mp4" controls', $html);
        self::assertStringNotContainsString('autoplay', $html);
    }

    #[Test]
    public function aMissingVideoIsANote(): void
    {
        $html = $this->render('index.md', 'Videos')['html'];

        self::assertStringContainsString('<em>The video &quot;Gone&quot; is not available.</em>', $html);
        self::assertStringNotContainsString('gone.webm', $html);
    }

    #[Test]
    public function aDocumentOffersTheVideosItShowsWithTheirStillPictures(): void
    {
        $renderer = new MarkdownRenderer(new DocumentationTree(__DIR__ . '/../Fixtures/Videos'));

        self::assertTrue($renderer->offers('index.md', 'public/videos/setup.webm'));
        self::assertTrue($renderer->offers('index.md', 'public/videos/setup.jpg'));
        self::assertFalse($renderer->offers('other.md', 'public/videos/setup.webm'));
        self::assertFalse($renderer->offers('other.md', 'public/videos/setup.jpg'));
    }

    #[Test]
    public function vitepressImagesComeFromPublic(): void
    {
        $html = $this->render('index.md', 'VitePress')['html'];
        $renderer = new MarkdownRenderer(new DocumentationTree(__DIR__ . '/../Fixtures/VitePress'));

        self::assertStringContainsString('src="/module?image=public%2Fwiring.svg"', $html);
        self::assertStringContainsString('src="/module?image=public%2Fimg%2Fpin.png"', $html);
        self::assertStringContainsString('src="/nowhere.svg"', $html);
        self::assertTrue($renderer->offers('index.md', 'public/wiring.svg'));
    }

    #[Test]
    public function vitepressContainersAreFoundByTheSearch(): void
    {
        $renderer = new MarkdownRenderer(new DocumentationTree(__DIR__ . '/../Fixtures/VitePress'));
        $text = $renderer->sections('index.md')[0]['text'];

        foreach (['Mind the volume', 'Turn it up.', 'Click to see the pins', 'Pin 12 is SCLK.', 'Inner warning.', 'Kept text.'] as $expected) {
            self::assertStringContainsString($expected, $text);
        }
    }

    #[Test]
    public function rawHtmlIsEscaped(): void
    {
        $html = $this->render('Hardware/Wiring.md')['html'];

        self::assertStringNotContainsString('<script>', $html);
        self::assertStringContainsString('&lt;script&gt;', $html);
    }

    #[Test]
    public function aMermaidBlockIsADiagram(): void
    {
        $wiring = $this->render('Hardware/Wiring.md');

        self::assertTrue($wiring['diagrams']);
        self::assertStringContainsString('<code class="language-mermaid">', $wiring['html']);
        self::assertFalse($this->render('Software/Usage.md')['diagrams']);
    }

    #[Test]
    public function tablesTakeTheBackendsStyle(): void
    {
        self::assertStringContainsString('<table class="table table-striped table-hover">', $this->render('README.md')['html']);
    }

    #[Test]
    public function theTitleAndTheSectionsMakeTheContents(): void
    {
        $assembly = $this->render('Hardware/Assembly.md');

        self::assertSame('Assembly and first power-on', $assembly['title']);
        self::assertSame([
            ['level' => 2, 'text' => '1. Solder', 'id' => '1-solder'],
            ['level' => 3, 'text' => 'Check the gain', 'id' => 'check-the-gain'],
        ], $assembly['headings']);
    }

    #[Test]
    public function aDocumentsSectionsHaveTheirTextWithoutMarkupForTheSearch(): void
    {
        $sections = (new MarkdownRenderer(new DocumentationTree(__DIR__ . '/../Fixtures/Documentation')))->sections('Hardware/Wiring.md');

        self::assertSame(['Wiring', 'PCM5102A → TPA2012: analog audio'], array_column($sections, 'heading'));
        self::assertSame(['', 'pcm5102a--tpa2012-analog-audio'], array_column($sections, 'id'));
        self::assertSame('See the usage, above, outside, the web, a script and the pinout.', $sections[1]['text']);
        self::assertStringNotContainsString('flowchart', $sections[1]['text']);
        self::assertStringNotContainsString('alert', $sections[1]['text']);
    }
}
