<?php

declare(strict_types=1);

namespace Ochorocho\Insights\Documentation;

use League\CommonMark\Node\Block\AbstractBlock;

/** A VitePress container other than a callout or details, such as "code-group": only its content is shown. */
final class Group extends AbstractBlock {}
