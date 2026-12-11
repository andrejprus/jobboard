<?php

namespace App\Services\SavedSearches;

use App\Enums\SavedSearches\SavedSearchKind;
use App\Exceptions\ApiProblem;
use App\Models\SavedSearches\SavedSearch;
use App\Models\Users\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

final class SavedJobSearches
{
    /** @return Builder<SavedSearch> */
    public static function forUser(User $user, SavedSearchKind $kind = SavedSearchKind::Jobs): Builder
    {
        return SavedSearch::query()->where('user_id', $user->id)->where('search_kind', $kind);
    }

    /** @return Collection<int, SavedSearch> */
    public static function forMatching(User $user): Collection
    {
        return self::forUser($user)->latest('id')->limit(50)->get(['id', 'title', 'filters', 'created_at']);
    }

    public static function save(User $user, array $data, SavedSearchKind $kind = SavedSearchKind::Jobs): SavedSearch
    {
        return DB::transaction(function () use ($data, $user, $kind): SavedSearch {
            ApiProblem::when(self::forUser($user, $kind)->count() >= 50, 422, 'career_validation.saved_search_limit', ['max' => 50]);

            return SavedSearch::query()->create([
                'user_id' => $user->id,
                'search_kind' => $kind,
                'title' => $data['title'],
                'filters' => array_filter(Arr::except($data, 'title'), fn ($value) => $value !== null),
            ]);
        }, attempts: 3);
    }

    public static function remove(User $user, int $id, SavedSearchKind $kind = SavedSearchKind::Jobs): void
    {
        self::forUser($user, $kind)->findOrFail($id)->delete();
    }
}
