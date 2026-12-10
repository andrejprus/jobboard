<?php

namespace App\Http\Resources\ContentManagement;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PublishedPlatformContentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'slug' => $this->slug,
            'locale' => $this->locale,
            'title' => $this->title,
            'body' => $this->body,
            'body_document' => $this->body_document === null ? null : json_decode($this->body_document, true, flags: JSON_THROW_ON_ERROR),
            'version' => $this->when(isset($this->version), fn () => $this->version),
        ];
    }
}
