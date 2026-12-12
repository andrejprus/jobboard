<?php

namespace App\Http\Resources\SavedSearches\Candidate;

use App\Models\SavedSearches\SavedSearch;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin SavedSearch */
class SavedSearchResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'filters' => (object) $this->filters,
            'filter_labels' => $this->whenLoaded('filterLabels'),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
