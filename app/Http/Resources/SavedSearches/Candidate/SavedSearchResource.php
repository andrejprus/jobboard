<?php

namespace App\Http\Resources\SavedSearches\Candidate;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SavedSearchResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'filters' => (object) $this->filters,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
