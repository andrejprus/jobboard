<?php

namespace App\Http\Requests\Media;

use App\Models\Localization\ManagedLocale;
use App\Rules\Fields;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use SanderMuller\FluentValidation\HasFluentRules;

final class UpdatePublicImageRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        return [
            'name' => Fields::text(150)->required(),
            'locale' => Fields::text(16)->required()->rule(Rule::exists(ManagedLocale::class, 'code')->where('active', true)),
            'alt_text' => Fields::text(180)->present()->nullable(),
        ];
    }
}
