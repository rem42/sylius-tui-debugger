<?php

declare(strict_types=1);

namespace Rem42\SyliusTuiDebugger;

use Rem42\SyliusTuiDebugger\DependencyInjection\Compiler\OptionalIntegrationsPass;
use Rem42\SyliusTuiDebugger\DependencyInjection\Rem42SyliusTuiDebuggerExtension;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\HttpKernel\Bundle\Bundle;

final class Rem42SyliusTuiDebuggerBundle extends Bundle
{
    public function build(ContainerBuilder $container): void
    {
        $container->addCompilerPass(new OptionalIntegrationsPass(), PassConfig::TYPE_BEFORE_OPTIMIZATION, -64);
    }

    public function getContainerExtension(): ExtensionInterface
    {
        return new Rem42SyliusTuiDebuggerExtension();
    }

    public function getPath(): string
    {
        return \dirname(__DIR__);
    }
}
