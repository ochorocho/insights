<?php

declare(strict_types=1);

namespace Ochorocho\Insights\Documentation;

use League\CommonMark\Extension\CommonMark\Node\Inline\Image;
use League\CommonMark\Node\Node;
use League\CommonMark\Node\StringContainerHelper;
use League\CommonMark\Renderer\ChildNodeRendererInterface;
use League\CommonMark\Renderer\NodeRendererInterface;
use League\CommonMark\Util\HtmlElement;

/**
 * An image that MarkdownRenderer found to be a video, as a player: it never
 * plays by itself and loads nothing but its still picture before a click. A
 * video that is not there is a note. Other images are left to CommonMark.
 */
final readonly class VideoRenderer implements NodeRendererInterface
{
    /** The node's data: the still picture's address ('' for none), or MISSING */
    public const POSTER = 'poster';
    public const MISSING = 'missing';

    public function render(Node $node, ChildNodeRendererInterface $childRenderer): ?HtmlElement
    {
        if (!$node instanceof Image) {
            return null;
        }
        $title = StringContainerHelper::getChildText($node);
        if ($node->data->has(self::MISSING)) {
            return new HtmlElement('em', [], htmlspecialchars(sprintf('The video "%s" is not available.', $title)));
        }
        if (!$node->data->has(self::POSTER)) {
            return null;
        }
        $poster = $node->data->get(self::POSTER);

        return new HtmlElement('video', [
            'src' => $node->getUrl(),
            ...(is_string($poster) && $poster !== '' ? ['poster' => $poster] : []),
            'controls' => true,
            'playsinline' => true,
            'preload' => 'none',
            'aria-label' => $title,
        ], '');
    }
}
