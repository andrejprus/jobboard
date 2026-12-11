<?php

namespace App\Queries\Avatars;

use App\Models\Avatars\AvatarAsset;
use App\Models\Users\User;
use Illuminate\Support\Facades\Storage;

final class AvatarCoverage
{
    /** @return array{demo_users:int,covered:int,without_avatar:int} */
    public function measure(): array
    {
        $available = AvatarAsset::query()->get()->filter(static fn (AvatarAsset $asset) => $asset->matchesChecksum())->keyBy('id');
        $users = User::query()->where('is_demo', true)->whereNull('account_deleted_at')->with('careerProfile:user_id,data');
        $total = $covered = 0;
        $disk = Storage::disk('local');
        foreach ($users->lazyById(100) as $user) {
            $total++;
            $path = $user->careerProfile?->data['avatar_path'] ?? null;
            $hasPhoto = is_string($path) && str_starts_with($path, 'career-avatars/')
                && ! str_contains($path, '\\') && array_intersect(['', '.', '..'], explode('/', $path)) === [];
            if ($hasPhoto ? $disk->exists($path) : $available->has($user->avatar_asset_id)) {
                $covered++;
            }
        }

        return ['demo_users' => $total, 'covered' => $covered, 'without_avatar' => $total - $covered];
    }
}
