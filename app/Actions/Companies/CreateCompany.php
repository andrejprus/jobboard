<?php

namespace App\Actions\Companies;

use App\Data\Companies\CompanyData;
use App\Exceptions\ApiProblem;
use App\Models\Companies\Company;
use App\Models\Companies\CompanyProfile;
use App\Models\Users\User;
use App\Services\Companies\CompanySlug;
use App\Services\ContentManagement\RichTextDocument;
use App\Services\Geography\CompanyLocation;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class CreateCompany
{
    public function __construct(private readonly SaveCompanyManagement $management) {}

    public function __invoke(User $actor, CompanyData $data): Company
    {
        $document = $data->descriptionDocument === null
            ? null
            : RichTextDocument::document($data->descriptionDocument, 'description_document', CompanyProfile::DESCRIPTION_LIMIT);
        $attributes = $data->attributes;
        if ($document !== null) {
            $description = trim(RichTextDocument::plain($document));
            $attributes['description'] = $description === '' ? null : $description;
        }

        try {
            return $this->create($actor, $data, $attributes, $document);
        } catch (UniqueConstraintViolationException $error) {
            if ($data->slug !== null && Company::query()->where('slug', $data->slug)->exists()) {
                throw ValidationException::withMessages(['slug' => __('validation.unique', ['attribute' => __('validation.attributes.slug')])]);
            }

            throw $error;
        }
    }

    private function create(User $actor, CompanyData $data, array $attributes, ?array $document): Company
    {
        return DB::transaction(function () use ($actor, $data, $attributes, $document) {
            $owner = User::query()->lockForUpdate()->findOrFail($actor->id);
            abort_unless($owner->isEmployer() && ! $owner->isBlocked(), 403);
            ApiProblem::when($owner->company()->exists(), 409, 'jobboard_validation.company_exists');

            $company = $owner->company()->create([
                ...$attributes,
                'name' => $data->name,
                'slug' => $data->slug ?? CompanySlug::forName($data->name, $data->registration === null ? 5 : 10),
            ]);

            $profile = $data->profile === [] ? [] : CompanyLocation::merge(new CompanyProfile, $data->profile);
            if ($registration = $data->registration) {
                $profile = [
                    'legal_name' => $data->name,
                    'registration_number' => $registration->number,
                    'country' => strtoupper($registration->country),
                    'country_code' => $registration->country,
                    'region_id' => $registration->regionId,
                    'city_id' => $registration->cityId,
                    'phone' => $registration->phone,
                    'email' => $registration->email,
                ];
            }
            if ($document !== null && $attributes['description'] !== null) {
                $profile['description_document'] = $document;
            }
            if ($profile !== [] && $profile !== ['description_document' => null]) {
                $company->publicProfile()->create($this->management->normalize($company, new CompanyProfile, $actor, $profile));
            }

            return $company;
        }, attempts: 3);
    }
}
