<?php

namespace App\Http\Resources\Settings\Sections;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class JobDetailSectionsResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return ['revision' => $this->resource->revision, 'sections' => $this->resource->sections];
    }
}
