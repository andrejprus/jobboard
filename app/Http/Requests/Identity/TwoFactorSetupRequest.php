<?php

namespace App\Http\Requests\Identity;

use App\Rules\Fields;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\HasFluentRules;

class TwoFactorSetupRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        return ['password' => Fields::text(1024)->required()];
    }
}
