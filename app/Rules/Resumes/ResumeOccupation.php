<?php

namespace App\Rules\Resumes;

use App\Models\JobCategories\ReferenceEntry;
use App\Rules\Fields;
use App\Rules\JobCategories\OccupationPath;
use Illuminate\Validation\ValidationException;
use SanderMuller\FluentValidation\FluentRule;

final class ResumeOccupation
{
    public const KINDS = [
        'category_key' => 'categories',
        'subcategory_code' => 'subcategories',
        'profession_code' => 'professions',
    ];

    public static function rules(bool $editable = true): array
    {
        $rules = [];
        foreach (array_keys(self::KINDS) as $field) {
            $rules[$field] = $editable ? Fields::text(80)->nullable() : FluentRule::field()->missing();
        }
        foreach (['category_id', 'subcategory_id', 'profession_id', 'occupation_label'] as $field) {
            $rules[$field] = FluentRule::field()->missing();
        }

        return $rules;
    }

    public static function only(?array $values): array
    {
        return array_intersect_key($values ?? [], self::KINDS);
    }

    public static function resolve(array $values): array
    {
        $codes = OccupationPath::codes(self::only($values));
        if (isset($codes['category_key']) && ! isset($codes['subcategory_code']) && ! isset($codes['profession_code'])
            && ! ReferenceEntry::query()->where('kind', 'categories')->where('code', $codes['category_key'])
                ->where('active', true)->withoutInactiveAncestors()->exists()) {
            throw ValidationException::withMessages(['category_key' => __('jobboard_validation.occupation_branch')]);
        }

        return array_filter($codes, static fn ($value) => $value !== null);
    }
}
