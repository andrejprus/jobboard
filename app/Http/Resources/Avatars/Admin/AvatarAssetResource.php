<?php

namespace App\Http\Resources\Avatars\Admin;

use App\Models\Avatars\AvatarAsset;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin AvatarAsset */
final class AvatarAssetResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'key' => $this->key,
            'source' => $this->source,
            'width' => $this->width,
            'height' => $this->height,
            'mime' => $this->mime,
            'assignable' => $this->assignable,
            'assignments_count' => $this->whenHas('assignments_count'),
            'preview_url' => route('audience.admin.avatar-media.preview', ['asset' => $this->id], absolute: false),
        ];
    }
}
