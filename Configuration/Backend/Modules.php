<?php

use Ochorocho\Insights\Controller\InsightsController;

/**
 * The project's documentation, under EXT:boombox's group. Identifier and
 * path stay what they were in EXT:boombox: bookmarks and module state.
 */
return [
    'boombox_insights' => [
        'parent' => 'boombox',
        'access' => 'user',
        'path' => '/module/boombox/insights',
        'iconIdentifier' => 'boombox-module-insights',
        'labels' => 'insights.modules.insights',
        'routes' => [
            '_default' => [
                'target' => InsightsController::class . '::handleRequest',
            ],
        ],
    ],
];
