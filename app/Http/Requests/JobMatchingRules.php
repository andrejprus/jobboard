<?php

namespace App\Http\Requests;

final class JobMatchingRules
{
    public static function rules(): array
    {
        return [
            'screening_questions' => 'nullable|array|list|max:10',
            'screening_questions.*' => 'required|string|min:3|max:500|distinct',
            'matching_requirements' => 'nullable|array:minimum_experience_years,maximum_salary,salary_currency,salary_period,work_format,education_level,language,language_level',
            'matching_requirements.minimum_experience_years' => 'nullable|numeric|min:0|max:100',
            'matching_requirements.maximum_salary' => 'nullable|numeric|min:0|max:1000000000',
            'matching_requirements.salary_currency' => 'required_with:matching_requirements.maximum_salary|nullable|alpha:ascii|size:3',
            'matching_requirements.salary_period' => 'required_with:matching_requirements.maximum_salary|nullable|in:hour,month,year',
            'matching_requirements.work_format' => 'nullable|string|max:150',
            'matching_requirements.education_level' => 'nullable|string|max:150',
            'matching_requirements.language' => 'required_with:matching_requirements.language_level|nullable|string|max:100',
            'matching_requirements.language_level' => 'required_with:matching_requirements.language|nullable|in:A1,A2,B1,B2,C1,C2,native',
        ];
    }
}
