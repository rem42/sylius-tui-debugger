<?php

declare(strict_types=1);

namespace Rem42\SyliusTuiDebugger\DependencyInjection;

use Rem42\SyliusTuiDebugger\Inspector\InspectorSectionInterface;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Loader\PhpFileLoader;

final class Rem42SyliusTuiDebuggerExtension extends Extension
{
    public const string SECTION_TAG = 'rem42_sylius_tui_debugger.section';

    public function load(array $configs, ContainerBuilder $container): void
    {
        $container->registerForAutoconfiguration(InspectorSectionInterface::class)
            ->addTag(self::SECTION_TAG);

        new PhpFileLoader($container, new FileLocator(\dirname(__DIR__, 2) . '/config'))->load('services.php');
    }

    public function getAlias(): string
    {
        return 'rem42_sylius_tui_debugger';
    }
}
