<?php

namespace App\Http\Resources\Candidates\Admin;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class CandidateAdminDetailResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            ...(new CandidateAdminResource($this->resource['candidate']))->resolve($request),
            'history' => $this->resource['history'],
        ];
    }
}
