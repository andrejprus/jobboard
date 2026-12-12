<?php

namespace App\Actions\CandidateProfiles;

use App\Models\CandidateProfiles\Profile;
use App\Models\Users\User;
use App\Services\Integrations\CareerFileStorage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Throwable;

final class ManageProfileCover
{
    public function replace(User $owner, ?UploadedFile $upload): void
    {
        $asset = $upload ? CareerFileStorage::store($upload, 'career-covers', 'image') : null;

        try {
            $previous = DB::transaction(static function () use ($owner, $asset): ?string {
                User::query()->lockForUpdate()->findOrFail($owner->id);
                $profile = Profile::query()->whereBelongsTo($owner)->lockForUpdate()->first();
                if ($profile === null && $asset === null) {
                    return null;
                }
                $profile ??= $owner->careerProfile()->make();
                $data = $profile->data ?? [];
                $previous = $data['cover_file']['path'] ?? null;
                if ($profile->exists) {
                    $profile->coverImage()->delete();
                }
                // A null value records the owner's choice, including after re-running demo seeders.
                $profile->data = [...$data, 'cover_file' => $asset];
                $profile->save();

                return CareerFileStorage::isCoverPath($previous) ? $previous : null;
            }, attempts: 3);
        } catch (Throwable $failure) {
            CareerFileStorage::remove($asset['path'] ?? null);
            throw $failure;
        }

        if ($previous !== null) {
            DB::afterCommit(static fn () => CareerFileStorage::remove($previous));
        }
    }
}
