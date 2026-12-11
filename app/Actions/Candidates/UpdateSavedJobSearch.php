<?php

namespace App\Actions\Candidates;

use App\Models\SavedSearches\SavedSearch;
use App\Models\Users\User;
use App\Services\SavedSearches\SavedJobSearches;
use Illuminate\Support\Facades\DB;

final class UpdateSavedJobSearch
{
    /** @param  array<string, mixed>  $filters */
    public function execute(User $user, int $id, array $filters): SavedSearch
    {
        return DB::transaction(function () use ($user, $id, $filters): SavedSearch {
            $search = SavedJobSearches::forUser($user)->lockForUpdate()->findOrFail($id);
            $search->update(['filters' => array_filter($filters, static fn ($value) => $value !== null)]);

            return $search;
        }, attempts: 3);
    }
}
