<?php

namespace App\Console\Commands\Architecture;

final class FunctionalityCoverage extends InspectFunctionality
{
    protected $signature = 'jobboard:functionality:coverage {--json}';

    protected function configureDefaults(): void
    {
        $this->setDescription(__('architecture.coverage'));
    }
}
