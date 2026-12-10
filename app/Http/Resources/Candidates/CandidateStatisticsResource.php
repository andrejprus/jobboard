<?php

namespace App\Http\Resources\Candidates;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;

final class CandidateStatisticsResource extends JsonResource
{
    public const FIELDS = ['profile_views', 'resume_views', 'resume_downloads', 'companies_invited'];

    public function toArray(Request $request): array
    {
        return Arr::only($this->resource, self::FIELDS);
    }
}
