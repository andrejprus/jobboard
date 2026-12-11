<?php

namespace App\Http\Resources\CompanyTeams;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class TeamAssignmentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $entry = $this->resource;

        return [
            'application_id' => $entry->application_id,
            'candidate_name' => $entry->candidate_name,
            'candidate_avatar_url' => $this->whenNotNull($entry->candidate_avatar_url ?? null),
            'job_title' => $entry->job_title,
        ];
    }
}
