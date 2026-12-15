<?php

declare(strict_types=1);

use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;

defined('TYPO3') or die();

// Content element "Utkiek Badge". Its output needs the site set
// "Utkiek badge" (Configuration/Sets/Badge).
(static function (): void {
    $labels = 'LLL:EXT:utkiek/Resources/Private/Language/locallang.xlf:';

    ExtensionManagementUtility::addTCAcolumns('tt_content', [
        'tx_utkiek_align' => [
            'exclude' => true,
            'label' => $labels . 'ce_align',
            'config' => [
                'type' => 'select',
                'renderType' => 'selectSingle',
                'items' => [
                    ['label' => $labels . 'ce_align_none', 'value' => ''],
                    ['label' => $labels . 'ce_align_left', 'value' => 'left'],
                    ['label' => $labels . 'ce_align_center', 'value' => 'center'],
                    ['label' => $labels . 'ce_align_right', 'value' => 'right'],
                ],
                'default' => '',
            ],
        ],
    ]);

    ExtensionManagementUtility::addTcaSelectItem(
        'tt_content',
        'CType',
        [
            'label' => $labels . 'ce_title',
            'description' => $labels . 'ce_description',
            'value' => 'utkiek_badge',
            'icon' => 'utkiek-extension',
            'group' => 'special',
        ]
    );

    $GLOBALS['TCA']['tt_content']['ctrl']['typeicon_classes']['utkiek_badge'] = 'utkiek-extension';
    $GLOBALS['TCA']['tt_content']['types']['utkiek_badge'] = [
        'showitem' => '
            --div--;LLL:EXT:core/Resources/Private/Language/Form/locallang_tabs.xlf:general,
                --palette--;;general,
                tx_utkiek_align,
            --div--;LLL:EXT:core/Resources/Private/Language/Form/locallang_tabs.xlf:access,
                --palette--;;hidden,
                --palette--;;access,
        ',
    ];
})();
