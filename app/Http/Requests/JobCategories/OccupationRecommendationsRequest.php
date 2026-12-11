<?php

namespace App\Http\Requests\JobCategories;

use App\Rules\Fields;
use App\Services\Localization\ManagedLanguage;
use Illuminate\Foundation\Http\FormRequest;

final class OccupationRecommendationsRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'locale' => Fields::text(ManagedLanguage::MAX_CODE_LENGTH)->nullable(),
            'specialization_id' => Fields::id()->nullable(),
        ];
    }
}
