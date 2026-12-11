<?php

namespace App\Queries\Media;

use App\Models\Media\MediaAsset;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

final class PublicImageQuery
{
    /** @return LengthAwarePaginator<int, MediaAsset> */
    public function paginate(int $size, int $page): LengthAwarePaginator
    {
        return MediaAsset::query()->withCount('attachments')->latest('id')->paginate($size, page: $page);
    }

    public function findByFingerprint(string $fingerprint): MediaAsset
    {
        return MediaAsset::query()->where('sha256', $fingerprint)->firstOrFail(['path', 'mime', 'width']);
    }
}
