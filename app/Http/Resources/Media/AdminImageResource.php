<?php

namespace App\Http\Resources\Media;

use App\Models\Media\MediaAsset;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin MediaAsset */
final class AdminImageResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'size_bytes' => $this->size_bytes,
            'alt_text' => (object) ($this->alt_text ?? []),
            'source' => $this->source,
            'license' => $this->license,
            'usage' => $this->whenCounted('attachments'),
            'can_delete' => $this->source === 'administrator' && $this->attachments_count === 0,
            'image' => new PublicImageResource($this->resource),
        ];
    }
}
