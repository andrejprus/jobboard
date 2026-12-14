<?php

namespace App\Http\Requests\Users;

use App\Enums\Identity\Cabinet;
use App\Rules\Fields;
use App\Support\Identity\AccountEmail;
use Closure;
use Illuminate\Validation\Rules\Enum as EnumRule;
use SanderMuller\FluentValidation\FluentRule;

final class StoreManagedUserRequest extends ManagedUserNameRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'email' => Fields::email()->required()->bail()->rule(
                static function (string $attribute, string $value, Closure $fail): void {
                    if (AccountEmail::query($value)->exists()) {
                        $fail(__('jobboard_validation.duplicate_email'));
                    }
                }
            ),
            'role' => FluentRule::field()->required()->enum(Cabinet::class,
                fn (EnumRule $rule) => $rule->only([Cabinet::Candidate, Cabinet::Employer])),
        ];
    }
}
