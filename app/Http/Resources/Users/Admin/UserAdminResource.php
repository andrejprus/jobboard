<?php

namespace App\Http\Resources\Users\Admin;

use App\Models\Users\User;
use App\Services\Avatars\AvatarUrls;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin User
 *
 * @property-read int $jobs_count
 */
final class UserAdminResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $profile = $this->resource->isSeeker() ? json_decode($this->profile_data ?? '{}', true, flags: JSON_THROW_ON_ERROR) : [];
        $parts = preg_split('/\s+/', trim($this->name), 2);

        return [
            'id' => $this->id,
            'name' => $this->name,
            'first_name' => $profile['first_name'] ?? $this->first_name ?? $parts[0],
            'last_name' => $profile['last_name'] ?? $this->last_name ?? ($parts[1] ?? null),
            'avatar_url' => $this->whenNotNull(AvatarUrls::contact($this->resource)),
            'email' => $this->email,
            'email_verified' => $this->email_verified_at !== null,
            'two_factor_enabled' => isset($this->two_factor_confirmed_at),
            'role' => $this->cabinet(),
            'admin_level' => $this->admin_level?->value,
            'status' => $this->accountStatus()->value,
            'country' => $profile['country'] ?? null,
            'locale' => $this->preferred_locale ?? $profile['locale'] ?? null,
            'created_at' => $this->created_at?->toISOString(),
            'last_activity_at' => $this->last_login_at?->toISOString(),
            'applications_count' => (int) $this->applications_count,
            'reports_count' => (int) $this->reports_count,
            'administrative_actions_count' => (int) $this->administrative_actions_count,
            'jobs_count' => (int) $this->jobs_count,
        ];
    }
}
