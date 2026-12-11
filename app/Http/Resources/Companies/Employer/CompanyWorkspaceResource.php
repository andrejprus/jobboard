<?php

namespace App\Http\Resources\Companies\Employer;

use App\Enums\Companies\CompanySize;
use App\Models\Companies\Company;
use App\Models\Companies\CompanyProfile;
use App\Services\Companies\CompanyMedia;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;

/**
 * @mixin Company
 *
 * @property-read Carbon|null $verified_at
 */
class CompanyWorkspaceResource extends JsonResource
{
    public function __construct(mixed $resource, private readonly ?CompanyProfile $profile)
    {
        parent::__construct($resource);
    }

    public function toArray(Request $request): array
    {
        $fields = [...CompanyProfile::FIELDS, ...CompanyProfile::NARRATIVE_DOCUMENTS];
        $profile = $this->profile === null ? [] : Arr::only($this->profile->attributesToArray(), $fields);

        return [
            ...$this->resource->only(['id', 'name', 'slug', 'description', 'logo', 'website']),
            'description_document' => $this->profile?->descriptionDocumentMatching($this->description),
            'verified' => $this->verified_at !== null,
            'verified_at' => $this->verified_at?->toIso8601String(),
            'media' => $this->profile === null ? [] : CompanyMedia::assets($this->resource, $this->profile),
            'profile' => [...array_replace(array_fill_keys($fields, null), $profile),
                'company_size' => CompanySize::code($this->profile?->size),
                'size_group' => $this->profile?->sizeGroup()?->value,
            ],
        ];
    }
}
