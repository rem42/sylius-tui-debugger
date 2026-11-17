<?php

declare(strict_types=1);

namespace Symfony\Component\DependencyInjection\Loader\Configurator;

use Rem42\SyliusTuiDebugger\Collector\GridCollector;
use Rem42\SyliusTuiDebugger\Collector\ResourceCollector;
use Rem42\SyliusTuiDebugger\Collector\StateMachineCollector;
use Rem42\SyliusTuiDebugger\Collector\TwigComponentCollector;
use Rem42\SyliusTuiDebugger\Collector\TwigHooksCollector;
use Rem42\SyliusTuiDebugger\Command\InspectCommand;
use Rem42\SyliusTuiDebugger\DependencyInjection\Rem42SyliusTuiDebuggerExtension;
use Rem42\SyliusTuiDebugger\Inspector\SectionRegistry;

return static function (ContainerConfigurator $container): void {
    $services = $container->services();
    $tag = Rem42SyliusTuiDebuggerExtension::SECTION_TAG;

    // Tab order follows the priorities
    $services->set(TwigHooksCollector::class)
        ->args([service('sylius_twig_hooks.registry.hookables')->nullOnInvalid()])
        ->tag($tag, [
            'priority' => 50,
        ]);

    $services->set(GridCollector::class)
        ->args([
            '$gridProvider' => service('sylius.grid.provider')->nullOnInvalid(),
            '$gridServices' => tagged_locator('sylius.grid', indexAttribute: 'name', defaultIndexMethod: 'getName'),
        ])
        ->tag($tag, [
            'priority' => 40,
        ]);

    $services->set(ResourceCollector::class)
        ->args([
            service('sylius.resource_registry')->nullOnInvalid(),
            service('router')->nullOnInvalid(),
            service('sylius.resource_metadata_collection.factory')->nullOnInvalid(),
        ])
        ->tag($tag, [
            'priority' => 30,
        ]);

    $services->set(StateMachineCollector::class)
        ->args([
            '$workflows' => tagged_iterator('workflow'),
            '$eventDispatcher' => service('event_dispatcher')->nullOnInvalid(),
            '$workflowEnabled' => false,
        ])
        ->tag($tag, [
            'priority' => 20,
        ]);

    $services->set(TwigComponentCollector::class)
        ->args([
            '$componentFactory' => service('ux.twig_component.component_factory')->nullOnInvalid(),
            '$hookablesRegistry' => service('sylius_twig_hooks.registry.hookables')->nullOnInvalid(),
            '$twig' => service('twig')->nullOnInvalid(),
        ])
        ->tag($tag, [
            'priority' => 10,
        ]);

    $services->set(SectionRegistry::class)
        ->args([tagged_iterator($tag)]);

    $services->set(InspectCommand::class)
        ->args([service(SectionRegistry::class)])
        ->tag('console.command');
};
