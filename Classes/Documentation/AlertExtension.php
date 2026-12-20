<?php

declare(strict_types=1);

namespace Ochorocho\Insights\Documentation;

use League\CommonMark\Environment\EnvironmentBuilderInterface;
use League\CommonMark\Event\DocumentParsedEvent;
use League\CommonMark\Extension\CommonMark\Node\Block\BlockQuote;
use League\CommonMark\Extension\ExtensionInterface;
use League\CommonMark\Node\Block\Paragraph;
use League\CommonMark\Node\Inline\Newline;
use League\CommonMark\Node\Inline\Text;
use League\CommonMark\Node\Node;
use League\CommonMark\Renderer\ChildNodeRendererInterface;
use League\CommonMark\Renderer\NodeRendererInterface;

/**
 * Quotes that begin with "[!NOTE]" and the like, as GitHub and GitLab have
 * them, as the backend's callouts. A title after the marker is GitLab's.
 */
final readonly class AlertExtension implements ExtensionInterface, NodeRendererInterface
{
    /** The backend's severity for each alert */
    private const SEVERITIES = [
        'note' => 'info',
        'tip' => 'success',
        'important' => 'notice',
        'warning' => 'warning',
        'caution' => 'danger',
    ];

    public function register(EnvironmentBuilderInterface $environment): void
    {
        $environment->addEventListener(DocumentParsedEvent::class, $this->findAlerts(...));
        $environment->addRenderer(Alert::class, $this);
    }

    public function render(Node $node, ChildNodeRendererInterface $childRenderer): string
    {
        if (!$node instanceof Alert) {
            throw new \InvalidArgumentException('Only alerts are rendered here, not ' . $node::class, 1797778801);
        }
        $blocks = [...$node->children()];
        $title = array_shift($blocks);

        return '<div class="callout callout-' . $node->severity . '"><div class="callout-content">'
            . '<div class="callout-title">' . $childRenderer->renderNodes($title?->children() ?? []) . '</div>'
            . '<div class="callout-body">' . $childRenderer->renderNodes($blocks) . '</div>'
            . '</div></div>';
    }

    private function findAlerts(DocumentParsedEvent $event): void
    {
        // Collected first: the tree changes below.
        $quotes = [];
        foreach ($event->getDocument()->iterator() as $node) {
            if ($node instanceof BlockQuote) {
                $quotes[] = $node;
            }
        }
        foreach ($quotes as $quote) {
            $this->convert($quote);
        }
    }

    private function convert(BlockQuote $quote): void
    {
        $paragraph = $quote->firstChild();
        $marker = $paragraph?->firstChild();
        if (!$paragraph instanceof Paragraph || !$marker instanceof Text
            || preg_match('/^\[!(' . implode('|', array_keys(self::SEVERITIES)) . ')\]\h*/i', $marker->getLiteral(), $match) !== 1
        ) {
            return;
        }
        $type = strtolower($match[1]);
        $marker->setLiteral(substr($marker->getLiteral(), strlen($match[0])));

        // The marker's line is the title, the next one begins the text.
        $title = new Paragraph();
        foreach ([...$paragraph->children()] as $node) {
            if ($node instanceof Newline) {
                $node->detach();
                break;
            }
            $title->appendChild($node);
        }
        if ($marker->getLiteral() === '' && $marker->next() === null) {
            $marker->setLiteral(ucfirst($type));
        }
        if (!$paragraph->hasChildren()) {
            $paragraph->detach();
        }

        $alert = new Alert(self::SEVERITIES[$type]);
        $quote->replaceWith($alert);
        $alert->replaceChildren([$title, ...$quote->children()]);
    }
}
