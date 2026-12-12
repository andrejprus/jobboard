<?php

namespace App\Actions\JobCategories;

use App\Enums\JobCategories\OccupationAliasKind;
use App\Enums\JobCategories\ProfessionSuggestionStatus;
use App\Models\JobCategories\ProfessionSuggestion;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\JobCategories\ReferenceSourceRecord;
use App\Models\Users\User;
use App\Queries\JobCategories\ProfessionSuggestions;
use App\Rules\JobCategories\OccupationPath;
use App\Services\Audit\AuditLogger;
use App\Services\JobCategories\OccupationIndex;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final readonly class ReviewProfessionSuggestion
{
    private const SOURCE = 'moderated_suggestion';

    public function __construct(
        private ProfessionSuggestions $suggestions,
        private WriteReference $write,
        private AuditLogger $audit,
    ) {}

    public function run(
        User $actor,
        ProfessionSuggestion $suggestion,
        ProfessionSuggestionStatus $status,
        ?int $professionId,
        ?string $note,
    ): ProfessionSuggestion {
        return DB::transaction(function () use ($actor, $suggestion, $status, $professionId, $note): ProfessionSuggestion {
            $row = ProfessionSuggestion::query()->lockForUpdate()->findOrFail($suggestion->id);
            Gate::forUser($actor)->authorize('update', $row);
            $hash = hash('sha256', json_encode([$actor->id, $status, $professionId, $note], JSON_THROW_ON_ERROR));
            if ($row->status !== ProfessionSuggestionStatus::Pending) {
                if ($row->review_hash === $hash) {
                    return $row;
                }
                throw ValidationException::withMessages(['status' => __('api_errors.conflict')]);
            }

            $target = match ($status) {
                ProfessionSuggestionStatus::Approved => $this->approve($row, $professionId),
                ProfessionSuggestionStatus::Rejected => null,
                ProfessionSuggestionStatus::Pending => throw ValidationException::withMessages(['status' => __('api_errors.conflict')]),
            };
            $row->forceFill([
                'status' => $status, 'reviewer_id' => $actor->id, 'review_hash' => $hash,
                'reviewed_at' => now(), 'profession_id' => $target, 'review_note' => $note,
            ])->save();
            $this->audit->record('profession_suggestion.'.$status->value, $row, ['profession_id' => $target]);

            return $row;
        }, 3);
    }

    private function approve(ProfessionSuggestion $row, ?int $professionId): int
    {
        ReferenceEntry::query()->whereKey($row->subcategory_id)->lockForUpdate()->firstOrFail();
        OccupationPath::resolve([
            'category_id' => $row->category_id, 'subcategory_id' => $row->subcategory_id, 'profession_id' => $professionId,
        ]);
        if ($professionId !== null) {
            // Linking an existing profession never changes its official title, synonyms, or skills.
            return $professionId;
        }
        if ($this->suggestions->exact($row->profession_name, $row->alternative_names)->exists()) {
            throw ValidationException::withMessages(['profession_id' => __('jobboard_validation.profession_duplicate')]);
        }

        $code = 'local-'.substr(hash('sha256', OccupationIndex::normalize($row->profession_name)), 0, 24);
        $entry = $this->write->run('professions', null, [
            'code' => $code, 'parent_id' => $row->subcategory_id,
            'name' => $row->profession_name, 'labels' => [$row->locale => $row->profession_name],
            'description' => $row->description, 'description_labels' => [$row->locale => $row->description],
        ]);
        (new ReferenceSourceRecord)->forceFill([
            'reference_id' => $entry->id, 'source' => self::SOURCE, 'version' => '1',
            'uri' => 'urn:jobboard:profession:'.$code, 'metadata' => [],
        ])->save();
        if ($row->alternative_names !== []) {
            $profession = ReferenceEntry::query()->findOrFail($entry->id);
            $profession->synonyms()->createMany(array_map(static fn (string $name) => [
                'name' => $name, 'locale' => $row->locale, 'kind' => OccupationAliasKind::Alternative,
                'source' => self::SOURCE,
            ], $row->alternative_names));
        }

        return $entry->id;
    }
}
