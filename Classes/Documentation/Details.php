<?php

declare(strict_types=1);

namespace Ochorocho\Insights\Documentation;

use League\CommonMark\Node\Block\AbstractBlock;

/** VitePress' "::: details": folded text; its first child is its summary. */
final class Details extends AbstractBlock
{
    public function __construct(public readonly bool $open)
    {
        parent::__construct();
    }
}
