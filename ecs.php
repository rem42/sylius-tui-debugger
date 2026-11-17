<?php

declare(strict_types=1);

use Symplify\EasyCodingStandard\Config\ECSConfig;

return ECSConfig::configure()
    ->withPaths([__DIR__ . '/src', __DIR__ . '/tests', __DIR__ . '/config', __FILE__])
    ->withSkip([__DIR__ . '/tests/App/var'])
    ->withPreparedSets(psr12: true, common: true)
    ->withPhpCsFixerSets(symfony: true, symfonyRisky: true);
