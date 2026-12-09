<?php

namespace App\Http\Requests\Admin;

use SanderMuller\FluentValidation\FluentRule;

final class PublicReferenceFilters extends AdminFilters
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'parent_id' => FluentRule::integer()->nullable()->min(1),
        ];
    }
}
