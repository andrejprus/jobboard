<?php

namespace App\Http\Requests\Identity;

use App\Rules\Fields;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\HasFluentRules;

final class ListClientTokensRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        return ['page' => Fields::page(), 'per_page' => Fields::perPage()];
    }
}
