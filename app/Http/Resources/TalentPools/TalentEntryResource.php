<?php

namespace App\Http\Resources\TalentPools;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class TalentEntryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $row = $this->resource;

        return [
            'id' => $row->id, 'application_id' => $row->application_id, 'candidate_name' => $row->candidate_name,
            'tags' => json_decode($row->tags ?? '[]', true, flags: JSON_THROW_ON_ERROR), 'note' => $row->note,
            'processing_basis' => $row->processing_basis, 'retain_until' => $row->retain_until, 'remind_at' => $row->remind_at,
        ];
    }
}
