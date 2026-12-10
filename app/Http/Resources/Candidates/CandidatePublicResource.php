<?php

namespace App\Http\Resources\Candidates;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class CandidatePublicResource extends CandidateDetailResource
{
    public function toArray(Request $request): array
    {
        $profile = $this->profileData();
        $contacts = $this->contacts($profile, employer: false);
        $preferences = $this->preferences($profile, salaryOnly: true);

        return [
            ...$this->summary($profile, 'public', null, includeDocuments: true),
            'email' => $this->when($this->allowsField('email') && ! empty($profile['contact_email']), fn () => $profile['contact_email']),
            'contacts' => $this->when($contacts !== [], $contacts),
            'preferences' => $this->when($preferences !== [], $preferences),
            'job_search_status' => $this->when($this->allowsField('job_search_status'), fn () => $profile['job_preferences']['job_search_status'] ?? null),
            ...$this->details('public', null),
        ];
    }

    public function withResponse(Request $request, JsonResponse $response): void
    {
        parent::withResponse($request, $response);
        $response->header('X-Robots-Tag', 'noindex, nofollow');
    }
}
