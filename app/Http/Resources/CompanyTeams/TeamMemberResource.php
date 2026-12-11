<?php

namespace App\Http\Resources\CompanyTeams;

use App\Services\Avatars\AvatarUrls;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class TeamMemberResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $member = $this->resource;

        $jobs = $this->whenLoaded('jobs', fn ($jobs) => $jobs->map(fn ($job) => $job->only(['id', 'title'])), []);

        return [
            ...$member->only(['id', 'company_id', 'user_id', 'position', 'department_id', 'location_id', 'active']),
            'role' => $member->role->value,
            'permissions' => $member->permissions?->map(fn ($permission) => $permission->value)->all(),
            'job_title' => $member->position,
            'is_active' => $member->active,
            'membership_status' => $member->status()->value,
            'is_public_contact' => $member->is_public_contact,
            'department_name' => $member->getAttribute('department_name'),
            'assigned_candidates_count' => $member->getAttribute('assigned_candidates_count'),
            'assigned_jobs' => $jobs,
            'joined_at' => $member->joined_at->toIso8601String(),
            'user' => $this->whenLoaded('user', fn ($user) => AvatarUrls::identity($user, ['id', 'name', 'email']), null),
            'jobs' => $jobs,
        ];
    }
}
