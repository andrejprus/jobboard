<?php

namespace App\Http\Resources\Candidate;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CandidatePrivateResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->resource['user']->id,
            'name' => $this->resource['user']->name,
            'email' => $this->resource['user']->email,
            'profile' => $this->resource['profile'] ?: new \stdClass,
            'completion' => $this->resource['completion'],
            'skills' => $this->resource['skills'],
        ];
    }
}
