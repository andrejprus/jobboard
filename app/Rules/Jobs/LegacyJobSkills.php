<?php

namespace App\Rules\Jobs;

use App\Rules\BatchedIds;

use App\Queries\JobCategories\NativeReferences;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Validator;

final class LegacyJobSkills
{
    public static function check(Validator $validator): void
    {
        if ($validator->errors()->has('skills')) {
            return;
        }
        $ids = array_filter(
            $validator->getData()['skills'] ?? [],
            fn ($id, $index) => ! $validator->errors()->has("skills.{$index}"),
            ARRAY_FILTER_USE_BOTH,
        );
        foreach (BatchedIds::missing($ids, NativeReferences::active(DB::table('skills'), 'skills', 'skills')) as $index) {
            $field = "skills.{$index}";
            $validator->errors()->add($field, __('validation.exists', ['attribute' => $validator->getDisplayableAttribute($field)]));
        }
    }
}
