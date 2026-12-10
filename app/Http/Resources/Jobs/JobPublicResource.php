<?php

namespace App\Http\Resources\Jobs;

use App\Models\Jobs\JobListing;
use App\Support\Jobs\ScreeningQuestions;
use Illuminate\Http\Request;

class JobPublicResource extends JobListResource
{
    protected bool $includeCard = false;

    public function __construct(JobListing $job, bool $includeUnverifiedCompany = false)
    {
        parent::__construct($job);
        $this->includeUnverifiedCompany = $includeUnverifiedCompany;
    }

    public function toArray(Request $request): array
    {
        $data = parent::toArray($request);
        $form = $this->relationLoaded('jobFormDetails') ? $this->jobFormDetails?->publicProjection($this->description) : null;

        return [
            ...$data,
            'is_public' => $this->when(array_key_exists('moderation_status', $this->getAttributes()), fn () => $this->isPubliclyVisible()),
            'accepts_applications' => $this->when(array_key_exists('moderation_status', $this->getAttributes()),
                fn () => $this->acceptsApplications($form['conditions']['application_deadline'] ?? null)),
            'screening_questions' => $form !== null ? ScreeningQuestions::publicDefinition($data['screening_questions']) : $data['screening_questions'],
            'form' => $this->whenNotNull($form),
            'taxonomy' => $this->whenLoaded('publicTaxonomy', fn ($taxonomy) => $taxonomy
                ->map(fn (array $node) => JobDiscoveryResource::node($node['kind'], $node['entry'], app()->getLocale()))),
        ];
    }
}
