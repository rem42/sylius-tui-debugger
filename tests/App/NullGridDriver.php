<?php

declare(strict_types=1);

namespace Rem42\SyliusTuiDebugger\Tests\App;

use Sylius\Component\Grid\Data\DataSourceInterface;
use Sylius\Component\Grid\Data\DriverInterface;
use Sylius\Component\Grid\Parameters;

/**
 * Stands in for the Doctrine ORM driver: grids only need a registered driver name to be inspected.
 */
final class NullGridDriver implements DriverInterface
{
    public function getDataSource(array $configuration, Parameters $parameters): DataSourceInterface
    {
        throw new \LogicException('Not used in tests.');
    }
}
