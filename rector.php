<?php

declare(strict_types=1);

use Rector\Config\RectorConfig;
use SanderMuller\FluentValidationRector\Rector\InlineResolvableParentRulesRector;
use SanderMuller\FluentValidationRector\Set\FluentValidationSetList;

return RectorConfig::configure()
    ->withPaths([__DIR__.'/app/Http/Requests'])
    ->withSets([FluentValidationSetList::ALL])
    ->withSkip([InlineResolvableParentRulesRector::class])
    ->withoutParallel();
