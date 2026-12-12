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
        $visibleSkills = $this->whenLoaded('visibleEntrySkills', default: []);

        return [
            'history' => $this->whenLoaded('careerEntries', fn ($entries) => $entries
                ->filter(fn ($entry) => isset(self::ENTRY_FIELDS[$entry->type]))
                ->sortBy(fn ($entry) => [$entry->sort_order ?? PHP_INT_MAX, $entry->id])
                ->map(static function ($entry) use ($visibleSkills): array {
                    $row = ['id' => $entry->id, 'type' => $entry->type, ...Arr::only($entry->data, self::ENTRY_FIELDS[$entry->type])];
                    if ($entry->type === 'work') {
                        $row = self::withVisibleSkills($row, $visibleSkills);
                    }
                    if (in_array($entry->type, ['work', 'certificate'], true)) {
                        $keys = $entry->type === 'work' ? ['category_key', 'subcategory_code', 'profession_code', 'specialization_id'] : ['certification_id'];
                        $labels = Arr::only($entry->getAttribute('catalog_labels') ?? [], $keys);
                        if ($labels !== []) {
                            $row += array_intersect_key($entry->data, $labels);
                            $row['catalog_labels'] = $labels;
                        }
                    }

                    return $row;
                })
                ->values()->all(), []),
            'portfolio' => $this->whenLoaded('careerEntries', fn ($entries) => $entries
                ->filter(fn ($entry) => $entry->type === 'portfolio')
                ->map(static function ($entry) use ($audience, $companyId, $visibleSkills): array {
                    $item = ProfileAssets::portfolioProjection($entry, $audience, $companyId);
                    $item['details'] = self::withVisibleSkills($item['details'], $visibleSkills);

                    return $item;
                })
                ->values()->all(), []),
        ];
    }

    private static function withVisibleSkills(array $details, array $visible): array
    {
        if (isset($details['skill_ids'])) {
            $details['skill_ids'] = array_values(array_intersect((array) $details['skill_ids'], $visible));
        }

        return $details;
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
