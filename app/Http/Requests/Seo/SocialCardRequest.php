<?php

namespace App\Http\Requests\Seo;

use App\Services\Localization\ManagedLanguage;
use App\Services\Seo\Social\SocialCards;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

final class SocialCardRequest extends FormRequest
{
    use HasFluentRules;

    public const NO_STORE_HEADERS = ['Cache-Control' => 'no-store'];

    public function authorize(SocialCards $cards): bool
    {
        $query = $this->query->all();

        return $cards->allows(
            (string) $this->route('fingerprint'), $query['path'] ?? null, $query['lang'] ?? null, $query['signature'] ?? null,
        );
    }

    public function rules(): array
    {
        return [
            'path' => FluentRule::string()->required()->max(330),
            'lang' => FluentRule::string()->required()->max(ManagedLanguage::MAX_CODE_LENGTH),
            'signature' => FluentRule::string()->required()->exactly(64),
        ];
    }

    public function validationData(): array
    {
        return $this->query->all();
    }

    protected function failedAuthorization(): never
    {
        abort(404, headers: self::NO_STORE_HEADERS);
    }

    public function sourcePath(): string
    {
        return $this->validated('path');
    }

    public function sourceLocale(): string
    {
        return $this->validated('lang');
    }
}
