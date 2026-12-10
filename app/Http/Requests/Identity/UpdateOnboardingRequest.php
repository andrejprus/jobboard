<?php

namespace App\Http\Requests\Identity;

use App\Enums\Identity\OnboardingOperation;
use App\Enums\Identity\OnboardingStep;
use App\Http\Requests\Companies\CompanyFilterRequest;
use Illuminate\Validation\Rule;
use SanderMuller\FluentValidation\FluentRule;

final class UpdateOnboardingRequest extends CompanyFilterRequest
{
    public function rules(): array
    {
        return [
            ...($this->routeIs('audience.employer.*') ? self::companyRules() : ['company_id' => FluentRule::field()->missing()]),
            'operation' => FluentRule::field()->required()->rule(Rule::enum(OnboardingOperation::class)),
            'step' => FluentRule::field()->requiredUnless('operation', OnboardingOperation::Finish->value)
                ->prohibitedIf('operation', OnboardingOperation::Finish->value)->rule(Rule::enum(OnboardingStep::class)),
            'version' => FluentRule::integer()->required()->min(0),
        ];
    }

    public function operation(): OnboardingOperation
    {
        return OnboardingOperation::from($this->validated('operation'));
    }

    public function step(): ?OnboardingStep
    {
        $value = $this->validated('step');

        return $value === null ? null : OnboardingStep::from($value);
    }

    public function version(): int
    {
        return $this->safe()->integer('version');
    }
}
