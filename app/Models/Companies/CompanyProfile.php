<?php

namespace App\Models\Companies;

use App\Enums\Companies\CompanyProfileVisibility;
use App\Enums\Companies\CompanySize;
use App\Enums\Companies\CompanyType;
use App\Models\Geography\City;
use App\Models\Geography\Country;
use App\Models\Geography\Region;
use App\Models\JobCategories\ReferenceEntry;
use App\Services\ContentManagement\RichTextDocument;
use Database\Factories\Companies\CompanyProfileFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property CompanyProfileVisibility $profile_visibility
 * @property CompanyType|null $company_type
 * @property string|null $short_name
 * @property string|null $tagline
 * @property int|null $ownership_type_id
 * @property int|null $legal_form_id
 * @property int|null $registration_country_id
 * @property int|null $parent_company_id
 * @property array<string, array<string, string|null>>|null $translations
 * @property array<string, bool>|null $privacy
 * @property list<string>|null $work_modes
 * @property list<string>|null $employment_types
 * @property array<string, mixed>|null $workplace
 * @property array<string, mixed>|null $career
 * @property array<string, mixed>|null $compensation
 * @property array<string, mixed>|null $settings
 * @property int $company_id
 * @property int|null $region_id
 * @property int|null $city_id
 * @property int|null $industry_id
 * @property int|null $employee_count
 * @property int|null $founded_year
 * @property string|null $legal_name
 * @property string|null $registration_number
 * @property string|null $vat_number
 * @property string|null $country
 * @property string|null $country_code
 * @property string|null $legal_address
 * @property string|null $office_address
 * @property string|null $industry
 * @property string|null $size
 * @property string|null $phone
 * @property string|null $email
 * @property string|null $cover_url
 * @property string|null $history
 * @property string|null $mission
 * @property string|null $culture
 * @property string|null $work_conditions
 * @property string|null $benefits
 * @property string|null $development
 * @property string|null $hiring_process
 * @property string|null $short_description
 * @property string|null $public_address
 * @property string|null $postal_code
 * @property string|null $public_email
 * @property string|null $public_phone
 * @property string|null $linkedin_url
 * @property string|null $facebook_url
 * @property string|null $office_hours
 * @property string|null $arrival_instructions
 * @property string|null $accessibility_info
 * @property string|null $products_services
 * @property string|null $careers_url
 * @property float|null $office_latitude
 * @property float|null $office_longitude
 * @property array<array-key, string>|null $social_links
 * @property list<string>|null $office_photos
 * @property list<string>|null $company_languages
 * @property array<string, array<string, mixed>>|null $media_metadata
 * @property array<string, string>|null $media
 * @property array<string, mixed>|null $description_document
 * @property array<string, mixed>|null $history_document
 * @property array<string, mixed>|null $mission_document
 * @property array<string, mixed>|null $culture_document
 * @property array<string, mixed>|null $work_conditions_document
 * @property array<string, mixed>|null $benefits_document
 * @property array<string, mixed>|null $development_document
 * @property array<string, mixed>|null $hiring_process_document
 * @property Carbon|null $demo_profile_seeded_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class CompanyProfile extends Model
{
    /** @use HasFactory<CompanyProfileFactory> */
    use HasFactory;

    protected $primaryKey = 'company_id';

    public $incrementing = false;

    public const int DESCRIPTION_LIMIT = 20000;

    public const PUBLIC_DETAIL_FIELDS = [
        'office_latitude', 'office_longitude', 'office_hours', 'arrival_instructions',
        'accessibility_info', 'products_services', 'careers_url',
    ];

    public const array MANAGEMENT_NARRATIVES = [
        'vision', 'values', 'team_description', 'management_style_description', 'employee_development_description',
        'work_life_balance_description', 'inclusion_description', 'communication_description',
        'career_development_description', 'compensation_description',
    ];

    public const array TRANSLATION_FIELDS = [
        'tagline', 'short_description', 'description', 'mission', 'history', 'culture', 'work_conditions',
        'benefits', 'development', 'hiring_process', 'products_services', ...self::MANAGEMENT_NARRATIVES,
    ];

    public const array VISIBILITY_SECTIONS = [
        'employees_count', 'salary_policy', 'company_contact_details', 'individual_employee_contacts',
        'headquarters_address', 'office_addresses', 'department_structure', 'public_team_members', 'certifications',
        'media_gallery', 'hiring_process', 'company_statistics', 'business_information',
    ];

    public const array LEGAL_FIELDS = [
        'registration_country_id', 'legal_form_id', 'parent_company_id', 'registration_date', 'license_expiration_date',
        'tax_number', 'registration_authority', 'authorized_representative', 'registered_office', 'company_group_name',
        'business_license_number', 'legal_postal_code',
    ];

    public const array MANAGEMENT_FIELDS = [
        'short_name', 'tagline', 'company_type', 'ownership_type_id', 'profile_visibility',
        'translations', 'privacy', 'work_modes', 'employment_types', 'workplace', 'career', 'compensation',
        'settings', ...self::MANAGEMENT_NARRATIVES, ...self::LEGAL_FIELDS,
    ];

    public const FIELDS = [
        'legal_name', 'registration_number', 'vat_number', 'country', 'country_code', 'region_id', 'city_id', 'legal_address', 'office_address',
        'industry', 'size', 'employee_count', 'founded_year', 'phone', 'email', 'social_links',
        'cover_url', 'office_photos', 'history', 'mission', 'culture', 'work_conditions',
        'benefits', 'development', 'hiring_process', 'short_description', 'industry_id', 'public_address',
        'postal_code', 'public_email', 'public_phone', 'linkedin_url', 'facebook_url', 'company_languages', ...self::PUBLIC_DETAIL_FIELDS,
        ...self::MANAGEMENT_FIELDS,
    ];

    public const NARRATIVE_DOCUMENTS = [
        'history_document', 'mission_document', 'culture_document', 'work_conditions_document',
        'benefits_document', 'development_document', 'hiring_process_document',
    ];

    public const DOCUMENT_FIELDS = ['description_document', ...self::NARRATIVE_DOCUMENTS];

    protected $fillable = [...self::FIELDS, ...self::DOCUMENT_FIELDS, 'company_id'];

    protected function casts(): array
    {
        return [
            'social_links' => 'array', 'office_photos' => 'array', 'employee_count' => 'integer', 'founded_year' => 'integer',
            'media_metadata' => 'array',
            'company_languages' => 'array', 'media' => 'array', 'industry_id' => 'integer',
            'office_latitude' => 'float', 'office_longitude' => 'float', 'demo_profile_seeded_at' => 'datetime',
            'profile_visibility' => CompanyProfileVisibility::class,
            'company_type' => CompanyType::class,
            'ownership_type_id' => 'integer',
            'registration_country_id' => 'integer',
            'legal_form_id' => 'integer',
            'parent_company_id' => 'integer',
            'registration_date' => 'immutable_date:Y-m-d',
            'license_expiration_date' => 'immutable_date:Y-m-d',
            'translations' => 'array',
            'privacy' => 'array',
            'work_modes' => 'array',
            'employment_types' => 'array',
            'workplace' => 'array',
            'career' => 'array',
            'compensation' => 'array',
            'settings' => 'array',
            'description_document' => 'array',
            'history_document' => 'array',
            'mission_document' => 'array',
            'culture_document' => 'array',
            'work_conditions_document' => 'array',
            'benefits_document' => 'array',
            'development_document' => 'array',
            'hiring_process_document' => 'array',
        ];
    }

    public function discloses(string $section): bool
    {
        return in_array($section, self::VISIBILITY_SECTIONS, true) && ($this->privacy[$section] ?? true);
    }

    /** @param Builder<self> $query */
    public function scopeDisclosing(Builder $query, string $section): void
    {
        if (! in_array($section, self::VISIBILITY_SECTIONS, true)) {
            $query->whereKey([]);

            return;
        }

        $field = 'privacy->'.$section;
        $query->where(fn (Builder $privacy) => $privacy->whereNull($field)->orWhere($field, true));
    }

    public function sizeGroup(): ?CompanySize
    {
        return CompanySize::forEmployees($this->employee_count) ?? CompanySize::tryFrom($this->size ?? '');
    }

    public function translated(string $field, string $locale, ?string $default = null): ?string
    {
        if (! in_array($field, self::TRANSLATION_FIELDS, true)) {
            return $default;
        }

        return $this->translations[$locale][$field] ?? $default;
    }

    /** @return BelongsTo<ReferenceEntry, $this> */
    public function ownershipType(): BelongsTo
    {
        return $this->belongsTo(ReferenceEntry::class, 'ownership_type_id')->where('kind', 'ownership_types');
    }

    /** @return BelongsTo<ReferenceEntry, $this> */
    public function legalForm(): BelongsTo
    {
        return $this->belongsTo(ReferenceEntry::class, 'legal_form_id')->where('kind', 'legal_forms');
    }

    /** @return BelongsTo<Country, $this> */
    public function registrationCountry(): BelongsTo
    {
        return $this->belongsTo(Country::class, 'registration_country_id');
    }

    /** @return BelongsTo<Company, $this> */
    public function parentCompany(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'parent_company_id');
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** @return BelongsTo<ReferenceEntry, $this> */
    public function industryReference(): BelongsTo
    {
        return $this->belongsTo(ReferenceEntry::class, 'industry_id')->where('kind', 'industries');
    }

    /** @return BelongsTo<Country, $this> */
    public function countryReference(): BelongsTo
    {
        return $this->belongsTo(Country::class, 'country_code', 'code');
    }

    /** @return BelongsTo<Region, $this> */
    public function regionReference(): BelongsTo
    {
        return $this->belongsTo(Region::class, 'region_id');
    }

    /** @return BelongsTo<City, $this> */
    public function cityReference(): BelongsTo
    {
        return $this->belongsTo(City::class, 'city_id');
    }

    public function descriptionDocumentMatching(?string $description): ?array
    {
        return self::matchingDescriptionDocument($this->getAttribute('description_document'), $description);
    }

    public static function matchingDescriptionDocument(mixed $document, ?string $description): ?array
    {
        return is_array($document) && trim(RichTextDocument::plain($document)) === $description ? $document : null;
    }
}
