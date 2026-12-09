<?php

namespace App\Http\Resources\Jobs\Candidate;

use App\Http\Resources\Jobs\JobResource;
use Illuminate\Http\Request;

class DiscoveryJobResource extends JobResource
{
    public function toArray(Request $request): array
    {
        return [
            ...parent::toArray($request),
            'is_favorite' => (bool) $this->is_favorite,
            'matching_skills' => $this->when(isset($this->matching_skills), $this->matching_skills),
        ];
    }
}
