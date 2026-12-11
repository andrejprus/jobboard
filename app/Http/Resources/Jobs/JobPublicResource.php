<?php

namespace App\Http\Resources\Jobs;

use App\Http\Resources\Media\PublicImageResource;
use App\Models\Jobs\JobListing;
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
            'form' => $this->whenNotNull($form),
            'cover_image' => $this->whenLoaded('coverImage', fn ($cover) => $cover->asset ? new PublicImageResource($cover->asset) : null),
            'taxonomy' => $this->whenLoaded('publicTaxonomy', fn ($taxonomy) => $taxonomy
                ->map(fn (array $node) => JobDiscoveryResource::node($node['kind'], $node['entry'], app()->getLocale()))),
        ];
    }

    protected function preservesLegacyScreeningStrings(): bool
    {
        return ! $this->relationLoaded('jobFormDetails') || $this->jobFormDetails === null;
    }
}
