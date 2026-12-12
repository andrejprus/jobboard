<?php

namespace App\Http\Resources\Candidates;

use App\Data\Candidates\CandidateMatches;
use App\Http\Resources\Support\UnwrappedResource;
use App\Services\CandidateMatching\CandidateMatchEvidence;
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
        $skills = CandidateMatchEvidence::listedSkills($job);

        return [
            'job' => $job->only(['id', 'title', 'slug']),
            'criteria' => [
                'listed_skills' => array_map(static fn (int $id, string $name) => compact('id', 'name'), array_keys($skills), $skills),
                'basis' => CandidateMatchEvidence::target($job) ? 'occupation_and_skills' : 'documented_skills_overlap',
            ],
            'candidates' => new CandidateDirectoryPageResource($this->resource->candidates, $this->resource->company->id),
        ];
    }

    public function withResponse(Request $request, JsonResponse $response): void
    {
        $response->header('Cache-Control', 'private, no-store');
    }
}
