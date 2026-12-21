<?php

declare(strict_types=1);

use App\Rector\AddGenericReturnTypeToAttributesRector;
use Rector\Config\RectorConfig;

return RectorConfig::configure()
    ->withRules([AddGenericReturnTypeToAttributesRector::class]);
