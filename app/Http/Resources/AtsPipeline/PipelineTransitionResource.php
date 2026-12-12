<?php

namespace App\Http\Resources\AtsPipeline;

use App\Models\AtsPipeline\RecruitmentStageTransition;
use App\Http\Resources\Support\ApiDate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin RecruitmentStageTransition */
final class PipelineTransitionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'actor_id' => $this->actor_id,
            'actor' => $this->whenNotNull($this->resource->actor ?? null),
            'from_stage' => $this->from_stage,
            'to_stage' => $this->to_stage,
            'public_status' => $this->public_status,
            'closing_reason_code' => $this->when(isset($this->closing_reason_code), $this->closing_reason_code ?? null),
            'closing_reason_name' => $this->when(isset($this->closing_reason_name), $this->closing_reason_name ?? null),
            'created_at' => ApiDate::iso($this->created_at),
        ];
    }
}
