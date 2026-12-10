<?php

namespace App\Http\Resources\Recruitment;

use App\Http\Resources\Applications\Employer\ApplicationEmployerResource;
use App\Http\Resources\Support\ApiDate;
use App\Rules\Reports\RecruitmentReportDefinition;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;

final class EmployerDashboardResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        if ($this->resource === null) {
            return ['company' => null];
        }

        $dashboard = $this->resource;
        $company = $dashboard['company'];

        return [
            'company' => ['id' => $company->id, 'name' => $company->name, 'verified' => $company->verified_at !== null],
            'role' => $dashboard['role'],
            'metrics' => $dashboard['metrics'] === null ? null : Arr::only($dashboard['metrics'], array_keys(RecruitmentReportDefinition::METRICS)),
            'latest_applications' => ApplicationEmployerResource::collection($dashboard['latest_applications']),
            'can_manage_jobs' => $dashboard['can_manage_jobs'],
            'vacancies' => $dashboard['vacancies'],
            'hiring' => $dashboard['hiring'],
            'operations' => $dashboard['operations'],
            'insights' => $dashboard['insights'],
            'activity' => array_map(static fn (array $event): array => [
                ...$event,
                'created_at' => ApiDate::iso($event['created_at']),
            ], $dashboard['activity']),
        ];
    }

    public function withResponse(Request $request, JsonResponse $response): void
    {
        $response->header('Cache-Control', 'private, no-store');
    }
}
