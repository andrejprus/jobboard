<?php

namespace App\Http\Resources\Users\Admin;

use App\Http\Resources\Users\PrivacyRequestResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;

final class UserAdminDetailResource extends JsonResource
{
    private const PROFILE_FIELDS = [
        'headline', 'about', 'about_document', 'achievements', 'achievements_document',
        'recommendations', 'recommendations_document', 'region_id', 'city_id', 'specialization',
        'profession', 'category_key', 'subcategory_code', 'profession_code', 'specialization_id',
        'additional_profession_codes', 'experience_level_code', 'industry_ids', 'qualification',
        'experience_years', 'additional_professions', 'technologies', 'industries',
    ];

    private const PREFERENCE_FIELDS = [
        'radius_km', 'minimum_salary', 'desired_salary', 'currency', 'salary_period', 'schedule',
        'travel', 'relocate', 'available_from', 'category_ids', 'job_type_ids', 'desired_positions',
        'industries', 'countries', 'cities', 'work_formats',
    ];

    public function toArray(Request $request): array
    {
        $account = $this->resource['user'];
        $country = $this->resource['country'] ?? null;
        $profile = $account->isSeeker() ? json_decode($account->profile_data ?? '{}', true, flags: JSON_THROW_ON_ERROR) : [];
        $editable = $account->account_deleted_at === null && $request->user()?->can('admin.users.roles');

        return [
            ...(new UserAdminResource($account))->resolve($request),
            'preferred_locale' => $account->preferred_locale ?? $profile['locale'] ?? null,
            'country_code' => $profile['country_code'] ?? $account->country_code,
            'country' => $profile['country'] ?? $country?->labels[app()->getLocale()] ?? $country?->name,
            'profile' => $this->when($editable && $account->isSeeker(), static fn () => [
                ...Arr::only($profile, self::PROFILE_FIELDS),
                'preferences' => (object) Arr::only($profile['preferences'] ?? [], self::PREFERENCE_FIELDS),
            ]),
            'history' => $this->resource['history'],
            'companies' => $this->resource['companies'],
            'active_sessions' => $this->resource['active_sessions'],
            'privacy_requests' => PrivacyRequestResource::collection($this->resource['privacy_requests']),
            'account_deleted_at' => $this->when(
                $this->resource['user']->account_deleted_at !== null,
                fn () => $this->resource['user']->account_deleted_at->toISOString(),
            ),
        ];
    }
}
