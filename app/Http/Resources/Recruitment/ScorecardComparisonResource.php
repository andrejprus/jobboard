<?php

namespace App\Http\Resources\Recruitment;

use App\Http\Resources\Support\UnwrappedResource;
use Illuminate\Http\Request;

final class ScorecardComparisonResource extends UnwrappedResource
{
    public function toArray(Request $request): array
    {
        return [
            'data' => ScorecardResource::collection($this->resource['scores']),
            'template' => new ScorecardTemplateResource($this->resource['template']),
        ];
    }
}
