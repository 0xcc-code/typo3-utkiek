<?php

declare(strict_types=1);

use Utkiek\Utkiek\Controller\ModuleController;

/**
 * Backend module "Utkiek" below "Site Management", for administrators.
 */
return [
    'site_utkiek' => [
        'parent' => 'site',
        'position' => ['bottom'],
        'access' => 'admin',
        'workspaces' => 'live',
        'path' => '/module/site/utkiek',
        'iconIdentifier' => 'utkiek-extension',
        'labels' => [
            'title' => 'LLL:EXT:utkiek/Resources/Private/Language/locallang.xlf:module_title',
            'description' => 'LLL:EXT:utkiek/Resources/Private/Language/locallang.xlf:module_description',
            'shortDescription' => 'LLL:EXT:utkiek/Resources/Private/Language/locallang.xlf:module_description',
        ],
        'routes' => [
            '_default' => [
                'target' => ModuleController::class . '::handleRequest',
            ],
        ],
    ],
];
