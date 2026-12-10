<?php

namespace App\Http\Resources\Candidates;

use App\Services\CandidateProfiles\ProfileAssets;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;

abstract class CandidateDirectoryResource extends JsonResource
{
    private const PROFESSIONAL_FIELDS = [
        'headline', 'about', 'country', 'city', 'specialization', 'profession',
        'additional_professions', 'qualification', 'experience_years', 'industries',
        'technologies', 'achievements', 'recommendations', 'avatar',
    ];

    private const PROFESSIONAL_DOCUMENTS = ['about_document', 'achievements_document', 'recommendations_document'];

    protected function summary(array $profile, string $audience, ?int $companyId, bool $includeDocuments = false): array
    {
        unset($profile['avatar']);
        if ($this->allowsField('avatar')) {
            $profile['avatar'] = ProfileAssets::avatarUrl($this->profileData(), $this->id, $audience, $companyId);
        }
        if (! $this->allowsField('work_history')) {
            unset($profile['experience_years']);
        }

        return [
            'id' => $this->id,
            'name' => $this->name,
            'role' => \App\Enums\Identity\UserRole::Seeker->value,
            'profile' => Arr::only($profile, $includeDocuments ? [...self::PROFESSIONAL_FIELDS, ...self::PROFESSIONAL_DOCUMENTS] : self::PROFESSIONAL_FIELDS),
            'skills' => $this->whenLoaded('skills', fn ($skills) => $skills->map->only(['id', 'name'])->values()->all(), []),
        ];
    }

    protected function profileData(): array
    {
        return $this->whenLoaded('careerProfile', fn ($profile) => $profile->data, []) ?? [];
    }

    protected function settings(): array
    {
        return $this->whenLoaded('settings', fn ($settings) => $settings->data, []) ?? [];
    }

    protected function allowsField(string $field): bool
    {
        return in_array($field, $this->whenLoaded('visibleFields', default: []), true);
    }

    public function withResponse(Request $request, JsonResponse $response): void
    {
        $response->header('Cache-Control', 'private, no-store');
    }
}
