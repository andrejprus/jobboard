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
            $review = DB::table('candidate_profile_reviews')->where('user_id', $user->id)->first();
            if ($review !== null && (bool) $review->hidden === $hidden && $review->note === $note) {
                return;
            }

            DB::table('candidate_profile_reviews')->upsert([[
                'user_id' => $user->id, 'hidden' => $hidden, 'note' => $note,
                'updated_by' => $actor->id, 'created_at' => now(), 'updated_at' => now(),
            ]], ['user_id'], ['hidden', 'note', 'updated_by', 'updated_at']);

            $this->audit->record($hidden ? 'candidate.hidden' : 'candidate.restored', $user, ['reason' => $note]);
        }, 3);
    }
}
