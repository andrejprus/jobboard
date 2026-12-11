<?php

namespace App\Actions\Candidates;

use App\Models\Users\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class ModerateCandidate
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function __invoke(User $actor, int $candidate, bool $hidden, string $note): void
    {
        DB::transaction(function () use ($actor, $candidate, $hidden, $note): void {
            Gate::forUser($actor)->authorize('admin.candidates');
            $user = User::query()->candidates()->lockForUpdate()->findOrFail($candidate);
            $review = $user->candidateProfileReview()->first();
            if ($review !== null && $review->hidden === $hidden && $review->note === $note) {
                return;
            }

            $user->candidateProfileReview()->updateOrCreate([], ['hidden' => $hidden, 'note' => $note, 'updated_by' => $actor->id]);

            $this->audit->record($hidden ? 'candidate.hidden' : 'candidate.restored', $user, ['reason' => $note]);
        }, 3);
    }
}
