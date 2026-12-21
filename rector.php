<?php

declare(strict_types=1);

use App\Rector\AddGenericReturnTypeToAttributesRector;
use Rector\Config\RectorConfig;
use RectorLaravel\Rector\ClassMethod\AddGenericReturnTypeToRelationsRector;

return RectorConfig::configure()
    ->withPaths([
        __DIR__.'/app',
        __DIR__.'/bootstrap/app.php',
        __DIR__.'/bootstrap/providers.php',
        __DIR__.'/config',
        __DIR__.'/database',
        __DIR__.'/lang',
        __DIR__.'/rector',
        __DIR__.'/routes',
        __DIR__.'/tests',
    ])
    ->withBootstrapFiles([__DIR__.'/vendor/larastan/larastan/bootstrap.php'])
    ->withPHPStanConfigs([__DIR__.'/phpstan.neon'])
    ->withPreparedSets(deadCode: true, codeQuality: true, codingStyle: true, typeDeclarations: true, typeDeclarationDocblocks: true)
    ->withPhpSets()
    ->withComposerBased(phpunit: true, laravel: true)
    ->withRules([
        AddGenericReturnTypeToAttributesRector::class,
        AddGenericReturnTypeToRelationsRector::class,
    ]);
