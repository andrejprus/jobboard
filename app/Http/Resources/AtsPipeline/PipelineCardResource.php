<?php

namespace App\Http\Resources\AtsPipeline;

use App\Http\Resources\Applications\Employer\ApplicationEmployerResource;
use Illuminate\Http\Request;

final class PipelineCardResource extends ApplicationEmployerResource
{
    public function toArray(Request $request): array
    {
        return [...parent::toArray($request), 'allowed_stage_keys' => $this->resource->getAttribute('allowed_stage_keys')];
    }
}
