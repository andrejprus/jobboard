<?php

namespace App\Http\Resources\Jobs;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class JobFormOptionsResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'company' => $this->resource['company'],
            'company_offices' => $this->resource['company_offices'],
            'company_defaults' => (object) $this->resource['company_defaults'],
            'field_actions' => $this->resource['field_actions'],
            'can_create' => $this->resource['can_create'],
            'can_manage_departments' => $this->resource['can_manage_departments'],
            'references' => $this->resource['references'],
            'departments' => $this->resource['departments'],
            'recruiters' => $this->resource['recruiters'],
            'next_page' => $this->whenNotNull($this->resource['next_page']),
            'selected_department' => $this->whenNotNull($this->resource['selected_department']),
            'selected_recruiter' => $this->whenNotNull($this->resource['selected_recruiter']),
            'career_levels' => $this->resource['career_levels'],
            'priorities' => $this->resource['priorities'],
            'salary_periods' => $this->resource['salary_periods'],
            'salary_bases' => $this->resource['salary_bases'],
            'contact_visibilities' => $this->resource['contact_visibilities'],
            'schedule_types' => $this->resource['schedule_types'],
            'probation_limits' => $this->resource['probation_limits'],
            'question_types' => $this->resource['question_types'],
        ];
    }
}
