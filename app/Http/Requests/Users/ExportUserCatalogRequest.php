<?php

namespace App\Http\Requests\Users;

use App\Http\Requests\Administration\SensitiveAccessRequest;
use App\Rules\Fields;
use SanderMuller\FluentValidation\FluentRule;

final class ExportUserCatalogRequest extends SensitiveAccessRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'ids' => FluentRule::list()->sometimes()->min(1)->max(100)
                ->each(Fields::id()->required()->distinct()),
        ];
    }
}
