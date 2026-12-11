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

class CompanyProfile extends Model
{
    /** @use HasFactory<CompanyProfileFactory> */
    use HasFactory;

    protected $primaryKey = 'company_id';

    public $incrementing = false;

    public const int DESCRIPTION_LIMIT = 20000;

    public const FIELDS = [
        'legal_name', 'registration_number', 'vat_number', 'country', 'country_code', 'region_id', 'city_id', 'legal_address', 'office_address',
        'industry', 'size', 'employee_count', 'founded_year', 'phone', 'email', 'social_links',
        'cover_url', 'office_photos', 'history', 'mission', 'culture', 'work_conditions',
        'benefits', 'development', 'hiring_process', 'short_description', 'industry_id', 'public_address',
        'postal_code', 'public_email', 'public_phone', 'linkedin_url', 'facebook_url', 'company_languages',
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
