<?php

namespace App\Http\Resources\JobCategories;

use App\Models\JobCategories\ProfessionSuggestion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ProfessionSuggestion */
final class ProfessionSuggestionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $catalog = $this->whenLoaded('catalogDetails', default: []);

        return [
            'id' => $this->id,
            'company_id' => $this->company_id,
            'profession_name' => $this->profession_name,
            'category_id' => $this->category_id,
            'subcategory_id' => $this->subcategory_id,
            'description' => $this->description,
            'alternative_names' => $this->alternative_names,
            'suggested_skills' => $this->suggested_skills,
            'locale' => $this->locale,
            'justification' => $this->justification,
            'status' => $this->status->value,
            'profession_id' => $catalog['profession_id'] ?? null,
            'review_note' => $this->review_note,
            'created_at' => $this->created_at?->toISOString(),
            'reviewed_at' => $this->reviewed_at?->toISOString(),
            'category_label' => $catalog['category_label'] ?? null,
            'subcategory_label' => $catalog['subcategory_label'] ?? null,
            'possible_duplicates' => $catalog['possible_duplicates'] ?? [],
        ];
    }

    public function withResponse(Request $request, JsonResponse $response): void
    {
        $response->header('Cache-Control', 'private, no-store');
    }
}
