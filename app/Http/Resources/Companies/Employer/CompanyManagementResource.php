<?php

namespace App\Http\Resources\Companies\Employer;

use App\Models\Companies\Company;
use App\Models\Companies\CompanyCatalogSelection;
use App\Models\Companies\CompanyCertification;
use App\Models\Companies\CompanyContact;
use App\Models\Companies\CompanyHiringStage;
use App\Models\Companies\CompanyOffice;
use App\Models\Companies\CompanyProfile;
use App\Models\Companies\CompanySocialLink;
use App\Models\Jobs\JobFormDepartment;
use App\Models\Notifications\RecruitmentActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Arr;

/** @mixin Company */
final class CompanyManagementResource extends JsonResource
{
    public function __construct(Company $company, private readonly ?CompanyProfile $profile, private readonly array $options)
    {
        parent::__construct($company);
    }

    public function toArray(Request $request): array
    {
        return [
            ...$this->options,
            'company_status' => $this->company_status->value,
            'profile_revision' => $this->profile_revision,
            'profile_completion' => $this->completion(),
            'offices' => $this->whenLoaded('offices', fn () => $this->offices->map(
                fn (CompanyOffice $office) => [...self::fields($office, CompanyOffice::FIELDS), 'country_code' => $office->country?->code],
            )),
            'departments' => $this->whenLoaded('departments', fn () => $this->departments->map(
                fn (JobFormDepartment $department) => self::fields($department, JobFormDepartment::FIELDS),
            )),
            'contacts' => $this->whenLoaded('contacts', fn () => $this->contacts->map(
                fn (CompanyContact $contact) => self::fields($contact, CompanyContact::FIELDS),
            )),
            'company_social_links' => $this->whenLoaded('socialLinks', fn () => $this->socialLinks->map(
                fn (CompanySocialLink $link) => self::fields($link, CompanySocialLink::FIELDS),
            )),
            'catalog_selections' => $this->whenLoaded('catalogSelections', fn () => $this->catalogSelections->map(
                fn (CompanyCatalogSelection $entry) => self::fields($entry, CompanyCatalogSelection::FIELDS),
            )),
            'hiring_stages' => $this->whenLoaded('hiringStages', fn () => $this->hiringStages->map(
                fn (CompanyHiringStage $stage) => self::fields($stage, CompanyHiringStage::FIELDS),
            )),
            'certifications' => $this->whenLoaded('certifications', fn () => $this->certifications->map(
                fn (CompanyCertification $certificate) => self::fields($certificate, [...CompanyCertification::FIELDS, 'verification_status']),
            )),
            'profile_history' => $this->whenLoaded('profileActivity', fn () => $this->profileActivity->map(
                fn (RecruitmentActivity $activity) => [
                    'id' => $activity->id,
                    'created_at' => $activity->created_at->toIso8601String(),
                    'fields' => array_values(array_filter($activity->getAttribute('details')['fields'] ?? [], is_string(...))),
                ],
            )),
        ];
    }

    private function completion(): array
    {
        $profile = $this->profile;
        $checks = [
            'name' => filled($this->name),
            'short_description' => filled($profile?->short_description),
            'description' => filled($this->description),
            'industry_id' => filled($profile?->industry_id),
            'headquarters_address' => filled($profile?->country_code) || ($this->relationLoaded('offices') && $this->offices->contains(
                fn (CompanyOffice $office) => $office->is_headquarters && $office->is_active && $office->country_id !== null,
            )),
            'logo' => filled($this->logo),
        ];
        $missing = array_keys(array_filter($checks, static fn (bool $present) => ! $present));

        return ['percent' => (int) round((count($checks) - count($missing)) * 100 / count($checks)), 'missing' => $missing];
    }

    private static function fields(Model $model, array $fields): array
    {
        $keys = ['id', ...$fields];

        return array_replace(array_fill_keys($keys, null), Arr::only($model->attributesToArray(), $keys));
    }
}
