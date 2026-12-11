<?php

namespace App\Http\Resources\CompanyTeams;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;

final class TeamActivityResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $entry = $this->resource;

        return [
            'id' => $entry->id,
            'action' => $entry->action,
            'actor' => $entry->actor,
            'actor_avatar_url' => $this->whenNotNull($entry->actor_avatar_url ?? null),
            'subject' => $entry->subject,
            'subject_type' => $entry->subject_type,
            'subject_id' => $entry->subject_id,
            'changes' => $entry->details,
            'created_at' => Carbon::parse($entry->created_at)->toIso8601String(),
        ];
    }
}
