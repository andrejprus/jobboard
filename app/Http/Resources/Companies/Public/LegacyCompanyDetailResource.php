<?php

namespace App\Http\Resources\Companies\Public;

use Illuminate\Http\Request;

final class LegacyCompanyDetailResource extends CompanyPublicResource
{
    public function toArray(Request $request): array
    {
        $data = parent::toArray($request);
        $data['jobs'] = $this->jobs->map(fn ($job) => [
            ...$job->only(['id', 'title', 'slug', 'location', 'salary_range', 'status', 'created_at']),
            'category' => $job->category?->only(['id', 'name', 'slug']),
            'job_type' => $job->jobType?->only(['id', 'name', 'slug']),
        ]);

        return $data;
    }
}
