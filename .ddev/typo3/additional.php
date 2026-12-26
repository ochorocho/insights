<?php

// Development only: copied to Build/config/system/ by .ddev/scripts/setup-typo3.sh.
// Any host: the browser tests open https://web, CI names the project itself.
$GLOBALS['TYPO3_CONF_VARS']['SYS']['trustedHostsPattern'] = '.*';

// The specs' documents; Build/ is the project root.
$GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['insights']['documentationPath'] = '../Tests/Playwright/Fixtures/Documentation';
