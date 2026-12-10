<?php

namespace App\Http\Resources\Candidates;

use Illuminate\Http\Request;

final class CandidateListResource extends CandidateDirectoryResource
{
    public function __construct(mixed $resource, private readonly int $companyId)
    {
        parent::__construct($resource);
    }

    public function toArray(Request $request): array
    {
        $profile = $this->profileData();

        return [
            ...$this->summary($profile, 'employer', $this->companyId),
            'email' => $this->when($this->allowsField('email'), fn () => $profile['contact_email'] ?? $this->email),
            'matching' => $this->whenLoaded('matchEvidence'),
            'skills_count' => $this->whenCounted('skills', intval(...)),
        ];
    }
}
