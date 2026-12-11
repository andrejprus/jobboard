<?php

namespace App\Actions\Avatars\Admin;

use App\Exceptions\ApiProblem;
use App\Models\Avatars\AvatarAsset;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

final class DeleteUploadedAvatar
{
    public function __invoke(int $id): void
    {
        DB::transaction(function () use ($id): void {
            $asset = AvatarAsset::query()->lockForUpdate()->findOrFail($id);
            ApiProblem::unless($asset->source === 'uploaded' && $asset->delete(), 409, 'avatar_media.unavailable');
            DB::afterCommit(fn () => Storage::disk('local')->delete($asset->path));
        }, attempts: 3);
    }
}
