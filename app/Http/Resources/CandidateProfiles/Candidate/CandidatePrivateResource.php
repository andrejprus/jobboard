<?php

namespace App\Http\Resources\CandidateProfiles\Candidate;

use App\Enums\CandidateProfiles\JobSearchStatus;
use App\Services\CandidateProfiles\ProfileAssets;
use App\Support\CandidateProfiles\ProfileInput;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CandidatePrivateResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $data = ProfileInput::profileProjection($this->resource['profile']);
        $user = $this->resource['user'];
        $status = $data['job_preferences']['job_search_status'] ?? null;
        if ($user->preferred_locale !== null) {
            $data['preferred_locale'] = $user->preferred_locale;
        }
        $data += array_filter($user->only(['first_name', 'last_name', 'country_code']), fn ($value) => $value !== null);
        $profile = $this->resource['profile'];
        if ($this->resource['has_cover'] ?? false) {
            $data['cover_url'] = ProfileAssets::coverUrl($user->id, 'candidate');
        }
        $avatar = ProfileAssets::avatarUrl($profile, $user->id, 'candidate');
        if ($avatar !== null) {
            $data['avatar'] = $avatar;
        }
        if ($avatar !== null || ($user->is_demo && $user->avatar_asset_id !== null)) {
            $data['avatar_url'] = $avatar ?? ProfileAssets::avatarUrl($profile, $user->id, 'candidate', hasCatalogAvatar: true);
        }

        return [
            'id' => $this->resource['user']->id,
            'name' => $this->resource['user']->name,
            'email' => $this->resource['user']->email,
            'job_search_status' => is_string($status) ? JobSearchStatus::tryFrom($status)?->value : null,
            'profile' => $data ?: new \stdClass,
            'completion' => $this->resource['completion'],
            'skills' => $this->resource['skills'],
            'field_limits' => $this->when(isset($this->resource['field_limits']), fn () => ['headline' => $this->resource['field_limits']['headline']]),
            'professional_form' => $this->when(isset($this->resource['professional_form']), fn () => $this->resource['professional_form']),
        ];
    }
}
