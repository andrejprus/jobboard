<?php

namespace App\Queries\JobCategories;

use App\Models\JobCategories\Category;
use App\Models\JobCategories\JobType;
use App\Models\Localization\ManagedLocale;
use App\Models\Skills\Skill;
use App\Services\JobCategories\OccupationIndex;
use App\Services\JobCategories\ReferenceCatalog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

final class NativeReferences
{
    /** @param class-string<Category|JobType|Skill> $model */
    public static function exists(string $model): Exists
    {
        return Rule::exists($model, 'id')->where(fn ($query) => $query->whereIn('id', $model::query()->visibleForDiscovery()->select('id')));
    }

    /** @param class-string<Category|JobType> $model */
    public function choices(string $model, string $locale): array
    {
        $default = ManagedLocale::query()->where('is_default', true)->value('code');

        $kind = $model === Category::class ? 'categories' : 'employment_types';

        $rows = $model::query()->visibleForDiscovery()->select(['id', 'name', 'slug'])
            ->with('referenceEntry:id,kind,native_id,labels,icon_code,default_icon_code')
            ->withAggregate(['referenceEntry as reference_sort_order' => fn (Builder $entry) => $entry->where('sort_order', '>', 0)], 'sort_order')
            ->orderBy('reference_sort_order')->orderBy('id')->get()
            ->map(static function (Category|JobType $record) use ($locale, $default, $kind): array {
                $reference = $record->getRelation('referenceEntry') ?? $record;

                return [
                    'id' => $record->id,
                    'name' => ReferenceCatalog::label($reference, $locale, $default, fallbackName: $record->name),
                    'slug' => $record->slug,
                    'icon' => ReferenceCatalog::icon($reference, $kind),
                ];
            });
        if ($model === Category::class) {
            $index = new OccupationIndex;
            $rows = $rows->sortBy(static fn (array $row): array => [$index->key($row['name'], $locale), $row['slug']]);
        }

        return $rows->values()->all();
    }
}
