<?php

namespace App\Console\Commands\Architecture;

final class CheckSeeders extends InspectFunctionality
{
    protected $signature = 'jobboard:seeders:check'.self::OPTIONS;

    protected const ?string STAGE = 'seeders';

    protected function configureDefaults(): void
    {
        $this->setDescription(__('architecture.seeders'));
    }
}
