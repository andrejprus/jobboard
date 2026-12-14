<?php

namespace App\Console\Commands\Architecture;

final class CheckArchitecture extends InspectFunctionality
{
    protected $signature = 'jobboard:architecture:check'.self::OPTIONS;

    protected const ?string STAGE = 'backend';

    protected function configureDefaults(): void
    {
        $this->setDescription(__('architecture.check'));
    }
}
