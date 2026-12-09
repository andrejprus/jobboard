<?php

namespace App\Models\Companies;

use App\Services\ContentManagement\RichTextDocument;
use Illuminate\Database\Eloquent\Model;

class CompanyProfile extends Model
{
    protected $primaryKey = 'company_id';

    public $incrementing = false;

    public const FIELDS = [
        'legal_name', 'registration_number', 'vat_number', 'country', 'country_code', 'region_id', 'city_id', 'legal_address', 'office_address',
        'industry', 'size', 'employee_count', 'founded_year', 'phone', 'email', 'social_links',
        'cover_url', 'office_photos', 'history', 'mission', 'culture', 'work_conditions',
        'benefits', 'development', 'hiring_process',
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

    public function descriptionDocumentMatching(?string $description): ?array
    {
        $document = $this->getAttribute('description_document');

        return is_array($document) && trim(RichTextDocument::plain($document)) === $description ? $document : null;
    }
}
