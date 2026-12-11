<?php

namespace App\Actions\Users;

use App\Enums\Users\PrivacyRequestStatus;
use App\Exceptions\ApiProblem;
use App\Models\Users\CandidatePrivacyRequest;
use App\Models\Users\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;
use stdClass;

final readonly class ReviewPrivacyRequest
{
    public function __construct(private AuditLogger $audit) {}

    public function handle(User $actor, int $requestId, PrivacyRequestStatus $status, string $note): stdClass
    {
        if (! PrivacyRequestStatus::Pending->canTransitionTo($status)) {
            throw new InvalidArgumentException('A privacy review must approve or reject the request.');
        }

        return DB::transaction(function () use ($actor, $requestId, $status, $note): stdClass {
            Gate::forUser($actor)->authorize('admin.users.export');
            $query = CandidatePrivacyRequest::query()->whereKey($requestId);
            $entry = $query->firstOrFail();
            $changed = (clone $query)->where('status', PrivacyRequestStatus::Pending->value)->update([
                'status' => $status->value, 'resolved_by' => $actor->id,
                'resolution_note' => $note, 'updated_at' => now(),
            ]);
            ApiProblem::unless($changed === 1, 409, 'admin_validation.privacy_request_already_resolved');

            $this->audit->record('user.privacy_request_resolved', User::find($entry->user_id), [
                'request_id' => $requestId, 'kind' => $entry->kind, 'status' => $status->value,
            ]);

            return (object) $query->firstOrFail(['id', 'kind', 'status', 'resolution_note'])->getRawOriginal();
        }, attempts: 3);
    }
}
