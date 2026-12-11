<?php

namespace App\Http\Resources\Seo;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class SeoIndexingRetryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return ['queued' => $this->resource];
    }
}
