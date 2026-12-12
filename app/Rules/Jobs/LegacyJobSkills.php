<?php

namespace App\Rules\Jobs;

use App\Models\Skills\Skill;
use App\Rules\BatchedIds;
use Illuminate\Validation\Validator;

final class LegacyJobSkills
{
    public static function check(Validator $validator): void
    {
        $ids = [];
        foreach (['skills', 'required_skill_ids', 'preferred_skill_ids'] as $name) {
            $list = $validator->getData()[$name] ?? null;
            if (! is_array($list) || $validator->errors()->has($name)) {
                continue;
            }

            foreach ($list as $index => $id) {
                if (! $validator->errors()->has($name.'.'.$index)) {
                    $ids[$name.'.'.$index] = $id;
                }
            }
        }
        foreach (BatchedIds::missing($ids, Skill::query()->visibleForDiscovery()) as $field) {
            $validator->errors()->add($field, __('validation.exists', ['attribute' => $validator->getDisplayableAttribute($field)]));
        }
    }
}
