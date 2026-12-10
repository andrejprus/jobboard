<?php

namespace App\Http\Resources\Candidates;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class SavedCandidateSearchResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'filters' => $this->search_criteria ?? [],
            'skills' => $this->whenLoaded('skills', fn ($skills) => $skills->map->only(['id', 'name'])->all()),
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}
