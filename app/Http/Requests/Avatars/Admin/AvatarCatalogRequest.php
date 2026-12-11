<?php

namespace App\Http\Requests\Avatars\Admin;

use App\Http\Requests\Support\PageRequest;
use App\Rules\Fields;
use SanderMuller\FluentValidation\FluentRule;

final class AvatarCatalogRequest extends PageRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'q' => Fields::text(120)->nullable(),
            'usage' => Fields::text(6)->sometimes()->in(['used', 'unused']),
            'assignable' => FluentRule::boolean()->sometimes(),
            'per_page' => Fields::perPage()->sometimes(),
        ];
    }

    public function pageSize(): int
    {
        return $this->safe()->integer('per_page', 24);
    }
}
