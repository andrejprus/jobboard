<?php

namespace App\Http\Resources\Media;

use App\Models\Media\RecruitmentDocument;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin RecruitmentDocument */
final class RecruitmentDocumentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'purpose' => $this->purpose->value,
            'name' => $this->name,
            'mime' => $this->mime,
            'size_bytes' => $this->size_bytes,
            'is_sample' => $this->sample_key !== null,
            'can_update' => $this->getAttribute('can_update'),
            'can_delete' => $this->getAttribute('can_delete'),
            'created_at' => $this->created_at->toISOString(),
            'download_url' => $this->getAttribute('download_url'),
        ];
    }
}
