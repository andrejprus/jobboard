<?php

namespace App\Queries\Candidates;

use App\Enums\CandidateProfiles\ProfileEntryType;
use App\Enums\Candidates\CandidateAdminStatus;
use App\Enums\Identity\Cabinet;
use App\Filters\BooleanSearch;
use App\Filters\Candidates\AdminReferenceFilter;
use App\Models\CandidateProfiles\Profile;
use App\Models\CandidateProfiles\ProfileEntry;
use App\Models\Resumes\Resume;
use App\Models\Users\User;
use App\Queries\Audit\AdminHistory;
use App\Queries\CandidateProfiles\CareerProfile;
use App\Services\JobCategories\ReferenceCatalog;
use App\Services\Users\AdminUsers;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Schema;

final class AdminCandidateCatalog
{
    public function __construct(private readonly AdminUsers $users) {}

    /** @return LengthAwarePaginator<int, User> */
    public function paginate(array $filters, int $pageSize, int $page): LengthAwarePaginator
    {
        return $this->query($filters)->paginate($pageSize, page: $page)->through($this->prepare(...));
    }

    public function ensureCandidate(int $candidate): void
    {
        User::query()->candidates()->whereNull('account_deleted_at')->findOrFail($candidate);
    }

    public function details(int $candidate): array
    {
        $user = $this->query([])->whereKey($candidate)->firstOrFail();

        return ['candidate' => $this->prepare($user), 'history' => AdminHistory::for($user, ['candidate'])];
    }

    private function prepare(User $candidate): User
    {
        $profile = json_decode($candidate->profile_data ?? '{}', true, flags: JSON_THROW_ON_ERROR);
        $candidate->setAttribute('has_admin_avatar', $candidate->account_deleted_at === null
            && ($candidate->avatar_asset_id || isset($profile['avatar_path'], $profile['avatar_mime'])));
        $settings = $candidate->settings->data ?? [];
        $entryTypes = [];
        foreach (ProfileEntryType::cases() as $type) {
            if ($candidate->getAttribute('has_entry_'.$type->value)) {
                $entryTypes[] = $type->value;
            }
        }
        $role = isset($profile['profession_code']) && $candidate->relationLoaded('careerProfile')
            ? $candidate->careerProfile?->visibleOccupations->firstWhere('code', $profile['profession_code']) : null;
        $candidate->setAttribute('profile_category', $role === null
            ? ($profile['profession'] ?? $profile['specialization'] ?? null)
            : ReferenceCatalog::label($role, app()->getLocale()));
        $candidate->setAttribute('profile_visibility', ($settings['profile_visibility'] ?? true) ? ($settings['profile_audience'] ?? 'public') : 'private');
        $candidate->setAttribute('profile_completion_percent', CareerProfile::completion(
            $profile, (bool) $candidate->getAttribute('skills_exists'), $entryTypes, (int) $candidate->getAttribute('resume_count') > 0,
        )['percent']);

        return $candidate;
    }

    /** @return Builder<User> */
    private function query(array $filters): Builder
    {
        $search = $filters['search'] ?? null;
        unset($filters['search']);
        $candidates = $this->users->catalog([...$filters, 'role' => Cabinet::Candidate->value])
            ->with('settings:user_id,data')->withExists('skills')
            ->withAggregate('candidateProfileReview as profile_hidden', 'hidden');

        if (isset($filters['reference_id'])) {
            AdminReferenceFilter::apply($candidates, (int) $filters['reference_id']);
        }

        if ($search) {
            BooleanSearch::whereContains($candidates, $candidates->qualifyColumn('name'), $search);
        }

        if (Schema::hasTable((new Profile)->getTable())) {
            $candidates->withAggregate('careerProfile as profile_updated_at', 'updated_at')
                ->with(['careerProfile:id,user_id', 'careerProfile.visibleOccupations' => static fn ($entries) => $entries
                    ->where('kind', 'professions')->select($entries->getModel()->qualifyColumns(['id', 'code', 'name', 'labels']))]);
        }

        if (Schema::hasTable((new ProfileEntry)->getTable())) {
            $entryChecks = [];
            foreach (ProfileEntryType::cases() as $type) {
                $entryChecks['careerEntries as has_entry_'.$type->value] = static fn (Builder $entries) => $entries->where('type', $type);
            }
            $candidates->withExists($entryChecks);
        }

        if (Schema::hasTable((new Resume)->getTable())) {
            $candidates->withCount('resumes as resume_count');
        }

        $status = isset($filters['status']) ? CandidateAdminStatus::from($filters['status']) : null;
        if ($status === CandidateAdminStatus::Hidden) {
            $candidates->whereRelation('candidateProfileReview', 'hidden', true);
        }
        if ($status === CandidateAdminStatus::Active) {
            $candidates->whereDoesntHave('candidateProfileReview', static fn (Builder $reviews) => $reviews->where('hidden', true));
        }

        return $candidates;
    }
}
