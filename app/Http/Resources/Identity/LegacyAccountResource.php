<?php

namespace App\Http\Resources\Identity;

use App\Enums\Identity\Cabinet;
use App\Http\Resources\Support\UnwrappedResource;
use App\Models\Skills\Skill;
use App\Models\Users\User;
use App\Services\Avatars\AvatarUrls;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;

/** @mixin User */
final class LegacyAccountResource extends UnwrappedResource
{
    public function __construct(User $user, private readonly array $abilities)
    {
        parent::__construct($user);
    }

    public function toArray(Request $request): array
    {
        $user = $this->resource;

        return [
            ...Arr::only($user->attributesToArray(), [
                'id', 'name', 'email', 'email_verified_at', 'first_name', 'last_name', 'preferred_locale',
                'country_code', 'created_at', 'updated_at',
            ]),
            'role' => $user->isAdmin() ? Cabinet::Admin->value : $user->role?->value,
            'avatar_url' => $this->whenNotNull(AvatarUrls::account($user)),
            'company' => $this->whenLoaded('company', fn ($company) => Arr::only($company->attributesToArray(), [
                'id', 'user_id', 'name', 'slug', 'description', 'logo', 'website', 'created_at', 'updated_at', 'verified_at',
            ]), null),
            'skills' => $this->whenLoaded('skills', fn ($skills) => $skills->map(fn (Skill $skill) => [
                ...Arr::only($skill->attributesToArray(), ['id', 'name', 'created_at', 'updated_at']),
                'pivot' => $skill->getRelation('pivot')->only(['user_id', 'skill_id']),
            ])->all(), []),
            'cabinet' => $user->cabinet(),
            'admin_level' => $user->admin_level?->value,
            'abilities' => $this->abilities,
        ];
    }
}
