<?php

namespace App\Http\Resources\ContentManagement;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property-read string $slug
 * @property-read string $locale
 * @property-read string $title
 * @property-read string $body
 * @property-read string|null $body_document
 * @property-read int|null $version
 */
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
