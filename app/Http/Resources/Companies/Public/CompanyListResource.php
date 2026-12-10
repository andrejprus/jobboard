<?php

namespace App\Http\Resources\Companies\Public;

use App\Models\Companies\Company;
use App\Services\JobCategories\ReferenceCatalog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Company */
class CompanyListResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'description' => $this->description,
            'website' => $this->website,
            'logo' => $this->logo,
            'verified' => $this->verified_at !== null,
            'jobs_count' => $this->whenCounted('jobs'),
            'directory' => $this->whenHas('directory_profile_id', fn () => $this->directory()),
        ];
    }

    private function directory(): ?array
    {
        if ($this->getAttribute('directory_profile_id') === null) {
            return null;
        }

        return [
            'short_description' => $this->getAttribute('directory_description'),
            'industry' => $this->localizedName('industry') ?? $this->getAttribute('directory_industry'),
            'size' => $this->getAttribute('directory_size'),
            'country_code' => $this->getAttribute('directory_country_code'),
            'country' => $this->localizedName('country'),
        ];
    }

    private function localizedName(string $field): ?string
    {
        $name = $this->getAttribute('directory_'.$field.'_name');

        return $name === null ? null : ReferenceCatalog::label(
            (object) ['name' => $name, 'labels' => $this->getAttribute('directory_'.$field.'_labels')],
            app()->getLocale(),
            config('app.fallback_locale'),
        );
    }
}
