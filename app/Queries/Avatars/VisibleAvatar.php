<?php

namespace App\Queries\Avatars;

use App\Models\Avatars\AvatarAsset;
use App\Models\Companies\Company;
use App\Models\Messaging\Conversation;
use App\Models\Users\User;
use App\Services\Avatars\AvatarUrls;
use App\Services\CompanyTeams\CompanyAccess;
use App\Services\Settings\CandidateVisibility;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

final class VisibleAvatar
{
    public static function candidates(User $viewer, Company $company): Builder
    {
        $allowed = CandidateVisibility::whereField(CandidateVisibility::query($company), 'avatar', $company);
        if (! CompanyAccess::allows($viewer, $company, CompanyAccess::CANDIDATES_SEARCH)) {
            return $allowed->whereKey([]);
        }

        return $allowed->where(static fn (Builder $users) => $users
            ->whereHas('careerProfile', static fn (Builder $profile) => $profile->whereNotNull('data->avatar_path'))
            ->orWhere(static fn (Builder $demo) => $demo->where('is_demo', true)
                ->whereHas('avatarAsset', static fn (Builder $assets) => $assets->where('assignable', true))));
    }

    public function forContact(User $viewer, int $userId): AvatarAsset
    {
        $person = User::query()->with('avatarAsset')->findOrFail($userId);
        abort_unless(! $person->isBlocked() && $person->is_demo && $person->avatarAsset !== null, 404);
        abort_unless($this->allows($viewer, $person), 404);

        return $person->avatarAsset;
    }

    public function attachCandidates(Collection $entries, User $viewer, Company $company): void
    {
        $visible = self::candidates($viewer, $company)->whereKey($entries->pluck('candidate_id')->unique()->all())->pluck((new User)->qualifyColumn('id'))->flip();
        foreach ($entries as $entry) {
            $entry->candidate_avatar_url = $visible->has($entry->candidate_id)
                ? AvatarUrls::companyCandidate($entry->candidate_id, $company->id) : null;
        }
    }

    private function allows(User $viewer, User $person): bool
    {
        if ($viewer->is($person)) {
            return true;
        }

        if ($person->isSeeker()) {
            return false;
        }

        if ($viewer->isAdmin() && ($viewer->can('admin.users') || $viewer->can('admin.avatar-media')
            || $viewer->can('admin.audit') || ($person->isAdmin() && $viewer->can('translations.view')))) {
            return true;
        }

        if ($viewer->isEmployer() && $person->isEmployer()) {
            return CompanyAccess::companies($viewer)
                ->where(static fn (Builder $companies) => $companies->where('user_id', $person->id)
                    ->orWhereHas('members', static fn (Builder $members) => $members->where('user_id', $person->id)->enabled()))
                ->exists();
        }

        return $viewer->isSeeker() && $person->isEmployer() && Conversation::query()
            ->where('seeker_id', $viewer->id)->where('employer_id', $person->id)->exists();
    }
}
