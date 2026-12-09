<?php

namespace App\Http\Resources\Candidates;

use App\Data\Candidates\CandidateMatches;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class CandidateMatchResource extends JsonResource
{
    public static $wrap = null;

    public function __construct(CandidateMatches $resource)
    {
        parent::__construct($resource);
    }

    public function toArray(Request $request): array
    {
        $job = $this->resource->job;

        return [
            'job' => $job->only(['id', 'title', 'slug']),
            'criteria' => ['listed_skills' => $job->skills->map->only(['id', 'name'])->values(), 'basis' => 'documented_skills_overlap'],
            'candidates' => $this->resource->candidates->through(
                fn ($candidate) => new CandidateDirectoryResource($candidate, companyId: $this->resource->company->id),
            ),
        ];
    }
}
