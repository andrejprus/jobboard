<?php

namespace App\Http\Requests\Companies;

use App\Enums\Companies\CompanyDocumentVisibility;
use App\Enums\Companies\CompanyMediaType;
use App\Http\Requests\Recruitment\CompanyRecruitmentRequest;
use App\Models\Companies\CompanyOffice;
use App\Models\Jobs\JobFormDepartment;
use App\Models\Localization\ManagedLocale;
use App\Rules\CandidateProfiles\ValidImageFile;
use App\Services\Companies\CompanyMedia;
use App\Services\CompanyTeams\CompanyAccess;
use Illuminate\Validation\Rule;
use SanderMuller\FluentValidation\FluentRule;

final class CompanyMediaRequest extends CompanyRecruitmentRequest
{
    protected const ?string ABILITY = CompanyAccess::COMPANY_MANAGE;

    public function rules(): array
    {
        if ($this->isMethod('DELETE')) {
            return [];
        }

        if ($this->isMethod('PATCH')) {
            return $this->metadataRules();
        }

        $value = $this->input('type');
        $type = is_string($value) ? CompanyMediaType::tryFrom($value) : null;

        return [
            'type' => FluentRule::string()->required()->enum(CompanyMediaType::class),
            'image' => ValidImageFile::rule(($type ?? CompanyMediaType::Logo)->maximumKibibytes())->required(),
        ];
    }

    private function metadataRules(): array
    {
        $companyId = $this->scope()->company->id;
        $locales = ManagedLocale::query()->where('active', true)->pluck('code')->all() ?: [config('app.fallback_locale')];
        $rules = [
            'visibility' => ['sometimes', 'required', Rule::enum(CompanyDocumentVisibility::class)->only([CompanyDocumentVisibility::Public, CompanyDocumentVisibility::Private])],
            'focal_x' => ['nullable', 'numeric', 'between:0,100'],
            'focal_y' => ['nullable', 'numeric', 'between:0,100'],
            'sort_order' => ['sometimes', 'required', 'integer', 'between:0,10000'],
            'location_id' => ['nullable', 'integer', Rule::exists(CompanyOffice::class, 'id')->where('company_id', $companyId)],
            'department_id' => ['nullable', 'integer', Rule::exists(JobFormDepartment::class, 'id')->where('company_id', $companyId)],
            'translations' => ['sometimes', 'array:'.implode(',', $locales)],
            'translations.*' => ['array:'.implode(',', array_keys(CompanyMedia::TEXT_LIMITS))],
        ];
        foreach (CompanyMedia::TEXT_LIMITS as $field => $limit) {
            $rules[$field] = ['nullable', 'string', 'max:'.$limit];
            $rules['translations.*.'.$field] = $rules[$field];
        }

        return $rules;
    }
}
