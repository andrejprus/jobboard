<?php

namespace App\Actions\JobCategories;

use App\Models\Companies\Company;
use App\Models\JobCategories\ProfessionSuggestion;
use App\Models\Users\User;
use App\Queries\JobCategories\ProfessionSuggestions;
use App\Rules\JobCategories\OccupationPath;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final readonly class SubmitProfessionSuggestion
{
    public function __construct(private ProfessionSuggestions $suggestions, private AuditLogger $audit) {}

    public function run(User $author, Company $company, array $data): ProfessionSuggestion
    {
        return DB::transaction(function () use ($author, $company, $data): ProfessionSuggestion {
            $owner = Company::query()->lockForUpdate()->findOrFail($company->id);
            Gate::forUser($author)->authorize('create', [ProfessionSuggestion::class, $owner]);
            OccupationPath::resolve($data);
            $payload = ['company_id' => $owner->id, 'author_id' => $author->id, ...$data];
            $hash = hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR));
            $existing = ProfessionSuggestion::query()->where('submission_hash', $hash)->first();
            if ($existing) {
                return $existing;
            }

            $duplicates = $this->suggestions->possibleDuplicates($data['profession_name'], $data['alternative_names']);
            $suggestion = ProfessionSuggestion::query()->firstOrCreate(['submission_hash' => $hash], [
                ...$payload, 'possible_duplicate_ids' => $duplicates,
            ]);
            if ($suggestion->wasRecentlyCreated) {
                $this->audit->record('profession_suggestion.submitted', $suggestion);
            }

            return $suggestion;
        }, 3);
    }
}
