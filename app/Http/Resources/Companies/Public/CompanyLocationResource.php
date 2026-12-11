<?php

namespace App\Http\Resources\Companies\Public;

use App\Models\Companies\CompanyOffice;
use App\Services\Companies\PublicCompanyContent;
use App\Services\JobCategories\ReferenceCatalog;
use BackedEnum;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin CompanyOffice */
final class CompanyLocationResource extends JsonResource
{
    public function __construct(CompanyOffice $office, private readonly bool $publishContacts = false)
    {
        parent::__construct($office);
    }

    public function toArray(Request $request): array
    {
        $type = $this->getAttribute('location_type');

        return [
            'id' => $this->id,
            'name' => $this->name,
            'location_type' => $type instanceof BackedEnum ? $type->value : $type,
            'country_code' => $this->whenLoaded('country', fn ($country) => $country->code),
            'country' => PublicCompanyContent::relationLabel($this->resource, 'country'),
            'region' => PublicCompanyContent::relationLabel($this->resource, 'region'),
            'city' => PublicCompanyContent::relationLabel($this->resource, 'city'),
            'address' => PublicCompanyContent::officeAddress($this->resource),
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'description' => $this->description,
            'opening_hours' => $this->opening_hours,
            'accessibility_description' => $this->accessibility_description,
            'facilities' => $this->whenLoaded('publishedFacilities', fn ($items) => $items->map(fn ($facility) => [
                'id' => $facility->id, 'label' => ReferenceCatalog::label($facility, app()->getLocale(), config('app.fallback_locale')),
                'icon' => $facility->icon_code,
            ])->all(), []),
            'phone' => $this->when($this->publishContacts, $this->phone),
            'email' => $this->when($this->publishContacts, $this->email),
            'is_headquarters' => (bool) $this->is_headquarters,
        ];
    }
}
