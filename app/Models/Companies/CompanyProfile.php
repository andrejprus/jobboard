<?php

namespace App\Models\Companies;

use App\Models\Geography\City;
use App\Models\Geography\Country;
use App\Models\Geography\Region;
use App\Models\JobCategories\ReferenceEntry;
use App\Services\ContentManagement\RichTextDocument;
use Database\Factories\Companies\CompanyProfileFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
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

    public const FIELDS = [
        'legal_name', 'registration_number', 'vat_number', 'country', 'country_code', 'region_id', 'city_id', 'legal_address', 'office_address',
        'industry', 'size', 'employee_count', 'founded_year', 'phone', 'email', 'social_links',
        'cover_url', 'office_photos', 'history', 'mission', 'culture', 'work_conditions',
        'benefits', 'development', 'hiring_process', 'short_description', 'industry_id', 'public_address',
        'postal_code', 'public_email', 'public_phone', 'linkedin_url', 'facebook_url', 'company_languages', ...self::PUBLIC_DETAIL_FIELDS,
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
            'company_languages' => 'array', 'media' => 'array', 'industry_id' => 'integer',
            'office_latitude' => 'float', 'office_longitude' => 'float', 'demo_profile_seeded_at' => 'datetime',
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
