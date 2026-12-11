<?php

namespace App\Http\Requests\Media;

use App\Models\Localization\ManagedLocale;
use App\Rules\CandidateProfiles\ValidImageFile;
use App\Rules\Fields;
use Illuminate\Foundation\Http\FormRequest;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

final class StorePublicImageRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        $languages = ManagedLocale::query()->where('active', true)->pluck('code')->all();

        return [
            'image' => ValidImageFile::rule()->required(),
            'alt_text' => FluentRule::array($languages)->max(24)->sometimes(),
            'alt_text.*' => Fields::text(180)->nullable(),
        ];
    }
}
