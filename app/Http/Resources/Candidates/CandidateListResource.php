<?php

namespace App\Http\Resources\Candidates;

use App\Services\CandidateProfiles\WorkPreferences;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;

final class CandidateListResource extends CandidateDirectoryResource
{
    public function __construct(mixed $resource, private readonly int $companyId)
    {
        parent::__construct($resource);
    }

    public function toArray(Request $request): array
    {
        $profile = $this->profileData();

        return [
            ...$this->summary($profile, 'employer', $this->companyId),
            'email' => $this->when($this->allowsField('email'), fn () => $profile['contact_email'] ?? $this->email),
            'matching' => $this->whenLoaded('matchEvidence'),
            'skills_count' => $this->whenCounted('skills', intval(...)),
            $this->mergeWhen($this->resource->relationLoaded('searchCard'), fn () => [
                'preferences' => $this->searchPreferences($profile),
                'search_actions' => $this->resource->getRelation('searchCard')['actions'],
                'matched_skill_ids' => $this->resource->getRelation('searchCard')['matched_skill_ids'],
            ]),
        ];
    }

    private function searchPreferences(array $profile): object
    {
        $preferences = Arr::only($this->preferences($profile), ['available_from', 'minimum_salary', 'desired_salary', 'currency', 'salary_period']);
        if (is_string($preferences['salary_period'] ?? null)) {
            $period = $preferences['salary_period'];
            $preferences['salary_period'] = WorkPreferences::LEGACY_PERIODS[$period] ?? $period;
        }

        return (object) $preferences;
    }
}
