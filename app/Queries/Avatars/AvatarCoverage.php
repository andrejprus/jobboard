<?php

namespace App\Queries\Avatars;

use App\Enums\Identity\Cabinet;
use App\Models\Users\User;
use App\Services\Avatars\ProfileAvatarPath;

final class AvatarCoverage
{
    /** @return array{demo_users:int,covered:int,without_avatar:int,unique_catalog_avatars:int,by_cabinet:array} */
    public function measure(): array
    {
        $users = User::query()->where('is_demo', true)->whereNull('account_deleted_at')
            ->with(['careerProfile:user_id,data', 'avatarAsset']);
        $total = $covered = 0;
        $catalog = [];
        $byCabinet = array_fill_keys(array_column(Cabinet::cases(), 'value'), ['demo_users' => 0, 'covered' => 0, 'without_avatar' => 0]);
        foreach ($users->lazyById(100) as $user) {
            $total++;
            $cabinet = $user->cabinet();
            $byCabinet[$cabinet]['demo_users']++;
            $photo = $user->careerProfile?->data['avatar_path'] ?? null;
            $asset = $user->avatarAsset;
            if ($photo !== null) {
                $present = ProfileAvatarPath::existing($photo) !== null;
            } elseif ($asset?->assignable) {
                $present = $catalog[$asset->id] ??= $asset->verified();
            } else {
                $present = false;
            }
            if ($present) {
                $covered++;
            }
            $byCabinet[$cabinet][$present ? 'covered' : 'without_avatar']++;
        }

        return [
            'demo_users' => $total, 'covered' => $covered, 'without_avatar' => $total - $covered,
            'unique_catalog_avatars' => count(array_filter($catalog)), 'by_cabinet' => $byCabinet,
        ];
    }
}
