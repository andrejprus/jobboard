<?php

namespace App\Http\Requests\JobCategories;

use App\Http\Requests\Administration\AdminPageRequest;
use App\Rules\Fields;
use App\Services\Localization\ManagedLanguage;
use SanderMuller\FluentValidation\FluentRule;

final class PublicReferenceFilters extends AdminPageRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'locale' => Fields::text(ManagedLanguage::MAX_CODE_LENGTH)->nullable(),
            'parent_id' => Fields::id()->nullable(),
            'q' => Fields::text(100)->nullable(),
            'include_narrower' => FluentRule::boolean()->sometimes(),
            'ids' => FluentRule::list()->nullable()->max(20)->each(Fields::id()->required()->distinct()),
        ];
    }
}
