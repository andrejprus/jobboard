<?php

namespace App\Http\Resources\Interviews\Employer;

use App\Models\Interviews\RecruitmentInterview;
use App\Http\Resources\Interviews\InterviewResource;
use App\Services\Avatars\AvatarUrls;
use Illuminate\Http\Request;

/** @mixin RecruitmentInterview */
final class InterviewListResource extends InterviewResource
{
    public function toArray(Request $request): array
    {
        $application = $this->resource->relationLoaded('application') ? $this->application : null;
        $candidate = $application?->relationLoaded('user') ? $application->user : null;
        $avatar = $candidate && $this->avatar_visible ? AvatarUrls::companyCandidate($candidate->id, $this->company_id) : null;

        return [...parent::toArray($request),
            'candidate' => $this->when($avatar !== null, fn () => $candidate->only(['id', 'name']) + ['avatar_url' => $avatar]), 'organizer_id' => $this->organizer_id,
            'interviewers' => $this->whenLoaded('interviewers', fn ($users) => $users->map(fn ($user) => AvatarUrls::identity($user))->values()->all(), [])];
    }
}
