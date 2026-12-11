<?php

namespace App\Http\Requests\Companies;

use App\Enums\Companies\CompanyDocumentType;
use App\Enums\Companies\CompanyDocumentVisibility;
use App\Http\Requests\Recruitment\CompanyRecruitmentRequest;
use App\Models\Localization\ManagedLocale;
use App\Services\CompanyTeams\CompanyAccess;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

final class SaveCompanyDocumentRequest extends CompanyRecruitmentRequest
{
    protected const ?string ABILITY = CompanyAccess::COMPANY_MANAGE;

    public function rules(): array
    {
        $locales = ManagedLocale::query()->where('active', true)->pluck('code')->all();
        if ($locales === []) {
            $locales = [config('app.fallback_locale')];
        }

        return [
            'title' => ['required', 'string', 'max:200'],
            'type' => ['required', Rule::enum(CompanyDocumentType::class)],
            'visibility' => ['required', Rule::enum(CompanyDocumentVisibility::class)],
            'file' => [$this->isMethod('POST') ? 'required' : 'prohibited', 'file', 'mimes:pdf,docx', 'extensions:pdf,docx', 'max:15360'],
            'translations' => ['sometimes', 'array:'.implode(',', $locales)],
            'translations.*' => ['nullable', 'string', 'max:200'],
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            $type = $this->input('type');
            $visibility = $this->input('visibility');
            $type = is_string($type) ? CompanyDocumentType::tryFrom($type) : null;
            $visibility = is_string($visibility) ? CompanyDocumentVisibility::tryFrom($visibility) : null;
            if ($type !== null && $visibility !== null && ! $type->allowsVisibility($visibility)) {
                $validator->errors()->add('visibility', __('validation.in', ['attribute' => __('validation.attributes.visibility')]));
            }
        }];
    }
}
