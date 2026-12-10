<?php

namespace App\Http\Resources\AtsPipeline;

use App\Http\Resources\Applications\Employer\ApplicationEmployerResource;
use Illuminate\Http\JsonResponse;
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
            'professional_profile' => $this->resource['professional_profile'],
            'interviews' => $this->resource['interviews']->map(fn ($interview) => [
                'id' => $interview->id, 'status' => $interview->status->value, 'format' => $interview->format->value,
                'starts_at' => $interview->starts_at->toIso8601String(), 'ends_at' => $interview->ends_at->toIso8601String(),
            ])->all(),
            'current_stage' => new PipelineStageResource($this->resource['current_stage']),
            'stages' => PipelineStageResource::collection($this->resource['stages']),
            'allowed_stage_keys' => $this->resource['allowed_stage_keys'],
            'can_manage' => $this->resource['can_manage'],
            'can_write_notes' => $this->resource['can_write_notes'],
            'can_score' => $this->resource['can_score'],
            'can_view_offers' => $this->resource['can_view_offers'],
        ];
    }

    public function withResponse(Request $request, JsonResponse $response): void
    {
        $response->header('Cache-Control', 'private, no-store');
    }
}
