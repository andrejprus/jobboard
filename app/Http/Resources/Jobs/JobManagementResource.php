<?php

namespace App\Http\Resources\Jobs;

use App\Models\Jobs\JobListing;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;

/**
 * @mixin JobListing
 *
 * @property-read array<string, mixed>|null $editor_salary
 * @property-read list<string> $management_actions
 * @property-read int $openings
 * @property-read int $saves_count
 * @property-read int|null $interviews_count
 * @property-read int|null $offers_count
 * @property-read int|null $hired_count
 * @property-read int|null $recruiter_id
 * @property-read string|null $recruiter_name
 * @property-read int|null $department_id
 * @property-read string|null $department_name
 */
final class JobManagementResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $salary = $this->editor_salary;
        $canEdit = in_array('edit', $this->management_actions, true);
        $hasSalary = is_array($salary) && (($salary['visible'] ?? false) || $canEdit);
        $hires = $this->hired_count === null ? null : (int) $this->hired_count;
        $openings = (int) $this->openings;

        return [
            'id' => $this->id,
            'title' => $this->title,
            'lifecycle' => $this->lifecycleStatus()->value,
            'moderation_status' => $this->moderation_status?->value,
            'published_at' => ($this->published_at ?? ($this->is_draft ? null : $this->created_at))?->toIso8601String(),
            'expires_at' => $this->expires_at?->toIso8601String(),
            'recruiter' => $this->recruiter_id === null ? null : ['id' => (int) $this->recruiter_id, 'name' => $this->recruiter_name],
            'department' => $this->department_id === null ? null : ['id' => (int) $this->department_id, 'name' => $this->department_name],
            'priority' => $this->priority?->value,
            'salary' => $hasSalary ? Arr::only($salary, ['min', 'max', 'currency', 'period', 'basis', 'negotiable']) : null,
            'salary_range' => $this->salary_range,
            'currency' => $this->currency,
            'location' => $this->location,
            'views_count' => (int) $this->views_count,
            'saves_count' => (int) $this->saves_count,
            'applications_count' => $this->whenCounted('applications', fn ($count) => (int) $count, null),
            'interviews_count' => $this->interviews_count === null ? null : (int) $this->interviews_count,
            'offers_count' => $this->offers_count === null ? null : (int) $this->offers_count,
            'hired_count' => $hires,
            'openings' => $openings,
            'remaining' => $hires === null ? null : max($openings - $hires, 0),
            'actions' => $this->management_actions,
        ];
    }
}
