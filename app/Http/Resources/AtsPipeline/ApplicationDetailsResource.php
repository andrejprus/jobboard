<?php

namespace App\Http\Resources\AtsPipeline;

use App\Http\Resources\Applications\Employer\ApplicationEmployerResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class ApplicationDetailsResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        ['application' => $record, 'has_resume' => $hasResume, 'notes' => $notes, 'history' => $history] = $this->resource;

        return [
            ...(new ApplicationEmployerResource($record))->resolve($request),
            'cover_letter' => $record->cover_letter,
            'cover_letter_document' => $record->cover_letter_document,
            'has_resume' => $hasResume,
            'answers' => $record->screening_answers ?? [],
            'closing_reason' => $record->closing_reason,
            'closing_reason_code' => $this->when(isset($record->closing_reason_code), $record->closing_reason_code),
            'closing_reason_name' => $this->when(isset($record->closing_reason_name), $record->closing_reason_name),
            'notes' => PipelineNoteResource::collection($notes),
            'history' => PipelineTransitionResource::collection($history),
            'can_manage' => $this->resource['can_manage'],
            'can_write_notes' => $this->resource['can_write_notes'],
            'can_score' => $this->resource['can_score'],
            'can_view_offers' => $this->resource['can_view_offers'],
        ];
    }
}
