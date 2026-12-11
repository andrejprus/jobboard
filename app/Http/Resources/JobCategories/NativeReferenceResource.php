<?php

namespace App\Http\Resources\JobCategories;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class NativeReferenceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->resource['id'],
            'name' => $this->resource['name'],
            'slug' => $this->resource['slug'],
            'icon' => $this->resource['icon'] ?? null,
        ];
    }
}
