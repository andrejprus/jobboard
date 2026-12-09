<?php

namespace App\Http\Resources\Companies\Public;

use App\Http\Resources\Jobs\JobResource;
use App\Models\Companies\Company;
use App\Models\Companies\CompanyProfile;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Company */
class CompanyPublicResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $profile = $this->relationLoaded('publicProfile') ? $this->publicProfile : null;

        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'description' => $this->description,
            'description_document' => $this->whenNotNull($profile instanceof CompanyProfile ? $profile->descriptionDocumentMatching($this->description) : null),
            'website' => $this->website,
            'logo' => $this->logo,
            'verified' => $this->verified_at !== null,
            'profile' => $this->whenLoaded('publicProfile', fn () => $profile instanceof CompanyProfile ? $this->narrativeProfile($profile) : null),
            'jobs_count' => $this->whenCounted('jobs'),
            'jobs' => JobResource::collection($this->whenLoaded('jobs')),
        ];
    }

    private function narrativeProfile(CompanyProfile $profile): array
    {
        return [
            ...$profile->only([
                'industry', 'size', 'employee_count', 'founded_year', 'social_links', 'cover_url', 'office_photos',
                'history', 'mission', 'culture', 'work_conditions', 'benefits', 'development', 'hiring_process',
            ]),
            ...array_filter($profile->only(CompanyProfile::NARRATIVE_DOCUMENTS)),
        ];
    }
}
