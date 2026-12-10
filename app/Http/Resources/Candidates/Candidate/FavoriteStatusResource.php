<?php

namespace App\Http\Resources\Candidates\Candidate;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class FavoriteStatusResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return ['is_favorite' => $this->resource];
    }
}
