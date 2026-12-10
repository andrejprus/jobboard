<?php

namespace App\Http\Resources\Recruitment;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;

final class JobRecruitmentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return Arr::only($this->resource, [
            'assigned_to', 'priority', 'openings', 'hired', 'remaining', 'saves', 'interviews', 'offers', 'can_manage',
        ]);
    }
}
