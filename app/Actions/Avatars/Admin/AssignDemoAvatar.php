<?php

namespace App\Actions\Avatars\Admin;

use App\Exceptions\ApiProblem;
use App\Models\Avatars\AvatarAsset;
use App\Models\Users\User;
use App\Policies\Avatars\DemoAvatarPolicy;
use App\Queries\Avatars\DemoAvatarAccounts;
use Illuminate\Support\Facades\DB;

final readonly class AssignDemoAvatar
{
    public function __construct(private DemoAvatarPolicy $policy) {}

    public function __invoke(User $actor, int $userId, ?int $assetId): User
    {
        return DB::transaction(function () use ($actor, $userId, $assetId): User {
            $user = DemoAvatarAccounts::eligible()->lockForUpdate()->findOrFail($userId);
            abort_unless($this->policy->assign($actor, $user), 404);
            $asset = $assetId === null ? null : AvatarAsset::query()->lockForUpdate()->findOrFail($assetId);
            if ($asset !== null) {
                ApiProblem::unless($asset->assignable && $asset->verified(), 409, 'avatar_media.unavailable');
            }

            $user->avatarAsset()->associate($asset);
            if ($user->isDirty('avatar_asset_id') || $user->avatar_managed_at === null) {
                $user->avatar_managed_at = now();
                $user->save();
            }

            return $user;
        }, attempts: 3);
    }
}
