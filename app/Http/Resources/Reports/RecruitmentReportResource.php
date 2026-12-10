<?php

namespace App\Http\Resources\Reports;

use App\Http\Resources\Support\UnwrappedResource;
use Illuminate\Http\Request;

final class RecruitmentReportResource extends UnwrappedResource
{
    public function __construct(array $metrics, private readonly string $group)
    {
        parent::__construct($metrics);
    }

    public function toArray(Request $request): array
    {
        return ['data' => $this->resource, 'group' => $this->group];
    }
}
