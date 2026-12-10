<?php

namespace App\Http\Resources\CandidateProfiles\Candidate;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class ProfileOrderResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return ['saved' => $this->resource];
    }
}
