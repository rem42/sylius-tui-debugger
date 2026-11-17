<?php

declare(strict_types=1);

namespace Rem42\SyliusTuiDebugger\DependencyInjection\Compiler;

use Rem42\SyliusTuiDebugger\Collector\GridCollector;
use Rem42\SyliusTuiDebugger\Collector\StateMachineCollector;
use Rem42\SyliusTuiDebugger\Collector\TwigComponentCollector;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Feeds the collectors with data only known once the other bundles are compiled.
 * Every integration is optional: a missing bundle leaves the defaults in place.
 *
 * Registered with a negative priority so it runs after TwigComponentPass.
 */
final class OptionalIntegrationsPass implements CompilerPassInterface
{
    public function process(ContainerBuilder $container): void
    {
        if ($container->hasDefinition(GridCollector::class) && $container->hasParameter('sylius.grids_definitions')) {
            $container->getDefinition(GridCollector::class)
                ->setArgument('$gridDefinitions', '%sylius.grids_definitions%');
        }

        if ($container->hasDefinition(StateMachineCollector::class)) {
            $definition = $container->getDefinition(StateMachineCollector::class);
            $definition->setArgument('$workflowEnabled', $container->findTaggedServiceIds('workflow') !== []);

            $stateMachines = [];
            foreach ($container->findTaggedServiceIds('workflow.state_machine') as $tags) {
                foreach ($tags as $tag) {
                    if (\is_array($tag) && \is_string($tag['name'] ?? null)) {
                        $stateMachines[] = $tag['name'];
                    }
                }
            }
            $definition->setArgument('$stateMachineNames', $stateMachines);

            if ($container->hasParameter('sm.configs')) {
                $definition->setArgument('$winzouGraphs', '%sm.configs%');
            }
        }

        if ($container->hasDefinition(TwigComponentCollector::class) && $container->hasDefinition('ux.twig_component.command.debug')) {
            $debugCommand = $container->getDefinition('ux.twig_component.command.debug');
            $arguments = $debugCommand->getArguments();
            $definition = $container->getDefinition(TwigComponentCollector::class);

            if (\is_array($arguments[3] ?? null)) {
                $definition->setArgument('$componentClassMap', $arguments[3]);
            }
            if (\is_string($arguments[4] ?? null)) {
                $definition->setArgument('$anonymousDirectory', $arguments[4]);
            }
            if ($container->hasParameter('twig.default_path')) {
                $definition->setArgument('$defaultTemplatesPath', '%twig.default_path%');
            }
        }
    }
}
