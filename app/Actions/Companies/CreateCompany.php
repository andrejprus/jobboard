<?php

namespace App\Actions\Companies;

use App\Data\Companies\CompanyData;
use App\Models\Companies\Company;
use App\Models\Users\User;
use App\Services\Companies\CompanySlug;
use App\Services\ContentManagement\RichTextDocument;
use Illuminate\Support\Facades\DB;

final class CreateCompany
{
    public function __invoke(User $actor, CompanyData $data): Company
    {
        $document = $data->descriptionDocument === null
            ? null
            : RichTextDocument::document($data->descriptionDocument, 'description_document', 10000);
        $attributes = $data->attributes;
        if ($document !== null) {
            $description = trim(RichTextDocument::plain($document));
            $attributes['description'] = $description === '' ? null : $description;
        }

        return DB::transaction(function () use ($actor, $data, $attributes, $document) {
            $owner = User::query()->lockForUpdate()->findOrFail($actor->id);
            abort_unless($owner->isEmployer() && ! $owner->isBlocked(), 403);
            abort_if($owner->company()->exists(), 409, __('jobboard_validation.company_exists'));

            $company = $owner->company()->create([
                ...$attributes,
                'name' => $data->name,
                'slug' => CompanySlug::forName($data->name, $data->registration === null ? 5 : 10),
            ]);

            $profile = [];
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
            if ($profile !== []) {
                $company->publicProfile()->create($profile);
            }

            return $company;
        }, attempts: 3);
    }
}
