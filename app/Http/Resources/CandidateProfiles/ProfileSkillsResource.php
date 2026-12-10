<?php

namespace App\Http\Resources\CandidateProfiles;

use App\Http\Resources\Support\UnwrappedResource;
use App\Models\Skills\Skill;
use Illuminate\Http\Request;

final class ProfileSkillsResource extends UnwrappedResource
{
    public function toArray(Request $request): array
    {
        return [
            'message' => __('jobboard_messages.skills_updated'),
            'skills' => $this->resource->map(fn (Skill $skill) => $skill->only(['id', 'name']))->values()->all(),
        ];
    }
}
