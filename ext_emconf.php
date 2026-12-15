<?php

// Needed for the installation without Composer under TYPO3 13 and for the
// upload to the TYPO3 Extension Repository.
$EM_CONF[$_EXTKEY] = [
    'title' => 'Utkiek - Website check for cookies, trackers and external fonts',
    'description' => 'Shows which cookies, trackers and external fonts your website loads and tells you when that changes. Connects to the Utkiek service.',
    'category' => 'be',
    'author' => 'Utkiek',
    'author_email' => '',
    'author_company' => 'Utkiek',
    'state' => 'stable',
    'version' => '1.0.1',
    'constraints' => [
        'depends' => [
            'php' => '8.2.0-8.5.99',
            'typo3' => '13.4.0-14.3.99',
        ],
        'conflicts' => [],
        'suggests' => [
            'dashboard' => '',
            'scheduler' => '',
        ],
    ],
];
