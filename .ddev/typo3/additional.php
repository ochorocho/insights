<?php

// Development only: copied to Build/config/system/ by .ddev/scripts/setup-typo3.sh.
// Any host: the browser tests open https://web, CI names the project itself.
$GLOBALS['TYPO3_CONF_VARS']['SYS']['trustedHostsPattern'] = '.*';

// Built assets, not the dev server that "auto" expects in Development context.
$GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['vite_asset_collector']['useDevServer'] = '0';

// The specs' documents; Build/ is the project root.
$GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['insights']['documentationPath'] = '../Tests/Playwright/Fixtures/Documentation';
