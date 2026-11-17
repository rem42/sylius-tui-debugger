<?php

declare(strict_types=1);

namespace Rem42\SyliusTuiDebugger\Tests\App;

use BabDev\PagerfantaBundle\BabDevPagerfantaBundle;
use Rem42\SyliusTuiDebugger\Rem42SyliusTuiDebuggerBundle;
use Sylius\Bundle\GridBundle\SyliusGridBundle;
use Sylius\Bundle\ResourceBundle\SyliusResourceBundle;
use Sylius\TwigHooks\SyliusTwigHooksBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;
use Symfony\UX\TwigComponent\TwigComponentBundle;

final class Kernel extends BaseKernel
{
    use MicroKernelTrait;

    /**
     * @param bool $full false boots only FrameworkBundle + this bundle, to check every integration is optional
     */
    public function __construct(
        string $environment,
        bool $debug,
        private readonly bool $full = true
    ) {
        parent::__construct($environment, $debug);
    }

    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
        yield new Rem42SyliusTuiDebuggerBundle();

        if (! $this->full) {
            return;
        }

        yield new TwigBundle();
        yield new TwigComponentBundle();
        yield new SyliusTwigHooksBundle();
        yield new BabDevPagerfantaBundle();
        yield new SyliusResourceBundle();
        yield new SyliusGridBundle();
    }

    public function getProjectDir(): string
    {
        return __DIR__;
    }

    public function getCacheDir(): string
    {
        return sys_get_temp_dir() . '/rem42_sylius_tui_debugger/' . ($this->full ? 'full' : 'minimal') . '/cache';
    }

    public function getLogDir(): string
    {
        return sys_get_temp_dir() . '/rem42_sylius_tui_debugger/logs';
    }

    protected function configureContainer(ContainerConfigurator $container): void
    {
        $container->import(__DIR__ . '/config/framework.yaml');

        if ($this->full) {
            $container->import(__DIR__ . '/config/full.yaml');
        }
    }
}
