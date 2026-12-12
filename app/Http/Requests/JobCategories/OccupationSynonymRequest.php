<?php

namespace App\Http\Requests\JobCategories;

use App\Enums\JobCategories\OccupationAliasKind;
use App\Http\Requests\Administration\AdminPageRequest;
use App\Rules\Fields;
use App\Services\Localization\ManagedLanguage;
use Illuminate\Support\Str;
use SanderMuller\FluentValidation\FluentRule;

final class OccupationSynonymRequest extends AdminPageRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('name'))) {
            $this->merge(['name' => Str::squish($this->input('name'))]);
        }
    }

    public function rules(): array
    {
        $languages = app(ManagedLanguage::class)->activeLanguages()->pluck('code')->all();
        $common = ['locale' => Fields::text(ManagedLanguage::MAX_CODE_LENGTH)->required()->in($languages)];
        if ($this->isMethod('GET')) {
            return [...parent::rules(), ...$common];
        }

        return [
            ...$common,
            'name' => Fields::text(500)->required()->regex('/[\p{L}\p{N}]/u'),
            'kind' => FluentRule::enum(OccupationAliasKind::class)->required(),
            'active' => FluentRule::boolean()->required(),
            'revision' => $this->isMethod('PATCH') ? FluentRule::string()->required()->regex('/^[a-f0-9]{64}$/D') : FluentRule::field()->missing(),
            'reference_id' => FluentRule::field()->missing(),
            'source' => FluentRule::field()->missing(),
            'normalized' => FluentRule::field()->missing(),
        ];
    }
}
