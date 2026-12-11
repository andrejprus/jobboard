<?php

namespace App\Http\Resources\Seo;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;

final class SeoProviderInspectionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return Arr::only($this->resource, [
            'status', 'url', 'verdict', 'coverage_state', 'indexing_state', 'robots_state', 'fetch_state',
            'last_crawl', 'google_canonical', 'user_canonical',
        ]);
    }
}
