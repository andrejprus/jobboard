<?php

namespace App\Http\Resources\TranslationManagement;

use App\Http\Resources\Support\ApiDate;
use App\Models\TranslationManagement\TranslationRevision;
use App\Services\Avatars\AvatarUrls;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @property TranslationRevision $resource */
final class TranslationRevisionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $revision = $this->resource;

        return [
            'locale' => $revision->locale,
            'key' => $revision->key,
            'text' => $revision->text,
            'previous_text' => $revision->previous_text,
            'status' => $revision->status->value,
            'previous_status' => $revision->previous_status->value,
            'source' => $revision->source->value,
            'source_hash' => $revision->source_hash,
            'revision' => $revision->revision,
            'comment' => $revision->comment,
            'updated_at' => ApiDate::iso($revision->created_at),
            'updated_by' => $revision->actor_id,
            'author' => $this->whenLoaded('author', fn ($author) => AvatarUrls::identity($author)),
            'reviewed_by' => $revision->reviewer_id,
            'published_at' => ApiDate::iso($revision->published_at),
        ];
    }
}
