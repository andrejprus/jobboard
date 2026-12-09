<?php

namespace App\Http\Resources\Jobs\Admin;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class JobAdminDetailsResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            ...(new JobAdminResource($this->resource))->resolve($request),
            'description' => $this->description,
            'description_document' => $this->jobFormDetails?->publicProjection($this->description)['description'] ?? null,
            'history' => $this->resource->getAttribute('adminHistory'),
        ];
    }
}
