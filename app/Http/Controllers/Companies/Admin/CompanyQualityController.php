<?php

namespace App\Http\Controllers\Companies\Admin;

use App\Http\Resources\Companies\Admin\CompanyQualityResource;
use App\Services\Companies\CompanyAudit;

final class CompanyQualityController
{
    public function __invoke(CompanyAudit $audit): CompanyQualityResource
    {
        return new CompanyQualityResource([
            'checked_at' => now()->toIso8601String(),
            'coverage' => $audit->coverage(),
            'issues' => $audit->validate(),
        ]);
    }
}
