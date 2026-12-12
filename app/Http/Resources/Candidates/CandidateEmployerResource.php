<?php

namespace App\Http\Resources\Candidates;

use App\Enums\Applications\ApplicationStatus;
use Illuminate\Http\Request;

/**
 * @property-read bool $is_favorite
 */
final class CandidateEmployerResource extends CandidateDetailResource
{
    public function __construct(mixed $resource, private readonly int $companyId)
    {
        parent::__construct($resource);
    }

    public function toArray(Request $request): array
    {
        $profile = $this->profileData();

        return [
            ...$this->summary($profile, 'employer', $this->companyId, includeDocuments: true),
            'email' => $this->when($this->allowsField('email'), fn () => $profile['contact_email'] ?? $this->email),
            'contacts' => $this->contacts($profile, employer: true),
            'is_favorite' => (bool) $this->is_favorite,
            'interactions' => $this->whenLoaded('companyApplications', fn ($applications) => $applications
                ->map(fn ($application) => [
                    'id' => $application->id,
                    'job_id' => $application->job_id,
                    'job_title' => $application->relationLoaded('job') ? $application->job?->title : null,
                    'status' => ($application->withdrawn_at ? ApplicationStatus::Withdrawn : $application->status)->value,
                    'created_at' => $application->created_at?->toIso8601String(),
                ])->all()),
            'preferences' => $this->preferences($profile),
            'job_search_status' => $this->when($this->allowsField('job_search_status'), fn () => $profile['job_preferences']['job_search_status'] ?? null),
            ...$this->details('employer', $this->companyId),
        ];
    }
}
