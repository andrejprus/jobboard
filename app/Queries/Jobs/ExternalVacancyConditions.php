<?php

namespace App\Queries\Jobs;

use App\Filters\BooleanSearch;
use App\Models\JobCategories\ReferenceEntry;
use App\Models\Skills\Skill;
use App\Models\Skills\SkillSynonym;
use App\Services\Jobs\ExternalReferenceMatcher;
use App\Services\Localization\ManagedLanguage;
use Illuminate\Database\Eloquent\Builder;

/** Share catalogue matches between the two feeds for a single search. */
final class ExternalVacancyConditions
{
    private const FIELDS = [
        'employment_types' => 'employment_type', 'work_formats' => 'work_mode', 'contract_types' => 'contract_type',
        'experience_levels' => 'experience_level', 'education_levels' => 'education_level',
        'languages' => 'languages', 'benefits' => 'benefits', 'certifications' => 'certifications',
        'skills' => 'skills', 'positions' => 'specialization_id',
    ];

    /** @var array<string, list<array{string, int|string|true}>> */
    private array $matches = [];

    private ?array $messages = null;

    public function __construct(
        private readonly ExternalVacancyLabels $labels,
        private readonly ?ManagedLanguage $requestLanguages,
    ) {}

    /** @return list<array{string, int|string|true}> */
    public function forTerm(string $term): array
    {
        return $this->matches[$term] ??= $this->resolve($term);
    }

    /** @return list<array{string, int|string|true}> */
    private function resolve(string $term): array
    {
        // HTTP middleware has already loaded the published translations. Standalone
        // feed queries must still read the current publication for their locale.
        if ($this->requestLanguages !== null) {
            $this->messages ??= $this->requestLanguages->pageLabels('jobs') + $this->requestLanguages->pageLabels('jobForm');
        }

        $conditions = [];
        foreach ($this->labels->namedConditions($term, $this->messages) as $field => $value) {
            $conditions[] = [$field, $value];
        }

        $aliases = SkillSynonym::query()->where('normalized_name', SkillSynonym::normalize($term))->select('skill_id');
        $skillIds = Skill::query()->visibleForDiscovery()->where(static fn (Builder $match) => $match
            ->where('name', $term)->orWhereIn('id', $aliases))->pluck('id');
        foreach ($skillIds as $skillId) {
            $conditions[] = ['skills', $skillId];
        }

        $language = ExternalReferenceMatcher::sourceLanguage($term);
        $rows = ReferenceEntry::query()->whereIn('kind', array_keys(self::FIELDS))->where('active', true)
            ->withoutInactiveAncestors()->select(['id', 'kind', 'name', 'code', 'native_id', 'search_terms']);
        $rows->where(static function (Builder $match) use ($term, $language): void {
            BooleanSearch::whereContainsAny($match, ['search_terms', 'name'], [$term]);
            if ($language !== null) {
                $match->orWhere(['kind' => 'languages', 'code' => $language]);
            }
        });
        $word = '~(?<![\p{L}\p{N}])'.preg_quote($term, '~').'(?![\p{L}\p{N}])~iu';
        foreach ($rows->cursor() as $row) {
            $field = self::FIELDS[$row->kind];
            $names = $row->name."\x1f".$row->getAttribute('search_terms');
            $exact = in_array($field, ['skills', 'specialization_id', 'certifications'], true);
            $alias = $language !== null && $field === 'languages' && $row->code === $language;
            if (! $alias && ($exact ? ! in_array(mb_strtolower($term), explode("\x1f", mb_strtolower($names)), true) : ! preg_match($word, $names))) {
                continue;
            }
            $value = match ($field) {
                'skills' => $row->native_id,
                'specialization_id', 'certifications' => $row->id,
                'work_mode' => $row->code === 'onsite' ? 'office' : $row->code,
                default => $row->code,
            };
            if (blank($value)) {
                continue;
            }
            $conditions[] = [$field, $value];
        }

        return $conditions;
    }
}
