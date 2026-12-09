<?php

namespace App\Http\Requests\Candidate;

use App\Validation\Career\CareerFiles;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\HasFluentRules;

final class StoreAvatarRequest extends FormRequest
{
    use HasFluentRules;

    public function authorize(): bool
    {
        return $this->user()?->can('profile.own') ?? false;
    }

    public function rules(): array
    {
        return [
            'avatar' => CareerFiles::image()->required(),
        ];
    }
}
