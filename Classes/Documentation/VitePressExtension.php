<?php

declare(strict_types=1);

namespace Ochorocho\Insights\Documentation;

use League\CommonMark\Environment\EnvironmentBuilderInterface;
use League\CommonMark\Event\DocumentParsedEvent;
use League\CommonMark\Extension\CommonMark\Node\Block\FencedCode;
use League\CommonMark\Extension\ExtensionInterface;
use League\CommonMark\Node\Block\Paragraph;
use League\CommonMark\Node\Node;
use League\CommonMark\Node\StringContainerHelper;
use League\CommonMark\Parser\Block\BlockStart;
use League\CommonMark\Parser\Block\BlockStartParserInterface;
use League\CommonMark\Parser\Cursor;
use League\CommonMark\Parser\MarkdownParserStateInterface;
use League\CommonMark\Renderer\ChildNodeRendererInterface;
use League\CommonMark\Renderer\NodeRendererInterface;

/**
 * What VitePress adds to Markdown: containers ("::: tip" as the backend's
 * callouts, "::: details" folded, others such as "::: code-group" as their
 * content), the extras after a code fence's language ("ts{1,3} [a.ts]",
 * ":line-numbers") and "[[toc]]", which the module shows beside the text.
 */
final readonly class VitePressExtension implements ExtensionInterface, BlockStartParserInterface, NodeRendererInterface
{
    /** The backend's severity for each callout, as for GitHub's alerts */
    private const SEVERITIES = [
        'info' => 'info',
        'tip' => 'success',
        'warning' => 'warning',
        'danger' => 'danger',
    ];

    public function register(EnvironmentBuilderInterface $environment): void
    {
        $environment->addBlockStartParser($this, 80);
        $environment->addEventListener(DocumentParsedEvent::class, $this->tidy(...));
        $environment->addRenderer(Details::class, $this);
    }

    public function tryStart(Cursor $cursor, MarkdownParserStateInterface $parserState): ?BlockStart
    {
        if ($cursor->isIndented() || $cursor->getNextNonSpaceCharacter() !== ':') {
            return BlockStart::none();
        }
        $line = $cursor->getRemainder();
        if (preg_match('/^[ \t]*(:{3,})[ \t]*([\w-]+)[ \t]*(.*?)[ \t]*$/', $line, $match) !== 1) {
            return BlockStart::none();
        }
        [, $fence, $name, $title] = $match;
        $name = strtolower($name);
        $cursor->advanceToEnd();

        if (isset(self::SEVERITIES[$name])) {
            $parser = new VitePressContainerParser(new Alert(self::SEVERITIES[$name]), strlen($fence), $title !== '' ? $title : ucfirst($name));
        } elseif ($name === 'details') {
            $open = preg_match('/[ \t]*\{open\}$/', $title, $attribute) === 1;
            $title = $open ? substr($title, 0, -strlen($attribute[0])) : $title;
            $parser = new VitePressContainerParser(new Details($open), strlen($fence), $title !== '' ? $title : 'Details');
        } else {
            $parser = new VitePressContainerParser(new Group(), strlen($fence), null);
        }

        return BlockStart::of($parser)->at($cursor);
    }

    public function render(Node $node, ChildNodeRendererInterface $childRenderer): string
    {
        if (!$node instanceof Details) {
            throw new \InvalidArgumentException('Only details are rendered here, not ' . $node::class, 1797778802);
        }
        $blocks = [...$node->children()];
        $summary = array_shift($blocks);

        return '<details' . ($node->open ? ' open' : '') . '><summary>' . $childRenderer->renderNodes($summary?->children() ?? []) . '</summary>'
            . $childRenderer->renderNodes($blocks) . '</details>';
    }

    private function tidy(DocumentParsedEvent $event): void
    {
        // Collected first: the tree changes below.
        $nodes = [];
        foreach ($event->getDocument()->iterator() as $node) {
            if ($node instanceof Group || $node instanceof FencedCode || $node instanceof Paragraph) {
                $nodes[] = $node;
            }
        }
        foreach ($nodes as $node) {
            if ($node instanceof Group) {
                foreach ([...$node->children()] as $child) {
                    $node->insertBefore($child);
                }
                $node->detach();
            } elseif ($node instanceof FencedCode) {
                // "ts{1,3} [config.ts]" and "js:line-numbers" are TypeScript and JavaScript
                if (preg_match('/^[^\s{\[:]+/', $node->getInfo() ?? '', $language) === 1) {
                    $node->setInfo($language[0]);
                }
            } elseif (in_array(strtolower(trim(StringContainerHelper::getChildText($node))), ['[[toc]]', '[[_toc_]]'], true)) {
                // GitLab's "[[_TOC_]]" as well
                $node->detach();
            }
        }
    }
}
