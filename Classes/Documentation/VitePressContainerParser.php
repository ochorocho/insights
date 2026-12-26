<?php

declare(strict_types=1);

namespace Ochorocho\Insights\Documentation;

use League\CommonMark\Node\Block\AbstractBlock;
use League\CommonMark\Node\Block\Paragraph;
use League\CommonMark\Node\Inline\Text;
use League\CommonMark\Parser\Block\AbstractBlockContinueParser;
use League\CommonMark\Parser\Block\BlockContinue;
use League\CommonMark\Parser\Block\BlockContinueParserInterface;
use League\CommonMark\Parser\Cursor;
use League\CommonMark\Util\RegexHelper;

/**
 * A VitePress container from "::: name title" to a line of at least as many
 * colons. A longer fence lets a container hold another.
 */
final class VitePressContainerParser extends AbstractBlockContinueParser
{
    public function __construct(
        private readonly AbstractBlock $block,
        private readonly int $fence,
        private readonly ?string $title,
    ) {}

    public function getBlock(): AbstractBlock
    {
        return $this->block;
    }

    public function isContainer(): bool
    {
        return true;
    }

    public function canContain(AbstractBlock $childBlock): bool
    {
        return true;
    }

    public function tryContinue(Cursor $cursor, BlockContinueParserInterface $activeBlockParser): BlockContinue
    {
        if (!$cursor->isIndented() && $cursor->getNextNonSpaceCharacter() === ':') {
            $match = RegexHelper::matchFirst('/^:{3,}(?=[ \t]*$)/', $cursor->getLine(), $cursor->getNextNonSpacePosition());
            if ($match !== null && strlen($match[0]) >= $this->fence) {
                return BlockContinue::finished();
            }
        }

        return BlockContinue::at($cursor);
    }

    /** The title, plain text, becomes the first child, as with GitHub's alerts. */
    public function closeBlock(): void
    {
        if ($this->title !== null) {
            $title = new Paragraph();
            $title->appendChild(new Text($this->title));
            $this->block->prependChild($title);
        }
    }
}
