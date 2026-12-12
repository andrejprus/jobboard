<?php

namespace App\Http\Resources\Interviews\Employer;

use App\Models\Notifications\RecruitmentActivity;
use App\Http\Resources\Support\ApiDate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin RecruitmentActivity */
final class InterviewHistoryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $details = $this->details ?? [];

        return [
            'id' => (int) $this->id, 'action' => $this->action,
            'created_at' => ApiDate::iso($this->created_at), 'actor' => $this->actor_name,
            'status' => $details['status'] ?? null, 'timezone' => $details['timezone'] ?? null,
            'starts_at' => $details['starts_at'] ?? null, 'ends_at' => $details['ends_at'] ?? null,
            'previous_starts_at' => $details['previous_starts_at'] ?? null, 'previous_ends_at' => $details['previous_ends_at'] ?? null,
            'proposed_at' => $details['proposed_at'] ?? null,
        ];
    }
}
