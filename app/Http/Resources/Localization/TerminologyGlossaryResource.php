<?php

namespace App\Http\Resources\Localization;

use App\Models\Localization\GlossaryEntry;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @property GlossaryEntry $resource */
final class TerminologyGlossaryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->resource->id,
            'source_locale' => $this->resource->source_locale,
            'target_locale' => $this->resource->target_locale,
            'source_term' => $this->resource->source_term,
            'preferred_translation' => $this->resource->preferred_translation,
            'context' => $this->resource->context,
            'notes' => $this->resource->notes,
            'alternatives' => $this->resource->alternatives,
            'forbidden' => $this->resource->forbidden,
            'is_required' => $this->resource->is_required,
        ];
    }
}
