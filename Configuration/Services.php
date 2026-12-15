<?php

declare(strict_types=1);

use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use TYPO3\CMS\Dashboard\Widgets\WidgetInterface;
use Utkiek\Utkiek\Widget\StatusWidget;

return static function (ContainerConfigurator $configurator, ContainerBuilder $containerBuilder): void {
    // The dashboard widget exists only if EXT:dashboard is installed.
    if (!interface_exists(WidgetInterface::class)) {
        return;
    }
    $configurator->services()
        ->set('dashboard.widget.utkiekStatus', StatusWidget::class)
        ->autowire()
        ->tag('dashboard.widget', [
            'identifier' => 'utkiekStatus',
            'groupNames' => 'general',
            'title' => 'LLL:EXT:utkiek/Resources/Private/Language/locallang.xlf:widget_title',
            'description' => 'LLL:EXT:utkiek/Resources/Private/Language/locallang.xlf:widget_description',
            'iconIdentifier' => 'utkiek-extension',
            'height' => 'large',
            'width' => 'medium',
        ]);
};
