<?php

namespace App\Http\Resources\Seo;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;

final class SeoIndexingProcessResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return Arr::only($this->resource, ['claimed', 'sent', 'scheduled', 'failed', 'skipped', 'reason']);
    }
}
