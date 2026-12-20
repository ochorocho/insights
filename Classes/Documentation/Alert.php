<?php

declare(strict_types=1);

namespace Ochorocho\Insights\Documentation;

use League\CommonMark\Node\Block\AbstractBlock;

/** An alert; its first child is its title, the others are its text. */
final class Alert extends AbstractBlock
{
    public function __construct(public readonly string $severity)
    {
        parent::__construct();
    }
}
