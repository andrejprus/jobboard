<?php

namespace App\Http\Requests\SavedSearches;

use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

final class RenameSavedSearchRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        return ['title' => FluentRule::string()->required()->max(100)];
    }
}
