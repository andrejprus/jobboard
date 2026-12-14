<?php

namespace App\Http\Resources\AtsPipeline;

use App\Http\Resources\Support\ApiDate;
use App\Models\AtsPipeline\RecruitmentNote;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin RecruitmentNote */
final class PipelineNoteResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'author_id' => $this->author_id,
            'author' => $this->whenNotNull($this->resource->author ?? null),
            'body' => $this->body,
            'body_document' => $this->body_document,
            'created_at' => ApiDate::iso($this->created_at),
        ];
    }
}
