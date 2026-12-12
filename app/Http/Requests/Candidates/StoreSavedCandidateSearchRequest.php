<?php

namespace App\Http\Requests\Candidates;

use App\Http\Requests\Companies\CompanyFilterRequest;
use App\Rules\Candidates\CandidateSearchFilters;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Validator;
use SanderMuller\FluentValidation\FluentRule;

final class StoreSavedCandidateSearchRequest extends CompanyFilterRequest
{
    private array $filters;

    public function rules(): array
    {
        return [
            ...parent::rules(),
            'name' => FluentRule::string()->required()->max(150),
            'filters' => FluentRule::array(array_keys(CandidateSearchFilters::rules()))->required(),
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            try {
                $this->filters = CandidateSearchFilters::validated($validator->validated()['filters']);
            } catch (ValidationException $exception) {
                foreach ($exception->errors() as $field => $messages) {
                    $validator->errors()->merge(['filters.'.$field => $messages]);
                }
            }
        }];
    }

    public function filters(): array
    {
        return $this->filters;
    }
}
