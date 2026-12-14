<?php

namespace App\Http\Requests\Companies;

use App\Enums\Companies\CompanyDocumentType;
use App\Enums\Companies\CompanyDocumentVisibility;
use App\Http\Requests\Recruitment\CompanyRecruitmentRequest;
use App\Models\Localization\ManagedLocale;
use App\Services\CompanyTeams\CompanyAccess;
use Illuminate\Validation\Validator;
use SanderMuller\FluentValidation\FluentRule;

final class SaveCompanyDocumentRequest extends CompanyRecruitmentRequest
{
    protected const ?string ABILITY = CompanyAccess::COMPANY_MANAGE;

    public function rules(): array
    {
        $fullMetadata = $this->isMethod('PATCH') ? $this->hasAny(['type', 'visibility', 'translations']) : true;
        $locales = $this->has('translations') ? ManagedLocale::query()->where('active', true)->pluck('code')->all() : [];
        if ($locales === []) {
            $locales = [config('app.fallback_locale')];
        }

        return [
            'title' => FluentRule::string()
                ->required()
                ->max(200),
            'type' => FluentRule::field()
                ->requiredIf($fullMetadata)
                ->enum(CompanyDocumentType::class),
            'visibility' => FluentRule::field()
                ->requiredIf($fullMetadata)
                ->enum(CompanyDocumentVisibility::class),
            'file' => [$this->isMethod('POST') ? 'required' : 'prohibited', 'file', 'mimes:pdf,docx', 'extensions:pdf,docx', 'max:15360'],
            'translations' => FluentRule::field()
                ->sometimes()
                ->rule('array:'.implode(',', $locales)),
            'translations.*' => FluentRule::string()
                ->nullable()
                ->max(200),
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
