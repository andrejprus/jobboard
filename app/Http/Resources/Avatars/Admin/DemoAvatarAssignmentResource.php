<?php

namespace App\Http\Resources\Avatars\Admin;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class DemoAvatarAssignmentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'avatar' => $this->whenLoaded('avatarAsset', fn () => new AvatarAssetResource($this->avatarAsset)),
        ];
    }
}
