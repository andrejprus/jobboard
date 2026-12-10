<?php

namespace App\Http\Resources\Candidates;

use App\Services\CandidateProfiles\ProfileAssets;
use Illuminate\Support\Arr;

abstract class CandidateDetailResource extends CandidateDirectoryResource
{
    private const ENTRY_FIELDS = [
        'work' => [
            'company', 'position', 'job_type_id', 'country', 'city', 'starts_at', 'ends_at', 'current',
            'description', 'description_document', 'duties', 'duties_document', 'achievements', 'achievements_document', 'technologies', 'skill_ids',
        ],
        'education' => [
            'institution', 'specialty', 'education_level', 'country', 'city', 'starts_at', 'ends_at', 'ongoing', 'qualification',
            'description', 'description_document',
        ],
        'certificate' => ['name', 'issuer', 'issued_at', 'expires_at', 'does_not_expire', 'verification_url'],
        'language' => ['language', 'language_code', 'proficiency', 'speaking', 'writing', 'reading', 'listening', 'certified'],
        'skill' => ['skill_id', 'proficiency', 'years', 'last_used_at', 'proof_url'],
    ];

    protected function details(string $audience, ?int $companyId): array
    {
        return [
            'history' => $this->whenLoaded('careerEntries', fn ($entries) => $entries
                ->filter(fn ($entry) => isset(self::ENTRY_FIELDS[$entry->type]))
                ->sortBy(fn ($entry) => [$entry->sort_order ?? PHP_INT_MAX, $entry->id])
                ->map(fn ($entry) => ['id' => $entry->id, 'type' => $entry->type, ...Arr::only($entry->data, self::ENTRY_FIELDS[$entry->type])])
                ->values()->all(), []),
            'portfolio' => $this->whenLoaded('careerEntries', fn ($entries) => $entries
                ->filter(fn ($entry) => $entry->type === 'portfolio')
                ->map(fn ($entry) => ProfileAssets::portfolioProjection($entry, $audience, $companyId))
                ->values()->all(), []),
        ];
    }

    protected function contacts(array $profile, bool $employer): array
    {
        $fields = $employer ? array_intersect(
            ['website', 'github', 'gitlab', 'linkedin', 'behance', 'dribbble', 'other_links'],
            (array) ($this->settings()['visible_contacts'] ?? []),
        ) : [];

        if ($this->allowsField('phone')) {
            $fields[] = 'phone';
        }
        if ($this->allowsField('portfolio')) {
            $settings = $this->settings();
            $visibility = $settings['field_visibility']['portfolio'] ?? 'inherit';
            if ($visibility !== 'inherit' || ($employer && in_array('portfolio', (array) ($settings['visible_contacts'] ?? []), true))) {
                $fields[] = 'portfolio';
            }
        }

        return Arr::only($profile, $fields);
    }
}
