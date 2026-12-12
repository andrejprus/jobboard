<?php

namespace App\Http\Resources\JobCategories\Admin;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class TaxonomyQualityResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'counts' => $this->resource['counts'],
            'problems' => $this->resource['problems'],
            'locales' => $this->resource['locales'],
            'translations' => $this->resource['translations'],
            'dataset' => $this->resource['dataset'],
        ];
    }
}
