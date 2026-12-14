<?php

namespace App\Http\Requests\JobCategories;

use App\Rules\Fields;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

final class UpdateOccupationLinksRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        return [
            'revision' => FluentRule::string()->required()->regex('/^[a-f0-9]{64}$/D'),
            'reference_ids' => FluentRule::list()->present()->children(['*' => Fields::id()->required()->distinct()]),
        ];
    }
}
