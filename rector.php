<?php

declare(strict_types=1);

use Rector\Config\RectorConfig;
use RectorLaravel\Rector\ClassMethod\AddGenericReturnTypeToRelationsRector;

return RectorConfig::configure()
    ->withPaths([
        __DIR__.'/app/Models',
    ])
    ->withRules([
        AddGenericReturnTypeToRelationsRector::class,
    ]);
