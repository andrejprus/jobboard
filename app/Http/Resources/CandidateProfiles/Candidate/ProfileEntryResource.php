<?php

namespace App\Http\Resources\CandidateProfiles\Candidate;

use App\Models\CandidateProfiles\ProfileEntry;
use App\Services\CandidateProfiles\ProfileAssets;
use App\Support\CandidateProfiles\ProfileInput;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ProfileEntry */
class ProfileEntryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'details' => ProfileInput::entryProjection($this->type, $this->data),
            'sort_order' => $this->sort_order,
            'employment_type_label' => $this->when($this->type === 'work', fn () => $this->getAttribute('employment_type_label')),
            'skills' => $this->whenLoaded('skillOptions', fn ($skills) => $skills->all()),
            'catalog_labels' => $this->whenHas('catalog_labels'),
            'evidence' => $this->whenHas('evidence_options'),
            'assets' => $this->type === 'portfolio' ? ProfileAssets::portfolioProjection($this->resource, 'candidate')['assets'] : [],
            'document_url' => isset($this->data['document_path'])
                ? route('audience.candidate.profile.entries.document', ['id' => $this->id], false)
                : null,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
