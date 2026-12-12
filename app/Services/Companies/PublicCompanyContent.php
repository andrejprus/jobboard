<?php

namespace App\Services\Companies;

use App\Models\Companies\Company;
use App\Models\Companies\CompanyOffice;
use App\Models\Companies\CompanyProfile;
use App\Rules\SafeUrl;
use App\Services\JobCategories\ReferenceCatalog;
use App\Services\Localization\ManagedLanguage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/** Shared published fields for HTML, public JSON and metadata. */
final readonly class PublicCompanyContent
{
    public function __construct(private ManagedLanguage $languages) {}

    public static function description(Company $company): ?string
    {
        $profile = $company->relationLoaded('publicProfile') ? $company->publicProfile : null;
        if ($profile?->discloses('business_information') === false) {
            return null;
        }

        return $profile?->translated('description', app()->getLocale(), $company->description) ?? $company->description;
    }

    public static function relationLabel(Model $model, string $relation): ?string
    {
        $entry = $model->relationLoaded($relation) ? $model->getRelation($relation) : null;

        return $entry instanceof Model ? ReferenceCatalog::label($entry, app()->getLocale(), config('app.fallback_locale')) : null;
    }

    /** @return Collection<int, CompanyOffice> */
    public static function offices(Company $company): Collection
    {
        $profile = $company->publicProfile;
        if ($profile?->discloses('office_addresses') === false || ! $company->relationLoaded('offices')) {
            return collect();
        }

        return $company->offices->filter(fn (CompanyOffice $office): bool => ! $office->is_headquarters
            || $profile?->discloses('headquarters_address') !== false);
    }

    public static function officeAddress(CompanyOffice $office): ?string
    {
        return implode(', ', array_filter([
            trim(implode(' ', array_filter([$office->street, $office->building_number, $office->office_number]))),
            $office->postal_code, self::relationLabel($office, 'city'),
            self::relationLabel($office, 'region'), self::relationLabel($office, 'country'),
        ])) ?: null;
    }

    public function present(Company $company): array
    {
        $profile = $company->publicProfile;
        $labels = $this->languages->pageLabels('company');
        $label = static fn (string $key): string => $labels[$key] ?? $key;
        $locale = app()->getLocale();
        $business = $profile?->discloses('business_information') ?? true;
        $hq = $profile?->discloses('headquarters_address') ?? true;
        $contacts = $profile?->discloses('company_contact_details') ?? true;

        $details = [];
        foreach (['tagline', 'products_services', 'mission', 'vision', 'values', 'culture', 'work_conditions', 'benefits', 'development',
            'team_description', 'management_style_description', 'employee_development_description', 'work_life_balance_description',
            'inclusion_description', 'communication_description', 'career_development_description', 'hiring_process',
            'office_hours', 'arrival_instructions', 'accessibility_info', 'compensation_description'] as $field) {
            $allowed = match ($field) {
                'office_hours', 'arrival_instructions', 'accessibility_info' => $hq,
                'hiring_process' => $profile?->discloses('hiring_process') ?? true,
                'compensation_description' => $profile?->discloses('salary_policy') ?? true,
                default => $business,
            };
            $value = $allowed ? $profile?->translated($field, $locale, $profile?->getAttribute($field)) : null;
            if (filled($value)) {
                $publicKey = 'company.public.field.'.$field;
                $details[] = ['label' => $label(isset($labels[$publicKey]) ? $publicKey : 'company.manager.field.'.$field), 'value' => $value];
            }
        }
        $history = $business ? $profile?->translated('history', $locale, $profile?->history) : null;
        if (filled($history) && filled(self::description($company))) {
            $details[] = ['label' => $label('company.public.field.history'), 'value' => $history];
        }

        $links = $contacts ? $this->contactLinks($company, $profile, $label) : [];
        if ($hq && $profile?->office_latitude !== null && $profile->office_longitude !== null) {
            $links[self::mapLink($profile->office_latitude, $profile->office_longitude)] = $label('company.public.openMap');
        }

        $offices = self::offices($company)->map(static fn (CompanyOffice $office): array => [
            'name' => $office->name, 'address' => self::officeAddress($office),
            'description' => $office->description, 'opening_hours' => $office->opening_hours,
            'map' => $office->latitude === null || $office->longitude === null ? null : self::mapLink($office->latitude, $office->longitude),
        ])->all();

        $documents = $business && $company->relationLoaded('documents') ? $company->documents->map(
            static fn ($document): array => [
                'title' => $document->translations[$locale] ?? $document->title,
                'url' => route('audience.public.company-documents.download', ['company' => $company->slug, 'document' => $document->id], false),
            ],
        )->all() : [];
        $publicCatalog = $business && $company->relationLoaded('catalogSelections') ? $company->catalogSelections : collect();
        $tags = [];
        if ($company->relationLoaded('jobDirections') && $company->getRelation('jobDirections')) {
            $tags[] = [
                'heading' => $label('company.public.jobDirections'),
                'items' => array_map(static fn (array $row) => $row['name'].' ('.$row['jobs_count'].')', $company->getRelation('jobDirections')),
            ];
        }
        foreach (['benefits' => 'company.public.benefits', 'technologies' => 'company.public.technologies',
            'culture_attributes' => 'company.public.culture', 'workplace_facilities' => 'company.directory.field.facility_ids'] as $kind => $key) {
            $items = $publicCatalog->where('kind', $kind)->map(fn ($item) => self::relationLabel($item, 'reference'))->filter()->values()->all();
            if ($items !== []) {
                $tags[] = ['heading' => $label($key), 'items' => $items];
            }
        }

        return [
            'title' => $label('company.public.contact'),
            'address' => $hq && filled($profile?->public_address) ? trim($profile->public_address.' '.$profile->postal_code) : null,
            'details' => $details,
            'links' => $links,
            'offices' => $offices,
            'offices_title' => $label('company.public.locations'),
            'map_label' => $label('company.public.openMap'),
            'documents' => $documents,
            'documents_title' => $label('company.public.documents'),
            'catalog' => $tags,
        ];
    }

    private function contactLinks(Company $company, ?CompanyProfile $profile, callable $label): array
    {
        $links = [];
        foreach (['company.public.website' => $company->website, 'company.public.field.careers_url' => $profile?->careers_url,
            'company.public.linkedin' => $profile?->linkedin_url, 'company.public.facebook' => $profile?->facebook_url] as $key => $url) {
            if (SafeUrl::allows($url)) {
                $links[$url] = $label($key);
            }
        }
        foreach ($profile->social_links ?? [] as $url) {
            if (SafeUrl::allows($url)) {
                $links[$url] ??= parse_url($url, PHP_URL_HOST);
            }
        }
        foreach ($company->relationLoaded('socialLinks') ? $company->socialLinks : [] as $social) {
            if (SafeUrl::allows($social->url)) {
                $links[$social->url] = $social->label ?: self::relationLabel($social, 'platform');
            }
        }

        $email = $profile?->public_email;
        $phone = $profile?->public_phone;
        if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $links['mailto:'.$email] = $email;
        }
        if ($phone !== null && preg_match('/^\+?[\d ().-]{5,35}$/D', $phone)) {
            $links['tel:'.preg_replace('/[^+0-9]/', '', $phone)] = $phone;
        }
        foreach ($company->relationLoaded('contacts') ? $company->contacts : [] as $contact) {
            if ($contact->contact_person && $profile?->discloses('individual_employee_contacts') === false) {
                continue;
            }
            $isEmail = str_ends_with($contact->kind->value, '_email');
            $value = $contact->value;
            if ($isEmail && filter_var($value, FILTER_VALIDATE_EMAIL)) {
                $links['mailto:'.$value] = $value;
            } elseif (! $isEmail && preg_match('/^\+?[\d ().-]{5,35}$/D', $value)) {
                $links['tel:'.preg_replace('/[^+0-9]/', '', $value)] = $value;
            }
        }

        return $links;
    }

    private static function mapLink(float $latitude, float $longitude): string
    {
        return "https://www.openstreetmap.org/?mlat={$latitude}&mlon={$longitude}#map=17/{$latitude}/{$longitude}";
    }
}
