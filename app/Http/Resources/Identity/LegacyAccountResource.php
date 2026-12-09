<?php

namespace App\Http\Resources\Identity;

use App\Enums\Identity\Cabinet;
use App\Models\Skills\Skill;
use App\Models\Users\User;
use App\Services\Identity\Cabinets;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;

/** @mixin User */
final class LegacyAccountResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $user = $this->resource;
        $company = $user->company;

        return [
            ...Arr::only($user->attributesToArray(), [
                'id', 'name', 'email', 'email_verified_at', 'first_name', 'last_name', 'preferred_locale',
                'country_code', 'created_at', 'updated_at',
            ]),
            'role' => $user->isAdmin() ? Cabinet::Admin->value : $user->role,
            'company' => $company === null ? null : Arr::only($company->attributesToArray(), [
                'id', 'user_id', 'name', 'slug', 'description', 'logo', 'website', 'created_at', 'updated_at', 'verified_at',
            ]),
            'skills' => $user->skills->map(fn (Skill $skill) => [
                ...Arr::only($skill->attributesToArray(), ['id', 'name', 'created_at', 'updated_at']),
                'pivot' => $skill->pivot->only(['user_id', 'skill_id']),
            ])->all(),
            'cabinet' => $user->cabinet(),
            'admin_level' => $user->admin_level?->value,
            'abilities' => Cabinets::abilitiesFor($user),
        ];
    }
}
