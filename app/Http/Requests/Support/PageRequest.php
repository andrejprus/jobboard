<?php

namespace App\Http\Requests\Support;

use App\Rules\Fields;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

class PageRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        return [
            'page' => Fields::page()->sometimes(),
            'include' => FluentRule::field()->missing(),
        ];
    }

    public function pageNumber(): int
    {
        return $this->safe()->integer('page', 1);
    }
}
