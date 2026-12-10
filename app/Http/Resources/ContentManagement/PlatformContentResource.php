<?php

namespace App\Http\Resources\ContentManagement;

use App\Http\Resources\Support\ApiDate;
use Illuminate\Http\Request;

final class PlatformContentResource extends PublishedPlatformContentResource
{
    public function toArray(Request $request): array
    {
        return [
            ...parent::toArray($request),
            'id' => $this->id,
            'published_at' => ApiDate::iso($this->published_at),
            'created_at' => ApiDate::iso($this->created_at),
            'updated_at' => ApiDate::iso($this->updated_at),
        ];
    }
}
