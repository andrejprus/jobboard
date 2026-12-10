<?php

namespace App\Http\Resources\Reports;

use App\Enums\Reports\RecruitmentReportGroup;

use App\Http\Resources\Support\UnwrappedResource;
use Illuminate\Http\Request;

final class RecruitmentReportResource extends UnwrappedResource
{
    public function __construct(array $metrics, private readonly RecruitmentReportGroup $group)
    {
        parent::__construct($metrics);
    }

    public function toArray(Request $request): array
    {
        return ['data' => $this->resource, 'group' => $this->group->value];
    }
}
