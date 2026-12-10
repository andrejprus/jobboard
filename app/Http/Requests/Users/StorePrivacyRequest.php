<?php

namespace App\Http\Requests\Users;

use App\Enums\Users\PrivacyRequestKind;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

final class StorePrivacyRequest extends FormRequest
{
    use HasFluentRules;

    public function authorize(): bool
    {
        return $this->user()?->can('settings.own') ?? false;
    }

    public function rules(): array
    {
        return [
            'kind' => FluentRule::field()->required()->enum(PrivacyRequestKind::class),
        ];
    }
}
