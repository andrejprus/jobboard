<?php

namespace App\Http\Requests\Localization;

use App\Services\Localization\UiLanguageCatalog;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

final class PublicTranslationsRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        return [
            'groups' => FluentRule::array()->sometimes()->rule('list')->min(1)->max(24)
                ->each(FluentRule::string()->required()->distinct()->in(app(UiLanguageCatalog::class)->groups())),
        ];
    }

    /** @return list<string>|null */
    public function groups(): ?array
    {
        return $this->validated('groups');
    }
}
