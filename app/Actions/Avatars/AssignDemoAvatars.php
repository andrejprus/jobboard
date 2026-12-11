<?php

namespace App\Actions\Avatars;

use App\Models\Avatars\AvatarAsset;
use App\Models\Users\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final class AssignDemoAvatars
{
    public function __invoke(): int
    {
        if (! app()->environment(['local', 'testing'])) {
            return 0;
        }

        return DB::transaction(function (): int {
            $assets = AvatarAsset::query()->where('source', 'tabler')->where('assignable', true)
                ->withCount('users')->orderBy('key')->lockForUpdate()->get()
                ->filter(static fn (AvatarAsset $asset) => $asset->matchesChecksum());
            if ($assets->isEmpty()) {
                return 0;
            }

            $assigned = 0;
            $users = User::query()->where('is_demo', true)->whereNull('avatar_asset_id')
                ->whereNull('avatar_managed_at')->whereNull('account_deleted_at')
                ->whereDoesntHave('careerProfile', static fn (Builder $profile) => $profile->where(
                    static fn (Builder $hasPhoto) => $hasPhoto->whereNotNull('data->avatar_path')->orWhereNotNull('data->avatar'),
                ))
                ->lockForUpdate();

            foreach ($users->lazyById(100) as $user) {
                $asset = $assets->sortBy('users_count')->firstOrFail();
                $user->avatarAsset()->associate($asset)->save();
                $asset->users_count++;
                $assigned++;
            }

            return $assigned;
        }, attempts: 3);
    }
}
