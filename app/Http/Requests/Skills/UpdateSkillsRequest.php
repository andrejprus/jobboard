<?php

namespace App\Http\Requests\Skills;

use App\Rules\BatchedIds;
use App\Rules\Fields;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Validator;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

final class UpdateSkillsRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        return [
            'skills' => FluentRule::list()->present()->max(50)->each(Fields::id()->required()->distinct()),
        ];
    }

    public function after(): array
    {
        return [static function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            foreach (BatchedIds::missing($validator->validated()['skills'], DB::table('skills')) as $index) {
                $attribute = 'skills.'.$index;
                $validator->errors()->add($attribute, __('validation.exists', [
                    'attribute' => $validator->getDisplayableAttribute($attribute),
                ]));
            }
        }];
    }
}
