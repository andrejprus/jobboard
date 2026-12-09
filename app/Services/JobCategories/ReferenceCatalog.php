<?php

namespace App\Services\JobCategories;

use App\Models\JobCategories\Category;
use App\Models\JobCategories\JobType;
use App\Models\Skills\Skill;
use App\Queries\Geography\GeographicReferences;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class ReferenceCatalog
{
    public const KINDS = [
        'categories', 'subcategories', 'positions', 'skills', 'industries',
        'countries', 'regions', 'cities', 'currencies', 'languages', 'language_levels',
        'education_levels', 'employment_types', 'work_formats', 'contract_types',
        'benefits', 'application_statuses', 'rejection_reasons',
    ];

    private const NATIVE = [
        'categories' => Category::class,
        'skills' => Skill::class,
        'employment_types' => JobType::class,
    ];

    public function entries(string $kind, bool $includeInactive = false): Builder
    {
        abort_unless(in_array($kind, self::KINDS, true), 404);

        if (isset(GeographicReferences::KINDS[$kind])) {
            return GeographicReferences::entries($kind, $includeInactive);
        }

        $model = self::NATIVE[$kind] ?? null;

        if ($model === null) {
            $entries = DB::table('reference_entries as registry')->where('registry.kind', $kind)
                ->selectRaw('registry.id, registry.id AS registry_id, registry.code, registry.name')
                ->when(! $includeInactive, fn (Builder $q) => $q->where('registry.active', true));
        } else {
            $table = (new $model)->getTable();
            $code = $kind === 'skills' ? 'CAST(native.id AS TEXT)' : 'native.slug';
            $entries = DB::table("{$table} as native")
                ->leftJoin('reference_entries as registry', fn ($join) => $join
                    ->on('registry.native_id', '=', 'native.id')->where('registry.kind', '=', $kind))
                ->selectRaw("native.id, registry.id AS registry_id, COALESCE(registry.code, {$code}) AS code, native.name")
                ->when(! $includeInactive, fn (Builder $q) => $q->whereRaw('COALESCE(registry.active, 1) = 1'));
        }

        $tableAlias = $model === null ? 'registry' : 'native';

        return $entries->addSelect([
            'registry.labels', 'registry.description', 'registry.parent_id',
        ])->selectRaw('COALESCE(registry.active, 1) AS active, COALESCE(registry.sort_order, 0) AS sort_order')
            ->orderByRaw('COALESCE(registry.sort_order, 0)')->orderBy("{$tableAlias}.name")->orderBy("{$tableAlias}.id");
    }

    public function find(string $kind, int $id): object
    {
        $table = isset(self::NATIVE[$kind]) ? 'native' : 'registry';

        return $this->entries($kind, includeInactive: true)->where("{$table}.id", $id)->first()
            ?? abort(404);
    }

    public function write(string $kind, ?int $id, array $data): object
    {
        abort_unless(in_array($kind, self::KINDS, true), 404);
        abort_if(isset(GeographicReferences::KINDS[$kind]), 405);
        $record = $id === null ? null : $this->find($kind, $id);
        $nativeModel = self::NATIVE[$kind] ?? null;
        $code = $record?->code ?? ($data['code'] ?? Str::slug($data['name']));
        $name = $data['name'] ?? $record->name;

        if ($code === '' || strlen($code) > 80) {
            throw ValidationException::withMessages(['code' => [__('jobboard_validation.reference_code')]]);
        }

        if ($id === null && DB::table('reference_entries')->where(['kind' => $kind, 'code' => $code])->exists()) {
            throw ValidationException::withMessages(['code' => [__('jobboard_validation.reference_duplicate')]]);
        }

        $parent = array_key_exists('parent_id', $data) ? $data['parent_id'] : $record?->parent_id;
        $this->validateParent($kind, $parent);

        $nativeId = null;
        if ($nativeModel !== null) {
            $native = $id === null ? new $nativeModel : $nativeModel::findOrFail($id);
            if ($id === null && $kind !== 'skills') {
                if ($nativeModel::query()->where('slug', $code)->exists()) {
                    throw ValidationException::withMessages(['code' => [__('jobboard_validation.reference_duplicate')]]);
                }
                $native->slug = $code;
            }
            if ($kind === 'skills' && $nativeModel::query()->where('name', $name)->when($id, fn ($q) => $q->whereKeyNot($id))->exists()) {
                throw ValidationException::withMessages(['name' => [__('jobboard_validation.skill_duplicate')]]);
            }

            $native->name = $name;
            $native->save();
            $nativeId = $native->id;
        }

        $attributes = [
            'kind' => $kind, 'code' => $code, 'native_id' => $nativeId, 'name' => $name, 'parent_id' => $parent,
            'labels' => isset($data['labels']) ? json_encode($data['labels'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE) : ($record?->labels ?? '{}'),
            'description' => array_key_exists('description', $data) ? $data['description'] : $record?->description,
            'sort_order' => $data['sort_order'] ?? $record?->sort_order ?? 0,
            'active' => $data['active'] ?? $record?->active ?? true,
            'updated_at' => now(),
        ];

        if ($record?->registry_id) {
            DB::table('reference_entries')->where('id', $record->registry_id)->update($attributes);
            $registryId = $record->registry_id;
        } else {
            $registryId = DB::table('reference_entries')->insertGetId([...$attributes, 'created_at' => now()]);
        }

        return $this->find($kind, $nativeId ?? $registryId);
    }

    private function validateParent(string $kind, ?int $parent): void
    {
        if ($parent === null) {
            return;
        }

        $allowedParents = match ($kind) {
            'subcategories' => ['categories'],
            'positions' => ['categories', 'subcategories'],
            default => [],
        };

        if (! DB::table('reference_entries')->where('id', $parent)->whereIn('kind', $allowedParents)->exists()) {
            throw ValidationException::withMessages(['parent_id' => [__('jobboard_validation.reference_parent')]]);
        }
    }
}
