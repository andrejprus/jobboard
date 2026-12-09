<?php

namespace App\Http\Resources\Admin;

use App\Models\Company;
use App\Models\JobListing;
use App\Models\Message;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class ReportAdminResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'target_type' => match ($this->reportable_type) {
                JobListing::class => 'job',
                Company::class => 'company',
                User::class => 'candidate',
                Message::class => 'message',
                default => 'unknown',
            },
            'target_id' => $this->reportable_id,
            'reporter_id' => $this->reporter_id,
            'reason' => $this->reason->value,
            'details' => $this->details,
            'status' => $this->status->value,
            'priority' => $this->priority ?? 'normal',
            'assignee_id' => $this->assignee_id,
            'resolved_by' => $this->resolved_by,
            'resolved_at' => $this->resolved_at?->toISOString(),
            'resolution_note' => $this->resolution_note,
            'created_at' => $this->created_at?->toISOString(),
        ];
    }
}
