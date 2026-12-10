<?php

namespace App\Http\Requests\TranslationManagement;

use App\Actions\TranslationManagement\PlanMachineTranslation;
use App\Data\TranslationManagement\MachineTranslationPlan;
use App\Enums\TranslationManagement\TranslationDomain;
use App\Enums\TranslationManagement\TranslationProvider;
use App\Enums\TranslationManagement\TranslationTaskSelection;
use App\Rules\Fields;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

final class PlanMachineTranslationRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        return [
            'locale' => FluentRule::string()->required()->regex(Fields::LOCALE_PATTERN),
            'provider' => FluentRule::enum(TranslationProvider::class)->required(),
            'selection' => FluentRule::enum(TranslationTaskSelection::class)->required(),
            'domain' => FluentRule::enum(TranslationDomain::class, fn ($rule) => $rule->except([TranslationDomain::Dictionaries]))->nullable(),
            'group' => Fields::text(64)->nullable()->regex('/\A[a-zA-Z0-9_-]+\z/'),
            'keys' => $this->input('selection') === TranslationTaskSelection::Selected->value
                ? FluentRule::list()->required()->between(1, PlanMachineTranslation::MAX_KEYS)->each(Fields::text(160)->required()->distinct())
                : FluentRule::field()->missing(),
        ];
    }

    public function payload(): MachineTranslationPlan
    {
        $validated = $this->validated();

        return new MachineTranslationPlan(
            $validated['locale'], TranslationProvider::from($validated['provider']),
            TranslationTaskSelection::from($validated['selection']),
            isset($validated['domain']) ? TranslationDomain::from($validated['domain']) : null,
            $validated['group'] ?? null, $validated['keys'] ?? [],
        );
    }
}
