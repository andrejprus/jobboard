<?php

namespace App\Http\Requests\Identity;

use App\Enums\Identity\DeviceTokenAbility;
use Illuminate\Validation\Rule;
use SanderMuller\FluentValidation\FluentRule;

final class IssueScopedClientTokenRequest extends IssueClientTokenRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'abilities' => FluentRule::array()->sometimes()->rule('list')->between(1, 3)
                ->each(FluentRule::string()->required()->distinct()->rule(Rule::in(DeviceTokenAbility::values()))),
        ];
    }
}
