<?php

namespace App\Http\Resources\CompanyTeams;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class TeamMemberResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $member = $this->resource;

        return [
            ...$member->only(['id', 'role', 'position', 'active', 'permissions']),
            'joined_at' => $member->joined_at->toIso8601String(),
            'user' => $member->user->only(['id', 'name', 'email']),
            'jobs' => $member->jobs->map(fn ($job) => $job->only(['id', 'title'])),
        ];
    }
}
