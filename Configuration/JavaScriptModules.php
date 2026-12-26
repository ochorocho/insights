<?php

// The prebuilt assets in Resources/Public/Dist (npm run build)
return [
    'dependencies' => ['backend'],
    'imports' => [
        '@ochorocho/insights/' => 'EXT:insights/Resources/Public/Dist/',
    ],
];
