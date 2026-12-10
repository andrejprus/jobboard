<?php

namespace App\Http\Resources\Candidates;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class CandidateInvitationResource extends JsonResource
{
    public function __construct(private readonly int $candidateId, private readonly int $jobId)
    {
        parent::__construct(null);
    }

    public function toArray(Request $request): array
    {
        return ['candidate_id' => $this->candidateId, 'job_id' => $this->jobId];
    }
}
