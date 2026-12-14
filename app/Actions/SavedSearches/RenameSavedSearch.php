<?php

namespace App\Actions\SavedSearches;

use App\Enums\SavedSearches\SavedSearchKind;
use App\Models\SavedSearches\SavedSearch;
use App\Models\Users\User;
use App\Services\SavedSearches\SavedJobSearches;
use Illuminate\Support\Facades\DB;

final class RenameSavedSearch
{
    public function execute(User $user, SavedSearchKind $kind, int $id, string $title): SavedSearch
    {
        return DB::transaction(function () use ($user, $kind, $id, $title): SavedSearch {
            $search = SavedJobSearches::forUser($user, $kind)->lockForUpdate()->findOrFail($id);
            $search->update(['title' => $title]);

            return $search;
        }, attempts: 3);
    }
}
