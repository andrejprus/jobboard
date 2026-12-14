<?php

namespace App\Http\Requests\Notifications;

use App\Rules\Candidates\CandidateSearchFilters;
use App\Rules\Fields;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator;
use SanderMuller\FluentValidation\FluentRule;
use SanderMuller\FluentValidation\HasFluentRules;

final class StoreResumeAlertRequest extends FormRequest
{
    use HasFluentRules;

    public function rules(): array
    {
        return [
            'name' => Fields::text(255)->required(),
            'keywords' => Fields::text(255)->nullable(),
            'search_criteria' => FluentRule::array(array_keys(CandidateSearchFilters::rules()))->nullable()->max(50),
        ];
    }

    public function after(): array
    {
        return [static function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty() || empty($validator->validated()['search_criteria'])) {
                return;
            }

            try {
                CandidateSearchFilters::validated($validator->validated()['search_criteria']);
            } catch (ValidationException $exception) {
                foreach ($exception->errors() as $field => $messages) {
                    $validator->errors()->merge(['search_criteria.'.$field => $messages]);
                }
            }
        }];
    }
}
