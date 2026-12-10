<?php

namespace App\Http\Resources\Jobs\Candidate;

use App\Enums\Applications\ApplicationStatus;
use App\Models\Jobs\JobListing;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin JobListing */
final class JobCardStateResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $application = $this->whenLoaded('applications', fn ($applications) => $applications->first(), null);

        return [
            'id' => $this->id,
            'is_favorite' => (bool) $this->is_favorite,
            'application' => $application === null ? null : [
                'id' => $application->id,
                'status' => ($application->withdrawn_at !== null ? ApplicationStatus::Withdrawn : $application->recruitmentStatus())->value,
            ],
        ];
    }
}
