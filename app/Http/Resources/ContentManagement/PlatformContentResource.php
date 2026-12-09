<?php

namespace App\Http\Resources\ContentManagement;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class PlatformContentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            ...array_intersect_key((array) $this->resource, array_flip(['id', 'slug', 'locale', 'title', 'body', 'published_at', 'created_at', 'updated_at'])),
            'body_document' => $this->body_document === null ? null : json_decode($this->body_document, true, flags: JSON_THROW_ON_ERROR),
        ];
    }
}
