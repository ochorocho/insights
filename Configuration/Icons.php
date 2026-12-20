<?php

use TYPO3\CMS\Core\Imaging\IconProvider\SvgIconProvider;

// Drawn like the core's module icons: currentColor and --icon-color-accent.
return [
    'boombox-module-insights' => [
        'provider' => SvgIconProvider::class,
        'source' => 'EXT:insights/Resources/Public/Icons/module-insights.svg',
    ],
];
