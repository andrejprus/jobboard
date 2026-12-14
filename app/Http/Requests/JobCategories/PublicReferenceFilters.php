<?php

namespace App\Http\Requests\JobCategories;

use App\Http\Requests\Administration\AdminPageRequest;
use App\Rules\Fields;
use App\Rules\Jobs\JobTaxonomyFilters;
use App\Services\Localization\ManagedLanguage;
use Illuminate\Validation\Validator;
use SanderMuller\FluentValidation\FluentRule;

class PublicReferenceFilters extends AdminPageRequest
{
    public function rules(): array
    {
        $professions = $this->routeIs('audience.public.references.index')
            ? $this->route('kind') === 'professions'
            : $this->routeIs('taxonomy.professions.index', 'taxonomy.professions.search');

        return [
            ...parent::rules(),
            'locale' => Fields::text(ManagedLanguage::MAX_CODE_LENGTH)->nullable(),
            'parent_id' => Fields::id()->nullable(),
            'q' => Fields::text(100)->nullable(),
            'include_narrower' => FluentRule::boolean()->sometimes(),
            'include_paths' => FluentRule::boolean()->sometimes(),
            'catalog' => FluentRule::boolean()->sometimes(),
            'codes' => FluentRule::list()->nullable()->max(20)->each(Fields::text(80)->required()->distinct()),
            'ids' => FluentRule::list()->nullable()->max(20)->each(Fields::id()->required()->distinct()),
            ...($professions ? [
                'group_names' => FluentRule::boolean()->sometimes(),
                'category_ids' => FluentRule::list()->sometimes(),
                'category_ids.*' => Fields::id()->required()->distinct(),
                'subcategory_ids' => FluentRule::list()->sometimes(),
                'subcategory_ids.*' => Fields::id()->required()->distinct(),
            ] : []),
        ];
    }

    public function after(): array
    {
        return [static function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $filters = $validator->validated();
            if (! isset($filters['category_ids']) && ! isset($filters['subcategory_ids'])) {
                return;
            }

            $invalid = JobTaxonomyFilters::invalid([$filters])[0] ?? null;
            if ($invalid !== null) {
                $validator->addFailure($invalid, 'Exists');
            }
        }];
    }
}
