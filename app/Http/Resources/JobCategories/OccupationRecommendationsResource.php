<?php

namespace App\Http\Resources\JobCategories;

use App\Models\JobCategories\ReferenceEntry;
use App\Services\JobCategories\ReferenceCatalog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class OccupationRecommendationsResource extends JsonResource
{
    public function __construct(array $data, private readonly ?string $locale, private readonly ?string $fallbackLocale)
    {
        parent::__construct($data);
    }

    public function toArray(Request $request): array
    {
        $data = ['qualification_review' => $this->resource['qualification_review']];
        foreach (['essential_skills', 'optional_skills', 'certifications'] as $key) {
            $data[$key] = $this->resource[$key]->map(fn (ReferenceEntry $entry): array => [
                'id' => (int) ($entry->native_id ?? $entry->id),
                'name' => ReferenceCatalog::label($entry, $this->locale, $this->fallbackLocale),
            ])->all();
        }

        return $data;
    }
}
