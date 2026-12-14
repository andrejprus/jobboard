<?php

namespace App\Http\Resources\Candidates\Admin;

use App\Http\Resources\Support\ApiDate;
use App\Models\Users\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin User
 *
 * @property-read bool $has_admin_avatar
 * @property-read string|null $profile_category
 * @property-read bool|int|null $profile_hidden
 * @property-read string $profile_visibility
 * @property-read int $profile_completion_percent
 * @property-read int $resume_count
 * @property-read string|null $profile_updated_at
 */
final class CandidateAdminResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'avatar_url' => $this->when($this->has_admin_avatar, fn () => route('audience.admin.candidates.avatar', ['candidate' => $this->id], false)),
            'category' => $this->profile_category,
            'status' => $this->isBlocked() ? 'blocked' : ($this->profile_hidden ? 'hidden' : 'active'),
            'visibility' => $this->profile_visibility,
            'completion_percent' => $this->profile_completion_percent,
            'resume_count' => (int) $this->resume_count,
            'applications_count' => (int) $this->applications_count,
            'reports_count' => (int) $this->reports_count,
            'profile_updated_at' => ApiDate::iso($this->profile_updated_at),
        ];
    }
}
