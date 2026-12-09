<?php

namespace App\Http\Resources\Candidates\Admin;

use App\Queries\CandidateProfiles\CareerProfile;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class CandidateAdminResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $profile = json_decode($this->profile_data ?? '{}', true, flags: JSON_THROW_ON_ERROR);
        $settings = $this->settings?->data ?? [];

        return [
            'id' => $this->id,
            'name' => $this->name,
            'category' => $profile['profession'] ?? $profile['specialization'] ?? null,
            'status' => $this->isBlocked() ? 'blocked' : ($this->profile_hidden ? 'hidden' : 'active'),
            'visibility' => ($settings['profile_visibility'] ?? true) ? ($settings['profile_audience'] ?? 'public') : 'private',
            'completion_percent' => CareerProfile::completion(
                $profile, (bool) $this->skills_exists, explode(',', $this->entry_types ?? ''), (int) $this->resume_count > 0,
            )['percent'],
            'resume_count' => (int) $this->resume_count,
            'applications_count' => (int) $this->applications_count,
            'reports_count' => (int) $this->reports_count,
            'profile_updated_at' => $this->profile_updated_at,
        ];
    }
}
