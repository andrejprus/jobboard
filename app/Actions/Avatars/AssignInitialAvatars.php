<?php

namespace App\Actions\Avatars;

use App\Models\Avatars\AvatarAsset;
use App\Models\Users\User;
use App\Queries\Avatars\AvatarAccounts;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use SplPriorityQueue;

final class AssignInitialAvatars
{
    /** @param  Builder<User>  $accounts */
    public function __invoke(Builder $accounts): int
    {
        if (! app()->environment(['local', 'testing'])) {
            return 0;
        }

        return DB::transaction(function () use ($accounts): int {
            $available = new SplPriorityQueue;
            $assets = AvatarAsset::query()->where('source', 'tabler')->where('assignable', true)
                ->withCount('users')->orderBy('key')->lockForUpdate()->get();
            // The least used portrait wins. The stable catalog key breaks ties independently of local IDs.
            foreach ($assets as $rank => $asset) {
                if ($asset->verified()) {
                    $available->insert($asset, [-$asset->users_count, -$rank]);
                }
            }
            if ($available->isEmpty()) {
                return 0;
            }

            $assigned = 0;
            $users = AvatarAccounts::eligible()
                ->whereIn('id', (clone $accounts)->select('id'))
                ->whereNull('avatar_managed_at')
                ->where(static fn (Builder $accounts) => $accounts->whereNull('avatar_asset_id')
                    ->orWhereHas('avatarAsset', static fn (Builder $assets) => $assets
                        ->where('source', 'tabler')->where('assignable', false)))
                ->lockForUpdate();

            $available->setExtractFlags(SplPriorityQueue::EXTR_BOTH);
            foreach ($users->lazyById(100) as $user) {
                ['data' => $asset, 'priority' => $priority] = $available->extract();
                $user->avatarAsset()->associate($asset)->save();
                $priority[0]--;
                $available->insert($asset, $priority);
                $assigned++;
            }

            return $assigned;
        }, attempts: 3);
    }
}
