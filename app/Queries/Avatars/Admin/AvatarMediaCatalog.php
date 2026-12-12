<?php

namespace App\Queries\Avatars\Admin;

use App\Models\Avatars\AvatarAsset;
use App\Queries\Avatars\DemoAvatarAccounts;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

final class AvatarMediaCatalog
{
    public function assets(?string $search, ?string $usage, bool $assignable, int $page, int $pageSize): LengthAwarePaginator
    {
        return AvatarAsset::query()
            ->withCount('users as assignments_count')
            ->when($search !== null && $search !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->whereLike('name', "%{$search}%")->orWhereLike('key', "%{$search}%")))
            ->when($usage === 'used', fn (Builder $query) => $query->has('users'))
            ->when($usage === 'unused', fn (Builder $query) => $query->doesntHave('users'))
            ->when($assignable, fn (Builder $query) => $query->where('assignable', true))
            ->orderBy('name')
            ->orderBy('id')
            ->paginate($pageSize, page: $page);
    }

    public function assignments(?string $search, ?string $status, int $page, int $pageSize, bool $includeDemoAdministrators): LengthAwarePaginator
    {
        return DemoAvatarAccounts::eligible()
            ->when(! $includeDemoAdministrators, fn (Builder $query) => $query->where('is_admin', false))
            ->with('avatarAsset')
            ->when($search !== null && $search !== '', fn (Builder $query) => $query->whereLike('name', "%{$search}%"))
            ->when($status === 'assigned', fn (Builder $query) => $query->whereNotNull('avatar_asset_id'))
            ->when($status === 'unassigned', fn (Builder $query) => $query->whereNull('avatar_asset_id'))
            ->orderBy('name')
            ->orderBy('id')
            ->paginate($pageSize, ['id', 'name', 'avatar_asset_id'], page: $page);
    }

    public function preview(int $asset): AvatarAsset
    {
        return AvatarAsset::query()->findOrFail($asset);
    }
}
