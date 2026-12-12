<?php

namespace App\Http\Resources\Resumes\Candidate;

use App\Models\Resumes\Resume;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Resume */
class ResumeResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'language' => $this->language,
            'visibility' => $this->visibility->canonical()->value,
            'is_primary' => $this->is_primary,
            'is_default' => $this->is_primary,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
            'grants' => $this->whenLoaded('grants', fn ($grants) => $grants->map(fn ($grant) => [
                'id' => $grant->id,
                'company' => $grant->relationLoaded('company') ? $grant->company?->only(['id', 'name']) : null,
                'version_id' => $grant->resume_version_id,
                'created_at' => $grant->created_at?->toIso8601String(),
            ])),
            'versions' => $this->whenLoaded('versions', fn ($versions) => $versions
                ->map(fn ($version) => new ResumeVersionResource($version, $this->id))->all()),
        ];
    }
}
