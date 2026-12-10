<?php

namespace App\Queries\Candidates;

use App\Enums\Candidates\CandidateAdminStatus;
use App\Enums\Identity\Cabinet;
use App\Filters\BooleanSearch;
use App\Models\Users\User;
use App\Queries\Audit\AdminHistory;
use App\Queries\CandidateProfiles\CareerProfile;
use App\Services\Users\AdminUsers;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class AdminCandidateCatalog
{
    public function __construct(private readonly AdminUsers $users) {}

    public function paginate(array $filters, int $pageSize, int $page): LengthAwarePaginator
    {
        return $this->query($filters)->paginate($pageSize, page: $page)->through($this->prepare(...));
    }

    public function details(int $candidate): array
    {
        $user = $this->query([])->whereKey($candidate)->firstOrFail();

        return ['candidate' => $this->prepare($user), 'history' => AdminHistory::for($user, ['candidate'])];
    }

    private function prepare(User $candidate): User
    {
        $profile = json_decode($candidate->profile_data ?? '{}', true, flags: JSON_THROW_ON_ERROR);
        $settings = $candidate->settings?->data ?? [];
        $candidate->profile_category = $profile['profession'] ?? $profile['specialization'] ?? null;
        $candidate->profile_visibility = ($settings['profile_visibility'] ?? true) ? ($settings['profile_audience'] ?? 'public') : 'private';
        $candidate->profile_completion_percent = CareerProfile::completion(
            $profile, (bool) $candidate->skills_exists, explode(',', $candidate->entry_types ?? ''), (int) $candidate->resume_count > 0,
        )['percent'];

        return $candidate;
    }

    private function query(array $filters): Builder
    {
        $search = $filters['search'] ?? null;
        unset($filters['search']);
        $candidates = $this->users->catalog([...$filters, 'role' => Cabinet::Candidate->value])
            ->with('settings:user_id,data')->withExists('skills')->leftJoin('candidate_profile_reviews', 'candidate_profile_reviews.user_id', '=', 'users.id')
            ->addSelect('candidate_profile_reviews.hidden as profile_hidden');

        if ($search) {
            BooleanSearch::whereContains($candidates, 'users.name', $search);
        }

        if (Schema::hasTable('candidate_profiles')) {
            $candidates->addSelect('candidate_profiles.updated_at as profile_updated_at');
        }

        if (Schema::hasTable('candidate_profile_entries')) {
            $candidates->addSelect([
                'entry_types' => DB::table('candidate_profile_entries')->selectRaw('group_concat(DISTINCT type)')->whereColumn('user_id', 'users.id'),
            ]);
        }

        if (Schema::hasTable('candidate_resumes')) {
            $candidates->addSelect([
                'resume_count' => DB::table('candidate_resumes')->selectRaw('count(*)')->whereNull('deleted_at')->whereColumn('user_id', 'users.id'),
            ]);
        }

        $status = isset($filters['status']) ? CandidateAdminStatus::from($filters['status']) : null;
        if ($status === CandidateAdminStatus::Hidden) {
            $candidates->where('candidate_profile_reviews.hidden', true);
        }
        if ($status === CandidateAdminStatus::Active) {
            $candidates->where(fn (Builder $q) => $q
                ->whereNull('candidate_profile_reviews.hidden')->orWhere('candidate_profile_reviews.hidden', false));
        }

        return $candidates;
    }
}
