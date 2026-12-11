<?php

namespace App\Http\Resources\Companies\Public;

use App\Models\Companies\Company;
use App\Models\Companies\CompanyProfile;
use App\Services\Companies\PublicCompanyContent;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Company */
class CompanyListResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $profile = $this->relationLoaded('publicProfile') ? $this->publicProfile : null;

        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'description' => PublicCompanyContent::description($this->resource),
            'website' => $profile?->discloses('company_contact_details') === false ? null : $this->website,
            'logo' => $this->logo,
            'verified' => $this->verified_at !== null,
            'jobs_count' => $this->whenCounted('jobs'),
            'directory' => $this->whenHas('directory_company_id', fn () => $profile ? $this->directory($profile) : null),
            'branding' => $this->whenHas('directory_company_id', fn () => $profile ? $this->branding($profile) : null),
        ];
    }

    private function directory(CompanyProfile $profile): array
    {
        $location = $profile->discloses('headquarters_address');
        $headquarters = $location ? PublicCompanyContent::offices($this->resource)->first() : null;
        $business = $profile->discloses('business_information');

        return [
            'short_description' => $business ? $profile->translated('short_description', app()->getLocale(), $profile->short_description) : null,
            'industry' => $business ? (PublicCompanyContent::relationLabel($profile, 'industryReference') ?? $profile->industry) : null,
            'size' => $profile->discloses('employees_count') ? $profile->size : null,
            'country_code' => $location ? ($headquarters->country->code ?? $profile->country_code) : null,
            'country' => $location ? (($headquarters === null ? null : PublicCompanyContent::relationLabel($headquarters, 'country'))
                ?? PublicCompanyContent::relationLabel($profile, 'countryReference')) : null,
        ];
    }

    private function branding(CompanyProfile $profile): array
    {
        $business = $profile->discloses('business_information');
        $headquarters = PublicCompanyContent::offices($this->resource)->first();
        $selections = $business && $this->relationLoaded('catalogSelections') ? $this->catalogSelections : collect();
        $pick = static fn (string $kind): array => $selections->where('kind', $kind)->take(2)
            ->map(static fn ($entry): ?string => PublicCompanyContent::relationLabel($entry, 'reference'))
            ->filter()->values()->all();

        return [
            'tagline' => $business ? $profile->translated('tagline', app()->getLocale(), $profile->tagline) : null,
            'city' => $profile->discloses('headquarters_address')
                ? (($headquarters === null ? null : PublicCompanyContent::relationLabel($headquarters, 'city'))
                    ?? PublicCompanyContent::relationLabel($profile, 'cityReference')) : null,
            'size_group' => $profile->discloses('employees_count') ? $profile->sizeGroup()?->value : null,
            'company_type' => $business ? $profile->company_type?->value : null,
            'work_modes' => $business ? $profile->work_modes ?? [] : [],
            'benefits' => $pick('benefits'),
            'technologies' => $pick('technologies'),
        ];
    }
}
