<?php

namespace App\Http\Resources\Administration\Admin;

use App\Http\Resources\SystemHealth\Admin\StorageStateResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;

final class DashboardResource extends JsonResource
{
    private const METRICS = [
        'users', 'candidates', 'employers', 'users_active', 'users_blocked', 'companies', 'companies_pending',
        'jobs_active', 'jobs_closed', 'jobs_expired', 'jobs_archived', 'jobs_draft', 'jobs_paused', 'applications',
        'submitted_resumes', 'managed_resumes', 'hires', 'average_days_to_close', 'reports_open',
    ];

    public function toArray(Request $request): array
    {
        $data = $this->resource;

        return [
            'metrics' => Arr::only($data['metrics'], self::METRICS),
            'registrations' => Arr::only($data['registrations'], ['today', 'week', 'month', 'year']),
            'registration_trend' => $this->groups($data['registration_trend']),
            'occupations' => $this->groups($data['occupations']),
            'skills' => $this->groups($data['skills']),
            'countries' => $this->groups($data['countries']),
            'cities' => $this->groups($data['cities']),
            'languages' => $this->groups($data['languages']),
            'technical' => $this->when(isset($data['technical']), fn () => [
                'database' => new StorageStateResource($data['technical']['database']),
                'storage' => new StorageStateResource($data['technical']['storage']),
                'api_requests' => $data['technical']['api_requests'],
                'error_requests' => $data['technical']['error_requests'],
            ]),
        ];
    }

    private function groups(array $records): array
    {
        return array_map(fn ($record) => [
            'label' => data_get($record, 'label'),
            'value' => data_get($record, 'value'),
        ], $records);
    }
}
