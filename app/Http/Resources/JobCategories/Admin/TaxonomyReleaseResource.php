<?php

namespace App\Http\Resources\JobCategories\Admin;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class TaxonomyReleaseResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'version' => $this->resource['version'],
            'checksum' => $this->resource['checksum'],
            'editorial_checksum' => $this->resource['editorial_checksum'],
            'installed' => $this->resource['installed'],
            'concepts' => $this->resource['concepts'],
        ];
    }
}
