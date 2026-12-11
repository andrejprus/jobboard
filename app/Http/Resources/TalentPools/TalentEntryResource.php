<?php

namespace App\Http\Resources\TalentPools;

use App\Http\Resources\Support\ApiDate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class TalentEntryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $row = $this->resource;

        return [
            'id' => $row->id, 'application_id' => $row->application_id, 'candidate_name' => $row->candidate_name,
            'candidate_avatar_url' => $this->whenNotNull($row->candidate_avatar_url ?? null),
            'tags' => $row->tags ?? [], 'note' => $row->note,
            'note_document' => $this->whenNotNull($row->note_document),
            'processing_basis' => $row->processing_basis,
            'retain_until' => ApiDate::iso($row->retain_until),
            'remind_at' => ApiDate::iso($row->remind_at),
        ];
    }
}
