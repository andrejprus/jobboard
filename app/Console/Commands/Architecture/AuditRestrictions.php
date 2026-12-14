<?php

namespace App\Console\Commands\Architecture;

final class AuditRestrictions extends InspectFunctionality
{
    protected $signature = 'jobboard:restrictions:audit {--json}';

    protected function configureDefaults(): void
    {
        $this->setDescription(__('architecture.audit'));
    }
}
