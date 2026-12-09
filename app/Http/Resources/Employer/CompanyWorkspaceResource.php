<?php

namespace App\Http\Resources\Employer;

use App\Models\Recruitment\CompanyProfile;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CompanyWorkspaceResource extends JsonResource
{
    public function __construct(mixed $resource, private readonly ?CompanyProfile $profile)
    {
        parent::__construct($resource);
    }

    public function toArray(Request $request): array
    {
        $profile = $this->profile?->only(CompanyProfile::FIELDS) ?? [];

        return [
            ...$this->resource->only(['id', 'name', 'slug', 'description', 'logo', 'website']),
            'verified' => $this->verified_at !== null,
            'verified_at' => $this->verified_at?->toIso8601String(),
            'profile' => array_replace(array_fill_keys(CompanyProfile::FIELDS, null), $profile),
        ];
    }
}
