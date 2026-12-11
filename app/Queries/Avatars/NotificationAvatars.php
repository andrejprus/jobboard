<?php

namespace App\Queries\Avatars;

use App\Models\Companies\Company;
use App\Models\Notifications\RecruitmentActivity;
use App\Models\Users\User;
use App\Services\Avatars\AvatarUrls;
use Illuminate\Support\Collection;

final class NotificationAvatars
{
    /**
     * @template TEntry of RecruitmentActivity|\stdClass
     *
     * @param  Collection<int, TEntry>  $entries
     */
    public function attach(Collection $entries, User $viewer, Company $company): void
    {
        $ids = $entries->pluck('avatar_actor_id')->filter()->unique()->all();
        if ($ids === []) {
            return;
        }

        $team = User::query()->whereKey($ids)->where('is_demo', true)->whereNotNull('avatar_asset_id')
            ->get(explode(',', AvatarUrls::CONTACT_COLUMNS))->keyBy('id');
        $candidates = VisibleAvatar::candidates($viewer, $company)->whereKey($ids)->pluck((new User)->qualifyColumn('id'))->flip();
        foreach ($entries as $entry) {
            $person = $entry->avatar_actor_id;
            $entry->actor_avatar_url = $person !== null && $candidates->has($person)
                ? AvatarUrls::companyCandidate($person, $company->id)
                : AvatarUrls::contact($team->get($person));
        }
    }
}
