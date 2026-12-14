<?php

namespace App\Actions\CandidateProfiles;

use App\Models\CandidateProfiles\Profile;
use App\Models\Users\User;
use App\Services\Avatars\ProfileAvatarPath;
use App\Services\Integrations\CareerFileStorage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Throwable;

final class ManageProfileAvatar
{
    public function store(User $user, UploadedFile $file): void
    {
        $asset = CareerFileStorage::store($file, 'career-avatars', 'image');

        try {
            $oldPath = DB::transaction(function () use ($user, $asset) {
                $this->preserveManualSelection($user);
                $profile = Profile::query()->firstOrNew(['user_id' => $user->id]);
                $data = $profile->data ?? [];
                $oldPath = $data['avatar_path'] ?? null;
                unset($data['avatar']);
                $profile->data = [...$data, 'avatar_path' => $asset['path'], 'avatar_mime' => $asset['mime']];
                $profile->save();

                return $oldPath;
            }, attempts: 3);
        } catch (Throwable $exception) {
            CareerFileStorage::remove($asset['path']);
            throw $exception;
        }

        CareerFileStorage::remove(ProfileAvatarPath::existing($oldPath));
    }

    public function remove(User $user): void
    {
        $oldPath = DB::transaction(function () use ($user) {
            $this->preserveManualSelection($user);
            $profile = Profile::query()->where('user_id', $user->id)->first();
            if (! $profile) {
                return null;
            }

            $data = $profile->data ?? [];
            $oldPath = $data['avatar_path'] ?? null;
            unset($data['avatar_path'], $data['avatar_mime'], $data['avatar']);
            $profile->data = $data;
            $profile->save();

            return $oldPath;
        }, attempts: 3);
        CareerFileStorage::remove(ProfileAvatarPath::existing($oldPath));
    }

    private function preserveManualSelection(User $user): void
    {
        $account = User::query()->lockForUpdate()->findOrFail($user->id);
        if ($account->avatar_asset_id !== null || $account->avatar_managed_at === null) {
            $account->forceFill(['avatar_asset_id' => null, 'avatar_managed_at' => now()])->save();
        }
        $user->setRawAttributes($account->getAttributes(), true);
        $user->unsetRelation('avatarAsset');
    }
}
