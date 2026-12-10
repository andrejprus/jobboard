<?php

namespace App\Http\Resources\Candidates;

use App\Data\Candidates\CandidateMatches;
use App\Http\Resources\Support\UnwrappedResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class CandidateMatchResource extends UnwrappedResource
{
    public function __construct(CandidateMatches $resource)
    {
        parent::__construct($resource);
    }

    public function toArray(Request $request): array
    {
        $job = $this->resource->job;

        return [
            'job' => $job->only(['id', 'title', 'slug']),
            'criteria' => [
                'listed_skills' => $job->relationLoaded('skills') ? $job->skills->map->only(['id', 'name'])->values()->all() : [],
                'basis' => 'documented_skills_overlap',
            ],
            'candidates' => new CandidateDirectoryPageResource($this->resource->candidates, $this->resource->company->id),
        ];
    }

    public function withResponse(Request $request, JsonResponse $response): void
    {
        $response->header('Cache-Control', 'private, no-store');
    }
}
