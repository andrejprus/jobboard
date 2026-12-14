<?php

namespace App\Console\Commands\Architecture;

final class CheckRestrictions extends InspectFunctionality
{
    protected $signature = 'jobboard:restrictions:check {--json}';

    protected function configureDefaults(): void
    {
        $this->setDescription(__('architecture.restrictions'));
    }
}
