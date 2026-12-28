<?php

declare(strict_types=1);

namespace Ochorocho\Insights\Tests\Unit\Documentation;

use Ochorocho\Insights\Documentation\DocumentationTree;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Core\ApplicationContext;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Utility\GeneralUtility;

final class DocumentationTreeTest extends TestCase
{
    /** A folder a test made, removed after it */
    private ?string $temporary = null;

    protected function setUp(): void
    {
        $this->project('/nowhere');
    }

    protected function tearDown(): void
    {
        if ($this->temporary !== null) {
            GeneralUtility::rmdir($this->temporary, true);
        }
    }

    private function project(string $path): void
    {
        Environment::initialize(new ApplicationContext('Testing'), true, true, $path, $path . '/public', $path . '/var', $path . '/config', $path . '/typo3', 'UNIX');
    }

    /** A folder with a document and a download, next to files that are neither. */
    private function temporaryFolder(): string
    {
        $this->temporary = sys_get_temp_dir() . '/insights-' . bin2hex(random_bytes(6));
        mkdir($this->temporary . '/docs/.private', 0777, true);
        file_put_contents($this->temporary . '/secret.php', "<?php // secret\n");
        file_put_contents($this->temporary . '/auth.json', '{}');
        file_put_contents($this->temporary . '/docs/README.md', "# Readme\n");
        file_put_contents($this->temporary . '/docs/data.json', '{}');
        file_put_contents($this->temporary . '/docs/.hidden.json', '{}');
        file_put_contents($this->temporary . '/docs/.private/data.json', '{}');

        return $this->temporary . '/docs';
    }

    private function tree(): DocumentationTree
    {
        return new DocumentationTree(__DIR__ . '/../Fixtures/Documentation');
    }

    #[Test]
    public function theReadmeComesFirstThenTheDocumentsInTheOrderItLinksThem(): void
    {
        self::assertSame(
            ['README.md', 'Hardware/Wiring.md', 'Software/Usage.md', 'Hardware/Assembly.md', 'Software/Zebra.md'],
            array_column($this->tree()->documents(), 'path'),
        );
    }

    #[Test]
    public function aDocumentIsTitledByItsFirstHeadingOrElseByItsName(): void
    {
        $titles = array_column($this->tree()->documents(), 'title', 'path');

        self::assertSame('Assembly and first power-on', $titles['Hardware/Assembly.md']);
        self::assertSame('Zebra', $titles['Software/Zebra.md']);
    }

    #[Test]
    public function theFoldersAreSections(): void
    {
        $sections = $this->tree()->sections();

        self::assertSame(['', 'Hardware', 'Software'], array_column($sections, 'title'));
        self::assertSame(['Hardware/Wiring.md', 'Hardware/Assembly.md'], array_column($sections[1]['documents'], 'path'));
    }

    /** @return iterable<string, array{string}> */
    public static function noDocuments(): iterable
    {
        yield 'outside' => ['../secret.md'];
        yield 'absolute' => ['/etc/passwd'];
        yield 'not Markdown' => ['Hardware'];
        yield 'missing' => ['Hardware/Nothing.md'];
    }

    #[Test]
    #[DataProvider('noDocuments')]
    public function onlyItsOwnDocumentsAreRead(string $path): void
    {
        self::assertNull($this->tree()->find($path));
        $this->expectException(\InvalidArgumentException::class);
        $this->tree()->read($path);
    }

    /** @return iterable<string, array{string, array{path: string, fragment: string}|null}> */
    public static function links(): iterable
    {
        yield 'sibling folder with a section' => ['../Software/Usage.md#no-sound', ['path' => 'Software/Usage.md', 'fragment' => 'no-sound']];
        yield 'same folder' => ['Assembly.md', ['path' => 'Hardware/Assembly.md', 'fragment' => '']];
        yield 'up to the index' => ['../README.md', ['path' => 'README.md', 'fragment' => '']];
        yield 'a section here' => ['#pcm5102a--tpa2012-analog-audio', null];
        yield 'outside' => ['../../secret.md', null];
        yield 'the web' => ['https://example.org/Usage.md', null];
        yield 'another file' => ['../deploy/install.sh', null];
    }

    /** @param array{path: string, fragment: string}|null $expected */
    #[Test]
    #[DataProvider('links')]
    public function aLinkLeadsToAnotherDocumentOrNowhere(string $href, ?array $expected): void
    {
        self::assertSame($expected, $this->tree()->resolveLink('Hardware/Wiring.md', $href));
    }

    /** @return iterable<string, array{string, ?string}> */
    public static function fileLinks(): iterable
    {
        yield 'a file beside it' => ['pinout.json', 'Hardware/pinout.json'];
        yield 'the same, from above' => ['../Hardware/pinout.json', 'Hardware/pinout.json'];
        yield 'a document' => ['Assembly.md', null];
        yield 'missing' => ['../deploy/install.sh', null];
        yield 'outside' => ['../../secret.md', null];
        yield 'the web' => ['https://example.org/pinout.json', null];
        yield 'a null byte' => ['pinout%00.json', null];
    }

    #[Test]
    #[DataProvider('fileLinks')]
    public function aLinkToAFileHereIsADownload(string $href, ?string $expected): void
    {
        self::assertSame($expected, $this->tree()->resolveDownload('Hardware/Wiring.md', $href));
    }

    /** @return iterable<string, array{string}> */
    public static function noDownloads(): iterable
    {
        yield 'outside' => ['../secret.md'];
        yield 'absolute' => ['/etc/passwd'];
        yield 'a document' => ['README.md'];
        yield 'a folder' => ['Hardware'];
        yield 'missing' => ['Hardware/nothing.json'];
        yield 'a null byte' => ["Hardware/pinout\0.json"];
    }

    #[Test]
    #[DataProvider('noDownloads')]
    public function onlyItsOwnFilesAreDownloads(string $path): void
    {
        self::assertNull($this->tree()->download($path));
    }

    #[Test]
    public function aDownloadIsTheFileItNames(): void
    {
        self::assertSame("{\"pins\": [12, 35]}\n", file_get_contents((string)$this->tree()->download('Hardware/pinout.json')));
    }

    /** @return iterable<string, array{string, string}> */
    public static function folders(): iterable
    {
        $fixtures = dirname(__DIR__) . '/Fixtures';
        yield 'below the project' => ['Documentation', $fixtures];
        yield 'with slashes around' => [' Documentation/ ', $fixtures];
        yield 'deeper' => ['Fixtures/Documentation', dirname($fixtures)];
        yield 'beside the project' => ['../Fixtures/Documentation', __DIR__];
        yield 'absolute' => [$fixtures . '/Documentation', '/nowhere'];
        yield 'empty is the default' => ['', $fixtures];
    }

    #[Test]
    #[DataProvider('folders')]
    public function theFolderIsRelativeToTheProjectOrAbsolute(string $folder, string $project): void
    {
        $this->project($project);

        self::assertSame('Hardware/Wiring.md', (new DocumentationTree($folder))->find('Hardware/Wiring.md'));
    }

    #[Test]
    public function frontMatterGivesATitleAndIsNotPartOfTheText(): void
    {
        $tree = new DocumentationTree(__DIR__ . '/../Fixtures/Flavors');

        self::assertSame('From the front matter', $tree->title('README.md'));
        self::assertStringStartsWith('![A photo]', ltrim($tree->read('README.md')));
        self::assertSame('Heading wins', $tree->title('Windows.md'));
        self::assertSame("# Heading wins\r\n", $tree->read('Windows.md'));
        self::assertStringContainsString('A line, not front matter', $tree->read('Ruled.md'));
    }

    /** @return iterable<string, array{string, list<array{path: string, title: string, fragment: string}>}> */
    public static function modules(): iterable
    {
        $usage = ['path' => 'Usage.md', 'title' => 'Usage'];

        yield 'one module' => ['modules: web_layout', [[...$usage, 'fragment' => '']]];
        yield 'a list' => ["modules:\n  - records\n  - web_layout", [[...$usage, 'fragment' => '']]];
        yield 'a section' => ["modules:\n  - web_layout#columns", [[...$usage, 'fragment' => 'columns']]];
        yield 'named twice, the first counts' => ['modules: [web_layout#columns, web_layout#rows]', [[...$usage, 'fragment' => 'columns']]];
        yield 'another module' => ['modules: records', []];
        yield 'only a section' => ["modules: '#columns'", []];
        yield 'no text' => ['modules: [1, {web_layout: columns}, null]', []];
        yield 'nothing' => ['modules:', []];
        yield 'not given' => ['title: Usage', []];
    }

    /** @param list<array{path: string, title: string, fragment: string}> $expected */
    #[Test]
    #[DataProvider('modules')]
    public function frontMatterNamesTheModulesADocumentIsFor(string $matter, array $expected): void
    {
        $folder = $this->temporaryFolder();
        file_put_contents($folder . '/Usage.md', "---\n" . $matter . "\n---\n# Usage\n");

        self::assertSame($expected, (new DocumentationTree($folder))->documentsForModule('web_layout'));
    }

    #[Test]
    public function severalDocumentsForAModuleKeepTheDocumentsOrder(): void
    {
        $folder = $this->temporaryFolder();
        file_put_contents($folder . '/README.md', "[Second](B.md) [First](A.md)\n");
        file_put_contents($folder . '/A.md', "---\nmodules: web_layout\n---\n");
        file_put_contents($folder . '/B.md', "---\nmodules: web_layout\n---\n");

        self::assertSame(['B.md', 'A.md'], array_column((new DocumentationTree($folder))->documentsForModule('web_layout'), 'path'));
    }

    /** @return iterable<string, array{string, bool}> */
    public static function images(): iterable
    {
        yield 'an image' => ['img/photo.png', true];
        yield 'hidden' => ['img/.hidden.png', false];
        yield 'a document' => ['README.md', false];
        yield 'missing' => ['img/gone.png', false];
        yield 'outside' => ['../secret.md', false];
        yield 'a null byte' => ["img/photo\0.png", false];
    }

    #[Test]
    #[DataProvider('images')]
    public function onlyItsOwnImagesAreImages(string $path, bool $expected): void
    {
        $image = (new DocumentationTree(__DIR__ . '/../Fixtures/Flavors'))->image($path);

        self::assertSame($expected ? 'image/png' : null, $image['type'] ?? null);
        self::assertNull((new DocumentationTree(__DIR__ . '/../Fixtures/Flavors'))->download($path));
    }

    /** @return iterable<string, array{string}> */
    public static function refusedFolders(): iterable
    {
        yield 'the project' => ['.'];
        yield 'the project, the long way' => ['docs/..'];
        yield 'above it' => ['..'];
        yield 'the whole disk' => ['/.'];
    }

    #[Test]
    #[DataProvider('refusedFolders')]
    public function theProjectItselfIsNeverTheFolder(string $folder): void
    {
        $this->temporaryFolder();
        $this->project((string)$this->temporary);
        file_put_contents($this->temporary . '/README.md', "# Project\n");
        $tree = new DocumentationTree($folder);

        self::assertSame([], $tree->documents());
        self::assertNull($tree->download('auth.json'));
    }

    #[Test]
    public function aFolderNamedLikeTheProjectsBeginningIsFine(): void
    {
        $folder = $this->temporaryFolder();
        mkdir($folder . '-project');
        $this->project($folder . '-project');

        self::assertSame('README.md', (new DocumentationTree($folder))->first());
    }

    #[Test]
    public function aSymlinkLeadsNowhereOutsideTheFolder(): void
    {
        $folder = $this->temporaryFolder();
        symlink($this->temporary . '/secret.php', $folder . '/Leak.md');
        symlink($this->temporary . '/auth.json', $folder . '/leak.json');
        symlink($folder . '/README.md', $folder . '/Same.md');
        $tree = new DocumentationTree($folder);

        self::assertSame(['README.md', 'Same.md'], array_column($tree->documents(), 'path'));
        self::assertSame('Leak', $tree->title('Leak.md'));
        self::assertNull($tree->download('leak.json'));
    }

    #[Test]
    public function hiddenFilesAreNoDownloads(): void
    {
        $folder = $this->temporaryFolder();
        symlink($folder . '/.hidden.json', $folder . '/shown.json');
        $tree = new DocumentationTree($folder);

        self::assertNotNull($tree->download('data.json'));
        self::assertNull($tree->download('.hidden.json'));
        self::assertNull($tree->download('.private/data.json'));
        self::assertNull($tree->download('shown.json'));
    }

    /** Documents and files in node_modules/ and Archive/, at the top and further down */
    private function folderWithDependencies(): string
    {
        $folder = $this->temporaryFolder();
        foreach (['node_modules/pkg', 'Guide/node_modules/pkg', 'Archive/2019', 'Guide/Archive'] as $sub) {
            mkdir($folder . '/' . $sub, 0777, true);
            file_put_contents($folder . '/' . $sub . '/README.md', "# Inside\n");
            file_put_contents($folder . '/' . $sub . '/data.json', '{}');
            file_put_contents($folder . '/' . $sub . '/logo.png', 'png');
        }

        return $folder;
    }

    #[Test]
    public function nodeModulesAreLeftOutByDefault(): void
    {
        $tree = new DocumentationTree($this->folderWithDependencies());

        self::assertSame(
            ['README.md', 'Archive/2019/README.md', 'Guide/Archive/README.md'],
            array_column($tree->documents(), 'path'),
        );
    }

    /** @return iterable<string, array{string, list<string>}> */
    public static function excludedFolders(): iterable
    {
        yield 'a name, at any depth' => ['Archive', ['README.md', 'node_modules/pkg/README.md', 'Guide/node_modules/pkg/README.md']];
        yield 'a path, only there' => ['Archive/2019', ['README.md', 'node_modules/pkg/README.md', 'Guide/Archive/README.md', 'Guide/node_modules/pkg/README.md']];
        yield 'several, with spaces and slashes' => [' node_modules , /Archive/ ', ['README.md']];
        yield 'none' => ['', ['README.md', 'node_modules/pkg/README.md', 'Archive/2019/README.md', 'Guide/Archive/README.md', 'Guide/node_modules/pkg/README.md']];
    }

    /** @param list<string> $expected */
    #[Test]
    #[DataProvider('excludedFolders')]
    public function excludedFoldersAreLeftOut(string $excluded, array $expected): void
    {
        $tree = new DocumentationTree($this->folderWithDependencies(), $excluded);

        self::assertEqualsCanonicalizing($expected, array_column($tree->documents(), 'path'));
    }

    #[Test]
    public function nothingInAnExcludedFolderIsRead(): void
    {
        $folder = $this->folderWithDependencies();
        symlink($folder . '/node_modules/pkg/README.md', $folder . '/Linked.md');
        $tree = new DocumentationTree($folder);

        self::assertNull($tree->find('node_modules/pkg/README.md'));
        self::assertNull($tree->find('Linked.md'));
        self::assertNull($tree->download('Guide/node_modules/pkg/data.json'));
        self::assertNull($tree->image('node_modules/pkg/logo.png'));
        self::assertNotNull($tree->download('Archive/2019/data.json'));
    }

    #[Test]
    public function aVitepressFolderStartsWithItsIndexOrderedByItsLinksAndLeavesOutDotFolders(): void
    {
        $tree = new DocumentationTree(__DIR__ . '/../Fixtures/VitePress');

        // The index links "/guide/setup" before "/guide/"
        self::assertSame(['index.md', 'guide/setup.md', 'guide/index.md'], array_column($tree->documents(), 'path'));
    }

    /** @return iterable<string, array{string, string, array{path: string, fragment: string}|null}> */
    public static function vitepressLinks(): iterable
    {
        yield 'from the root' => ['index.md', '/guide/setup', ['path' => 'guide/setup.md', 'fragment' => '']];
        yield 'as HTML' => ['index.md', '/guide/setup.html#first-start', ['path' => 'guide/setup.md', 'fragment' => 'first-start']];
        yield 'without .md' => ['guide/index.md', 'setup', ['path' => 'guide/setup.md', 'fragment' => '']];
        yield 'a folder' => ['index.md', '/guide/', ['path' => 'guide/index.md', 'fragment' => '']];
        yield 'the root folder' => ['guide/index.md', '../', ['path' => 'index.md', 'fragment' => '']];
        yield 'no document' => ['index.md', '/guide/missing', null];
        yield 'another site' => ['index.md', '//example.org/guide/setup', null];
    }

    /** @param array{path: string, fragment: string}|null $expected */
    #[Test]
    #[DataProvider('vitepressLinks')]
    public function vitepressLinksLeadToDocuments(string $from, string $href, ?array $expected): void
    {
        self::assertSame($expected, (new DocumentationTree(__DIR__ . '/../Fixtures/VitePress'))->resolveLink($from, $href));
    }

    #[Test]
    public function aRootAddressOfAFileIsInPublic(): void
    {
        $tree = new DocumentationTree(__DIR__ . '/../Fixtures/VitePress');

        self::assertSame('public/wiring.svg', $tree->resolveImage('guide/setup.md', '/wiring.svg'));
        self::assertSame('public/dashboard.json', $tree->resolveDownload('index.md', '/dashboard.json'));
        self::assertNull($tree->resolveImage('index.md', '/public/wiring.svg'));
        self::assertNull($tree->resolveImage('index.md', '//example.org/wiring.svg'));
    }

    /** A README and a guide in a folder, which link the same documents in another order. */
    private function folderWithAGuide(): string
    {
        $folder = $this->temporaryFolder();
        mkdir($folder . '/guide');
        file_put_contents($folder . '/README.md', "# Readme\n\n[A](a.md) [B](b.md)\n");
        file_put_contents($folder . '/a.md', "# A\n");
        file_put_contents($folder . '/b.md', "# B\n");
        file_put_contents($folder . '/guide/start.md', "# Start\n\n[B](../b.md) [A](../a.md)\n");

        return $folder;
    }

    #[Test]
    public function theEntryDocumentComesFirstThenTheDocumentsInTheOrderItLinksThem(): void
    {
        $tree = new DocumentationTree($this->folderWithAGuide(), DocumentationTree::DEFAULT_EXCLUDED, 'guide/start.md');

        self::assertSame(['guide/start.md', 'b.md', 'a.md', 'README.md'], array_column($tree->documents(), 'path'));
    }

    #[Test]
    public function theEntryDocumentMayStartWithASlash(): void
    {
        $tree = new DocumentationTree($this->folderWithAGuide(), DocumentationTree::DEFAULT_EXCLUDED, ' /guide/start.md ');

        self::assertSame('guide/start.md', $tree->first());
    }

    /** @return iterable<string, array{string}> */
    public static function entriesThatAreNoDocument(): iterable
    {
        yield 'empty' => [''];
        yield 'missing' => ['missing.md'];
        yield 'not Markdown' => ['data.json'];
        yield 'outside the folder' => ['../secret.php'];
    }

    #[Test]
    #[DataProvider('entriesThatAreNoDocument')]
    public function withoutAnEntryDocumentTheReadmeComesFirst(string $entry): void
    {
        $tree = new DocumentationTree($this->folderWithAGuide(), DocumentationTree::DEFAULT_EXCLUDED, $entry);

        self::assertSame(['README.md', 'a.md', 'b.md', 'guide/start.md'], array_column($tree->documents(), 'path'));
    }

    #[Test]
    public function withoutTheFolderThereAreNoDocuments(): void
    {
        $tree = new DocumentationTree(__DIR__ . '/missing');

        self::assertSame([], $tree->documents());
        self::assertNull($tree->first());
    }
}
