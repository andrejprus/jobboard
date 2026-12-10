<?php

namespace App\Http\Resources\AtsPipeline;

use App\Services\AtsPipeline\RecruitmentStage;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class PipelineStageResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'key' => $this->resource['key'],
            'name' => $this->resource['name'],
            'public_status' => $this->resource['public_status']?->value,
            'status_key' => RecruitmentStage::statusKey($this->resource['key'], $this->resource['public_status']),
        ];
    }
}
