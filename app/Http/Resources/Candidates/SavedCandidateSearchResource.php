<?php

namespace App\Http\Resources\Candidates;

use App\Models\Notifications\ResumeAlert;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ResumeAlert */
final class SavedCandidateSearchResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'filters' => $this->search_criteria ?? [],
            'filter_labels' => $this->whenLoaded('filterLabels'),
            'skills' => $this->whenLoaded('skills', fn ($skills) => $skills->map->only(['id', 'name'])->all()),
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}
