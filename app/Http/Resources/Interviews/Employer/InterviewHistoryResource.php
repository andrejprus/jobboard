<?php

namespace App\Http\Resources\Interviews\Employer;

use App\Http\Resources\Support\ApiDate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class InterviewHistoryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $details = json_decode($this->details ?? '{}', true, flags: JSON_THROW_ON_ERROR);

        return [
            'id' => (int) $this->id, 'action' => $this->action,
            'created_at' => ApiDate::iso($this->created_at), 'actor' => $this->actor,
            'status' => $details['status'] ?? null, 'timezone' => $details['timezone'] ?? null,
            'starts_at' => $details['starts_at'] ?? null, 'ends_at' => $details['ends_at'] ?? null,
            'previous_starts_at' => $details['previous_starts_at'] ?? null, 'previous_ends_at' => $details['previous_ends_at'] ?? null,
            'proposed_at' => $details['proposed_at'] ?? null,
        ];
    }
}
