<?php

declare(strict_types=1);

use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;

defined('TYPO3') or die();

// For websites that take their TypoScript from a template record instead of
// site sets: the same TypoScript as the site set "Utkiek badge".
ExtensionManagementUtility::addStaticFile('utkiek', 'Configuration/TypoScript/', 'Utkiek badge');
