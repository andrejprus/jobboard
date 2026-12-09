<?php

namespace App\Models\Recruitment;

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

    protected $fillable = [...self::FIELDS, 'company_id'];

    protected function casts(): array
    {
        return ['social_links' => 'array', 'office_photos' => 'array', 'employee_count' => 'integer', 'founded_year' => 'integer'];
    }
}
