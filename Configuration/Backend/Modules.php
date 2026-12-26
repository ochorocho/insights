<?php

use Ochorocho\Insights\Controller\InsightsController;

/**
 * The project's documentation, last in the Content group. README.md tells how
 * to move it.
 */
return [
    'ochorocho_insights' => [
        'parent' => 'content',
        'position' => ['bottom'],
        // No page tree: the documents have their own navigation
        'inheritNavigationComponentFromMainModule' => false,
        'access' => 'user',
        'path' => '/module/content/insights',
        'iconIdentifier' => 'ochorocho-insights-module',
        'labels' => 'insights.modules.insights',
        'routes' => [
            '_default' => [
                'target' => InsightsController::class . '::handleRequest',
            ],
        ],
    ],
];
