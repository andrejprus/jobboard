<?php

namespace App\Http\Requests\JobCategories;

use App\Rules\Fields;
use App\Services\Localization\ManagedLanguage;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

final class StoreProfessionSuggestionRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        return [
            'company_id' => Fields::id()->nullable(),
            'profession_name' => Fields::text(150)->required()->min(2),
            'category_id' => Fields::id()->required(),
            'subcategory_id' => Fields::id()->required(),
            'description' => Fields::text(3000)->required(),
            'alternative_names' => FluentRule::list()->sometimes()->children(['*' => Fields::text(150)->required()->rule('distinct:ignore_case')]),
            'suggested_skills' => FluentRule::list()->sometimes()->children(['*' => Fields::text(150)->required()->rule('distinct:ignore_case')]),
            'locale' => Fields::text(ManagedLanguage::MAX_CODE_LENGTH)->required()->in(app(ManagedLanguage::class)->activeLanguages()->pluck('code')->all()),
            'justification' => Fields::text(1500)->required(),
            'author_id' => FluentRule::field()->missing(),
            'reviewer_id' => FluentRule::field()->missing(),
            'status' => FluentRule::field()->missing(),
            'profession_id' => FluentRule::field()->missing(),
            'review_note' => FluentRule::field()->missing(),
            'include' => FluentRule::field()->missing(),
        ];
    }

    protected function prepareForValidation(): void
    {
        $trim = static fn ($value) => is_string($value) ? Str::squish($value) : $value;
        $changes = [];
        if (is_string($this->input('profession_name'))) {
            $changes['profession_name'] = $trim($this->input('profession_name'));
        }
        foreach (['alternative_names', 'suggested_skills'] as $field) {
            if (is_array($this->input($field))) {
                $changes[$field] = array_map($trim, $this->input($field));
            }
        }
        $this->merge($changes);
    }

    public function suggestion(): array
    {
        $data = $this->safe();

        return [
            'profession_name' => $data['profession_name'],
            'category_id' => $data->integer('category_id'),
            'subcategory_id' => $data->integer('subcategory_id'),
            'description' => $data['description'],
            'alternative_names' => $data['alternative_names'] ?? [],
            'suggested_skills' => $data['suggested_skills'] ?? [],
            'locale' => $data['locale'],
            'justification' => $data['justification'],
        ];
    }
}
