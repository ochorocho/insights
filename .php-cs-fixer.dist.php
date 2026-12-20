<?php

$config = \TYPO3\CodingStandards\CsFixerConfig::create();
$config->getFinder()->in([
    __DIR__ . '/Classes',
    __DIR__ . '/Configuration',
    __DIR__ . '/Tests',
]);
$config->addRules([
    'function_declaration' => [
        'closure_function_spacing' => 'one',
    ],
]);
return $config;
