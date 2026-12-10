<?php

namespace App\Http\Resources\AtsPipeline;

use App\Http\Resources\Support\ApiDate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class PipelineNoteResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'author_id' => $this->author_id,
            'body' => $this->body,
            'body_document' => $this->body_document === null ? null : json_decode($this->body_document, true, flags: JSON_THROW_ON_ERROR),
            'created_at' => ApiDate::iso($this->created_at),
        ];
    }
}
