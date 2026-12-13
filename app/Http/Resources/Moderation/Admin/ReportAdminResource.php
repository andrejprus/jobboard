<?php

namespace App\Http\Resources\Moderation\Admin;

use App\Enums\Moderation\ReportTarget;
use App\Models\Companies\Company;
use App\Models\Jobs\JobListing;
use App\Models\Messaging\Message;
use App\Models\Moderation\Report;
use App\Models\Users\User;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Report
 *
 * @property-read int|null $assignee_id
 */
final class ReportAdminResource extends JsonResource
{
    private ?array $history = null;

    public function withHistory(array $history): self
    {
        $this->history = $history;

        return $this;
    }

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'target_type' => match (Relation::getMorphedModel($this->reportable_type)) {
                JobListing::class => ReportTarget::Job->value,
                Company::class => ReportTarget::Company->value,
                User::class => ReportTarget::Candidate->value,
                Message::class => ReportTarget::Message->value,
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
            'history' => $this->when($this->history !== null, $this->history),
        ];
    }
}
