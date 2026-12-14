<?php

namespace App\Http\Resources\ContentManagement;

use App\Http\Resources\Support\ApiDate;
use App\Models\ContentManagement\PlatformContentRevision;
use Illuminate\Http\Request;

/** @mixin PlatformContentRevision */
final class PlatformContentRevisionResource extends PublishedPlatformContentResource
{
    public function toArray(Request $request): array
    {
        return [
            ...parent::toArray($request),
            'version' => $this->version,
            'status' => $this->status->value,
            'actor_id' => $this->actor_id,
            'created_at' => ApiDate::iso($this->created_at),
            'published_at' => ApiDate::iso($this->published_at),
        ];
    }
}
